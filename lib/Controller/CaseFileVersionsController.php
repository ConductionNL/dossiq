<?php
/**
 * The earlier versions of a file on a case, read through the case.
 *
 * A case's files live in the openregister account's home and are shared with
 * nobody, so the reader's own versions DAV collection names no version of them
 * and the version panel read "No previous versions" for every dossier file
 * (decision 29 Nov 2026, option a). These endpoints check the case first, then
 * ask the versions backend as the file's owner.
 *
 * Reading (the list and one version's bytes) needs read access to the case,
 * the file in the case's own folder, and OpenRegister's restriction guard
 * letting the caller read it. Restoring changes the file, so it needs the
 * case's mutation access and every write check a case file has (the same
 * checks as opening the file in the editor).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\CaseCaller;
use OCA\Dossiq\Controller\Support\CaseFileChecks;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Documents\FileVersionReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IRequest;

/**
 * Lists, downloads and restores the versions of one case file.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/document-zaakdossier/spec.md
 */
class CaseFileVersionsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request    Inbound request.
	 * @param CaseCaller        $caller     Who may read or change the case.
	 * @param CaseFileChecks    $fileChecks Whether the file is on the case and the caller may use it.
	 * @param FileVersionReader $versions   The versions backend, as the file's owner.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseCaller $caller,
		private readonly CaseFileChecks $fileChecks,
		private readonly FileVersionReader $versions,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The file's earlier versions, newest first.
	 *
	 * @param string $caseId The case the file is on.
	 * @param int    $fileId The Nextcloud file id.
	 *
	 * @return JSONResponse `{versions: [{revision, timestamp, size, author}]}`, or why not.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	#[NoAdminRequired]
	public function index(string $caseId, int $fileId): JSONResponse {
		$file = $this->readableFile(caseId: $caseId, fileId: $fileId);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		$versions = $this->versions->versions(file: $file);
		if ($versions === null) {
			return new JSONResponse(['error' => 'File versions are not available on this server.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse(['versions' => $versions]);
	}//end index()

	/**
	 * One earlier version's bytes, as a download.
	 *
	 * A GET the browser opens in a new tab carries no request token, so the
	 * CSRF check is off; the read changes nothing and every case check runs.
	 *
	 * @param string $caseId   The case the file is on.
	 * @param int    $fileId   The Nextcloud file id.
	 * @param string $revision The version's revision id.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function download(string $caseId, int $fileId, string $revision): DataDownloadResponse|JSONResponse {
		$found = $this->checkedVersion(version: ['caseId' => $caseId, 'fileId' => $fileId, 'revision' => $revision], write: false);
		if ($found instanceof JSONResponse) {
			return $found;
		}

		[$file, $version] = $found;
		$bytes = $this->versions->content(version: $version);
		if ($bytes === null) {
			return new JSONResponse(['error' => 'This version could not be read.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new DataDownloadResponse($bytes, $file->getName(), $file->getMimetype());
	}//end download()

	/**
	 * Make one earlier version the file's current content again.
	 *
	 * @param string $caseId   The case the file is on.
	 * @param int    $fileId   The Nextcloud file id.
	 * @param string $revision The version's revision id.
	 *
	 * @return JSONResponse `{restored: revision}`, or why not.
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	#[NoAdminRequired]
	public function restore(string $caseId, int $fileId, string $revision): JSONResponse {
		$found = $this->checkedVersion(version: ['caseId' => $caseId, 'fileId' => $fileId, 'revision' => $revision], write: true);
		if ($found instanceof JSONResponse) {
			return $found;
		}

		if ($this->versions->restore(version: $found[1]) === false) {
			return new JSONResponse(['error' => 'This version could not be restored.'], Http::STATUS_CONFLICT);
		}

		return new JSONResponse(['restored' => $revision]);
	}//end restore()

	/**
	 * The file when the caller may read it on this case, or the refusal.
	 *
	 * @param string $caseId The case the file is on.
	 * @param int    $fileId The Nextcloud file id.
	 *
	 * @return File|JSONResponse
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function readableFile(string $caseId, int $fileId): File|JSONResponse {
		return $this->checkedFile(caseId: $caseId, fileId: $fileId, write: false);
	}//end readableFile()

	/**
	 * The file when the caller may read (or change) it on this case, or the refusal.
	 *
	 * Reading needs read access to the case and the restriction guard's yes;
	 * changing needs the case's mutation access and every write check of a case file.
	 *
	 * @param string $caseId The case the file is on.
	 * @param int    $fileId The Nextcloud file id.
	 * @param bool   $write  Whether the caller is about to change the file.
	 *
	 * @return File|JSONResponse
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function checkedFile(string $caseId, int $fileId, bool $write): File|JSONResponse {
		$caseId = trim($caseId);
		$user   = null;
		if ($caseId !== '' && $write === true) {
			$user = $this->caller->writer(caseId: $caseId);
		} else if ($caseId !== '') {
			$user = $this->caller->reader(caseId: $caseId);
		}

		if ($user === null) {
			return $this->caller->notYours();
		}

		$file = $this->fileChecks->caseFile(caseId: $caseId, fileId: $fileId);
		if ($file === null) {
			return new JSONResponse(['error' => 'This file is not on this case.'], Http::STATUS_NOT_FOUND);
		}

		$refusal = $this->fileChecks->readRefusal(fileId: $fileId);
		if ($write === true) {
			$refusal = $this->fileChecks->fileRefusal(user: $user, fileId: $fileId);
		}

		return $refusal ?? $file;
	}//end checkedFile()

	/**
	 * The file and its version with this revision, after the case checks, or the refusal.
	 *
	 * @param array{caseId: string, fileId: int, revision: string} $version The case the file is on, the Nextcloud file id and the
	 *                                                                      version's revision id.
	 * @param bool                                                  $write   Whether the caller is about to change the file.
	 *
	 * @return array{0: File, 1: object}|JSONResponse
	 *
	 * @spec openspec/specs/document-zaakdossier/spec.md
	 */
	private function checkedVersion(array $version, bool $write): array|JSONResponse {
		$file = $this->checkedFile(caseId: $version['caseId'], fileId: $version['fileId'], write: $write);
		if ($file instanceof JSONResponse) {
			return $file;
		}

		$found = $this->versions->version(file: $file, revision: $version['revision']);
		if ($found === null) {
			return new JSONResponse(['error' => 'This file has no such version.'], Http::STATUS_NOT_FOUND);
		}

		return [$file, $found];
	}//end checkedVersion()
}//end class
