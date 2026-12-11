<?php

/**
 * Dossiq DRC file controller
 *
 * The routes of the Documenten API that act on the file of an
 * enkelvoudiginformatieobject: its download, its lock and unlock, and its
 * upload in parts (bestandsdelen). They left DrcController, which keeps the
 * list, read, write, delete and audit trail routes of every Documenten
 * resource (method-decomposition slice 8dr1). Bodies moved unchanged.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\DrcDocumentActs;
use OCA\Dossiq\Controller\Support\DrcDocumentDownload;
use OCA\Dossiq\Http\RangeStreamResponse;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\MapsZgwRows;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Serves the file of a ZGW enkelvoudiginformatieobject: download, lock, unlock and the upload in parts.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DrcFileController extends ZgwController {
	use MapsZgwRows;

	/**
	 * The resource whose file these routes act on: the enkelvoudiginformatieobject.
	 *
	 * @var string
	 */
	private const EIO_RESOURCE = 'enkelvoudiginformatieobjecten';

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * The act helpers (locks, the upload in parts).
	 *
	 * @var DrcDocumentActs
	 */
	private readonly DrcDocumentActs $acts;

	/**
	 * Constructor.
	 *
	 * @param string                      $appName    The app name.
	 * @param IRequest                    $request    The incoming request.
	 * @param ZgwServiceInterface         $zgwService The shared ZGW service.
	 * @param IL10N                       $l10n       The localization service.
	 * @param ZgwDocumentServiceInterface $documents  Stores and reads the document files.
	 * @param DrcDocumentDownload         $download   Answers a document's stored file.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		IL10N $l10n,
		ZgwDocumentServiceInterface $documents,
		private readonly DrcDocumentDownload $download,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->acts = new DrcDocumentActs(
			zgwService: $zgwService,
			request: $request,
			l10n: $l10n,
			documents: $documents,
			logger: $logger,
			openRegister: $openRegister
		);
	}//end __construct()

	/**
	 * Download the binary file content for an EIO document.
	 *
	 * Rate-limit rationale: lower than the sibling reads — a download moves
	 * file bytes.
	 *
	 * A `Range` header gets the requested slice as 206 (REQ-ZAK-009a).
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return DataDownloadResponse|RangeStreamResponse|JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function download(string $uuid): DataDownloadResponse|RangeStreamResponse|JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return $this->download->download(uuid: $uuid, rangeHeader: (string)$this->request->getHeader('Range'));
	}//end download()

	/**
	 * Lock an EIO document.
	 *
	 * Sets the document as locked and generates a lock identifier.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function lock(string $uuid): JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return $this->acts->locks()->lock(objectService: $objectService, uuid: $uuid);
	}//end lock()

	/**
	 * Unlock an EIO document.
	 *
	 * Verifies the lock identifier and sets the document as unlocked.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function unlock(string $uuid): JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return $this->acts->locks()->unlock(objectService: $objectService, uuid: $uuid);
	}//end unlock()

	/**
	 * Upload a chunk (bestandsdeel) for a document.
	 *
	 * Receives raw binary data for a single chunk and stores it.
	 * When all chunks have been uploaded, merges them into the final file.
	 *
	 * Rate-limit rationale: tight — each call accepts a chunk of file bytes,
	 * so this is the cheapest way for an anonymous caller to consume storage.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function uploadChunk(string $uuid): JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, self::EIO_RESOURCE);
		}

		try {
			return $this->acts->chunkedUpload()->receive(uuid: $uuid, objectService: $objectService, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->loggedFailure(logPrefix: 'DRC chunk upload error: ', e: $e);
		}//end try
	}//end uploadChunk()

	/**
	 * Pass the JWT check and answer the object service, or the auth error or 503 that stops the request.
	 *
	 * @return object The object service, or the JSONResponse that refuses the request.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function authorisedObjectService(): object {
		$authError = $this->zgwService->callerAuth()->refusal($this->request);
		if ($authError !== null) {
			return $authError;
		}

		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		return $objectService;
	}//end authorisedObjectService()
}//end class
