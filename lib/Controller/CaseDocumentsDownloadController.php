<?php

/**
 * Dossiq case documents Download Controller
 *
 * Binary download surface for the ZGW DRC case dossier: a ZIP export with
 * manifest, a single-file download, and a ZGW DRC-compatible streaming
 * endpoint with HTTP Range support.
 *
 * Split out of CaseDocumentsController along the response-type seam — every
 * endpoint here returns file bytes rather than JSON, and they are the only ones
 * that touch the archive builder and the range-streaming response. The JSON
 * dossier surface stays on CaseDocumentsController.
 *
 * Every endpoint enforces {@see InformatieobjectReader} so confidentiality
 * (`vertrouwelijkheidaanduiding`) is gated server-side and per-object before
 * any content is read — never relying on the UI alone (OWASP A01:2021,
 * ADR-005 Rule 3).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Http\RangeStreamResponse;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DossierZipExporterInterface;
use OCA\Dossiq\Kernel\Contracts\InformatieobjectReaderInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for zaakdossier binary downloads.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
 */
class CaseDocumentsDownloadController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request.
	 * @param InformatieobjectReaderInterface $reader The clearance-gated document reader.
	 * @param DossierZipExporterInterface $zipExporter The ZIP export collaborator.
	 * @param IUserSession $userSession The user session.
	 * @param LoggerInterface $logger The logger.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed).
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly InformatieobjectReaderInterface $reader,
		private readonly DossierZipExporterInterface $zipExporter,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Export a case dossier as a ZIP with manifest, clearance-filtered.
	 *
	 * Per-object guard: `CaseAccessQuestion::allowsRead()`.
	 *
	 * ⚠️ THE CLEARANCE FILTER DEEPER DOWN IS NOT THIS GUARD. `collectDocuments()`
	 * reads the dossier as the caller, and OpenRegister compares the caller's
	 * clearance against each document's `vertrouwelijkheidaanduiding` (the
	 * schema's declared classification). That is a classification filter: it
	 * decides how sensitive a document the caller may see, and says nothing
	 * about whether the caller has anything to do with THIS case. So before this
	 * guard, any authenticated account whose clearance cleared the documents
	 * could download any case's dossier by supplying its id.
	 *
	 * The sibling capability was already guarded this way:
	 * `DossierExportController::plan()` calls `allowsRead()` before
	 * returning the export PLAN. This endpoint returns the BYTES the plan
	 * describes, so the two were inconsistent rather than deliberately
	 * different.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse The ZIP download or an error status.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	public function downloadZip(string $caseId): DataDownloadResponse|JSONResponse {
		$user = $this->readerOf(caseId: $caseId);
		if ($user instanceof JSONResponse) {
			return $user;
		}

		try {
			$documents = $this->zipExporter->collectDocuments(
				caseId: $caseId,
				selectedIds: (array)$this->request->getParam('ids', []),
			);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		try {
			$data = $this->zipExporter->buildZipData(
				documents: $documents,
				flatLayout: ($this->request->getParam('subfolderPerType', '1') === '0'),
			);
		} catch (\Throwable $e) {
			$this->logger->error('Dossiq dossier ZIP build failed: ' . $e->getMessage());
			return new JSONResponse(['error' => 'ZIP export failed'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new DataDownloadResponse($data, 'dossier-' . $caseId . '.zip', 'application/zip');
	}//end downloadZip()

	/**
	 * The caller when they may read the case, or the 401/404 refusal.
	 *
	 * A case the caller may not read answers 404 with the same body as a case that does not
	 * exist, so nobody learns which cases exist in another organisation.
	 *
	 * @param string $caseId The case.
	 *
	 * @return IUser|JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 */
	private function readerOf(string $caseId): IUser|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['error' => 'Case not found'], Http::STATUS_NOT_FOUND);
		}

		return $user;
	}//end readerOf()

	/**
	 * Download a single dossier file, gated by clearance.
	 *
	 * @param string $register The register slug (kept for ZGW DRC path parity).
	 * @param string $schema The schema slug (kept for ZGW DRC path parity).
	 * @param string $objectId The informatieobject UUID.
	 * @param int $fileId The Nextcloud file id (kept for ZGW DRC path parity).
	 *
	 * @return DataDownloadResponse|JSONResponse The file download or an error status.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $register, $schema and $fileId are
	 * URL segments of the route
	 * `/api/objects/{register}/{schema}/{objectId}/files/{fileId}/download` and are bound
	 * positionally by the dispatcher; they cannot be dropped without changing the route.
	 *
	 * @no-admin-idor-exempt InformatieobjectReader::loadReadable() reads the document as the caller (OpenRegister read RBAC and
	 *   clearance) before any content is read, and answers 404 when the caller may not read it.
	 */
	public function downloadFile(string $register, string $schema, string $objectId, int $fileId): DataDownloadResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->readableDownload(objectId: $objectId);
	}//end downloadFile()

	/**
	 * The document's file for a user cleared to read it.
	 *
	 * @param string $objectId The informatieobject UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 */
	private function readableDownload(string $objectId): DataDownloadResponse|JSONResponse {
		$file = $this->readableFile(uuid: $objectId);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		return new DataDownloadResponse($file['content'], $file['fileName'], $file['mime']);
	}//end readableDownload()

	/**
	 * The document's bytes, name and MIME type for a caller cleared to read it, or the refusal.
	 *
	 * The document is read as the caller before any content is read (OWASP A01:2021), so a
	 * caller without read access gets the reader's 404 and no bytes.
	 *
	 * @param string $uuid The informatieobject UUID.
	 *
	 * @return array{content: string, fileName: string, mime: string}|JSONResponse
	 */
	private function readableFile(string $uuid): array|JSONResponse {
		$doc = $this->reader->loadReadable(infoObjectId: $uuid);
		if ($doc instanceof JSONResponse) {
			return $doc;
		}

		$fileName = (string)($doc['fileName'] ?? 'document');
		$content  = $this->reader->contentFor(uuid: $uuid, fileName: $fileName);
		if ($content === null) {
			return new JSONResponse(['error' => 'File not found'], Http::STATUS_NOT_FOUND);
		}

		return [
			'content'  => $content,
			'fileName' => $fileName,
			'mime'     => (string)($doc['format'] ?? 'application/octet-stream'),
		];
	}//end readableFile()

	/**
	 * ZGW DRC-compatible download with HTTP Range support.
	 *
	 * @param string $uuid The informatieobject (enkelvoudiginformatieobject) UUID.
	 *
	 * @return RangeStreamResponse|JSONResponse Full (200) or partial (206) content, or an error status.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-06-13-document-zaakdossier/tasks.md#T05
	 *
	 * @no-admin-idor-exempt InformatieobjectReader::loadReadable() reads the document as the caller (OpenRegister read RBAC and
	 *   clearance) before any content is read, and answers 404 when the caller may not read it.
	 */
	public function downloadZgwDocumenten(string $uuid): RangeStreamResponse|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$file = $this->readableFile(uuid: $uuid);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		return new RangeStreamResponse(
			content: $file['content'],
			fileName: $file['fileName'],
			contentType: $file['mime'],
			rangeHeader: (string)$this->request->getHeader('Range'),
		);
	}//end downloadZgwDocumenten()
}//end class
