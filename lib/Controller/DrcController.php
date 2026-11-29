<?php

/**
 * Dossiq DRC (Documenten) Controller
 *
 * Controller for serving ZGW Documenten API endpoints (enkelvoudiginformatieobjecten,
 * objectinformatieobjecten, gebruiksrechten, verzendingen). Handles EIO-specific
 * features: base64 file content, document locking, and file downloads.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-procest/tasks.md#task-1
 * @spec openspec/specs/zgw-api-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\DocumentReferenceRules;
use OCA\Dossiq\Controller\Support\DrcChunkedUpload;
use OCA\Dossiq\Controller\Support\DrcDocumentCreate;
use OCA\Dossiq\Controller\Support\DrcDocumentDownload;
use OCA\Dossiq\Controller\Support\DrcDocumentRemoval;
use OCA\Dossiq\Controller\Support\DrcDocumentLocks;
use OCA\Dossiq\Controller\Support\DrcDocumentUpdate;
use OCA\Dossiq\Controller\Support\GuardsZgwRequests;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Support\MapsZgwRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * DRC (Documenten) API Controller
 *
 * Handles ZGW Documenten register resources with EIO-specific features:
 * base64 file content handling, document locking/unlocking, and downloads.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Thirteen: one per route of the Documenten API (the
 *  constructor is the thirteenth phpmd counts), each a guard and a call into a helper.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Seventeen, and seven of them are the helpers under
 *  Controller/Support this class delegates its acts to (create, update, removal, locks, the upload
 *  in parts, the download and the reference rules), each built here over the one MappedObjectCalls.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class DrcController extends ZgwController {
	use GuardsZgwRequests;
	use MapsZgwRows;

	/**
	 * The ZGW API identifier for the Documenten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'documenten';

	/**
	 * The EIO resource name.
	 *
	 * @var string
	 */
	private const EIO_RESOURCE = 'enkelvoudiginformatieobjecten';

	/**
	 * The calls on the object service for an object of a mapped schema.
	 *
	 * @var MappedObjectCalls
	 */
	private readonly MappedObjectCalls $objects;

	/**
	 * Refuses a delete a document's references forbid, and keeps its usage rights in step.
	 *
	 * @var DocumentReferenceRules
	 */
	private readonly DocumentReferenceRules $referenceRules;

	/**
	 * Locks and unlocks a document.
	 *
	 * @var DrcDocumentLocks
	 */
	private readonly DrcDocumentLocks $locks;

	/**
	 * Runs a PUT or PATCH of a document.
	 *
	 * @var DrcDocumentUpdate
	 */
	private readonly DrcDocumentUpdate $documentUpdate;

	/**
	 * Receives a document's content in parts and lists the parts it waits for.
	 *
	 * @var DrcChunkedUpload
	 */
	private readonly DrcChunkedUpload $chunkedUpload;

	/**
	 * Creates a document from a validated ZGW body.
	 *
	 * @var DrcDocumentCreate
	 */
	private readonly DrcDocumentCreate $documentCreate;

	/**
	 * Deletes a document or a usage right and cleans up what it leaves behind.
	 *
	 * @var DrcDocumentRemoval
	 */
	private readonly DrcDocumentRemoval $documentRemoval;

	/**
	 * Answers a document's stored file.
	 *
	 * @var DrcDocumentDownload
	 */
	private readonly DrcDocumentDownload $documentDownload;

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The incoming request.
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IL10N $l10n The localization service.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->objects          = new MappedObjectCalls();
		$this->referenceRules   = new DocumentReferenceRules(zgwService: $zgwService, l10n: $l10n, objects: $this->objects);
		$this->locks            = new DrcDocumentLocks(zgwService: $zgwService, request: $request, l10n: $l10n, objects: $this->objects);
		$this->documentUpdate   = new DrcDocumentUpdate(zgwService: $zgwService, request: $request, l10n: $l10n, objects: $this->objects);
		$this->chunkedUpload    = new DrcChunkedUpload(zgwService: $zgwService, request: $request, l10n: $l10n, objects: $this->objects);
		$this->documentCreate   = new DrcDocumentCreate(
			zgwService: $zgwService,
			request: $request,
			objects: $this->objects,
			chunkedUpload: $this->chunkedUpload
		);
		$this->documentRemoval  = new DrcDocumentRemoval(
			zgwService: $zgwService,
			request: $request,
			referenceRules: $this->referenceRules,
			objects: $this->objects
		);
		$this->documentDownload = new DrcDocumentDownload(zgwService: $zgwService, l10n: $l10n, objects: $this->objects);
	}//end __construct()

	/**
	 * List resources of the given type.
	 *
	 * @param string $resource The ZGW resource name (e.g. enkelvoudiginformatieobjecten).
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function index(string $resource): JSONResponse {
		return $this->requireValidJwt() ?? $this->listOf(resource: $resource);
	}//end index()

	/**
	 * List resources of the given type once the token is valid.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse
	 */
	private function listOf(string $resource): JSONResponse {
		// ObjectInformatieObjecten and Gebruiksrechten return a plain array per ZGW spec.
		if ($resource === 'objectinformatieobjecten' || $resource === 'gebruiksrechten') {
			return $this->indexFlatArray(resource: $resource);
		}

		return $this->zgwService->handleIndex($this->request, self::ZGW_API, $resource);
	}//end listOf()

	/**
	 * List DRC resources as a plain array (per ZGW spec).
	 *
	 * Used for objectinformatieobjecten and gebruiksrechten which return
	 * flat arrays instead of paginated results.
	 *
	 * @param string $resource The ZGW resource name
	 *
	 * @return JSONResponse
	 */
	private function indexFlatArray(string $resource): JSONResponse {
		$objectService = $this->zgwService->getObjectService();
		if ($objectService === null) {
			return $this->zgwService->unavailableResponse();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->mappingNotFoundResponse(self::ZGW_API, $resource);
		}

		try {
			return new JSONResponse(data: $this->listFlatArray(objectService: $objectService, resource: $resource, mappingConfig: $mappingConfig));
		} catch (\Throwable $e) {
			return $this->loggedServerError(logPrefix: 'DRC list ' . $resource . ' error: ', e: $e);
		}
	}//end indexFlatArray()

	/**
	 * Search the flat-array resource and map every hit outbound.
	 *
	 * @param object $objectService The OpenRegister object service
	 * @param string $resource      The ZGW resource name
	 * @param array  $mappingConfig The resource mapping configuration
	 *
	 * @return array The mapped ZGW objects
	 */
	private function listFlatArray(object $objectService, string $resource, array $mappingConfig): array {
		$rows = $this->filteredRows(objectService: $objectService, mappingConfig: $mappingConfig, params: $this->request->getParams());

		$baseUrl = $this->zgwService->buildBaseUrl($this->request, self::ZGW_API, $resource);

		return $this->outboundRows(rows: $rows, mappingConfig: $mappingConfig, baseUrl: $baseUrl);
	}//end listFlatArray()

	/**
	 * Create a new resource of the given type.
	 *
	 * For EIO resources, handles base64 file content (inhoud field) by storing
	 * the file separately via the document service after saving the object.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function create(string $resource): JSONResponse {
		// C3: Gate creates on documenten.aanmaken scope.
		$refusal = $this->scopedWriteRefusal(component: 'drc', scope: 'documenten.aanmaken');
		if ($refusal !== null) {
			return $refusal;
		}

		// Drc-006 (VNG): Gebruiksrechten create — set indicatieGebruiksrecht to true on EIO.
		if ($resource === 'gebruiksrechten') {
			$response = $this->zgwService->handleCreate($this->request, self::ZGW_API, $resource);
			if ($response->getStatus() === Http::STATUS_CREATED) {
				$this->referenceRules->markFromCreated(response: $response);
			}

			return $response;
		}

		// For non-EIO resources, use generic create.
		if ($resource !== self::EIO_RESOURCE) {
			return $this->zgwService->handleCreate($this->request, self::ZGW_API, $resource);
		}

		return $this->createEio(resource: $resource);
	}//end create()

	/**
	 * Create an enkelvoudiginformatieobject: validate, map, save, store its inhoud or open a
	 * chunked upload, and answer the ZGW object.
	 *
	 * @param string $resource The ZGW resource name (the EIO resource).
	 *
	 * @return JSONResponse
	 */
	private function createEio(string $resource): JSONResponse {
		// EIO-specific: handle inhoud (base64 file content).
		if ($this->zgwService->getObjectService() === null) {
			return $this->zgwService->unavailableResponse();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->mappingNotFoundResponse(self::ZGW_API, $resource);
		}

		try {
			return $this->documentCreate->create(resource: $resource, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->loggedFailure(logPrefix: 'DRC create error: ', e: $e);
		}//end try
	}//end createEio()

	/**
	 * Retrieve a single resource by UUID.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function show(string $resource, string $uuid): JSONResponse {
		return $this->requireValidJwt() ?? $this->shownResource(resource: $resource, uuid: $uuid);
	}//end show()

	/**
	 * Retrieve one resource once the token is valid.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 */
	private function shownResource(string $resource, string $uuid): JSONResponse {
		$response = $this->zgwService->handleShow($this->request, self::ZGW_API, $resource, $uuid);

		// Add bestandsdelen for EIO resources with pending chunked uploads.
		if ($resource === self::EIO_RESOURCE
			&& $response->getStatus() === Http::STATUS_OK
			&& $this->zgwService->getObjectService() !== null
		) {
			$this->chunkedUpload->enrichWithBestandsdelen(response: $response, uuid: $uuid);
		}

		return $response;
	}//end shownResource()

	/**
	 * Full update (PUT) a resource by UUID.
	 *
	 * For EIO resources, checks document lock and handles inhoud.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function update(string $resource, string $uuid): JSONResponse {
		// C3: Gate updates on documenten.bijwerken scope.
		$refusal = $this->scopedWriteRefusal(component: 'drc', scope: 'documenten.bijwerken');
		if ($refusal !== null) {
			return $refusal;
		}

		if ($resource === self::EIO_RESOURCE) {
			return $this->documentUpdate->update(resource: $resource, uuid: $uuid, partial: false);
		}

		return $this->zgwService->handleUpdate($this->request, self::ZGW_API, $resource, $uuid, false);
	}//end update()

	/**
	 * Partial update (PATCH) a resource by UUID.
	 *
	 * For EIO resources, checks document lock and handles inhoud.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function patch(string $resource, string $uuid): JSONResponse {
		// C3: Gate patches on documenten.bijwerken scope.
		$refusal = $this->scopedWriteRefusal(component: 'drc', scope: 'documenten.bijwerken');
		if ($refusal !== null) {
			return $refusal;
		}

		if ($resource === self::EIO_RESOURCE) {
			return $this->documentUpdate->update(resource: $resource, uuid: $uuid, partial: true);
		}

		return $this->zgwService->handleUpdate($this->request, self::ZGW_API, $resource, $uuid, true);
	}//end patch()

	/**
	 * Delete a resource by UUID.
	 *
	 * For EIO resources, deletes stored files after deleting the object.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function destroy(string $resource, string $uuid): JSONResponse {
		// C3: Gate destroys on documenten.verwijderen scope.
		$refusal = $this->scopedWriteRefusal(component: 'drc', scope: 'documenten.verwijderen');
		if ($refusal !== null) {
			return $refusal;
		}

		// Drc-006 (VNG): Gebruiksrechten delete — update indicatieGebruiksrecht on EIO.
		if ($resource === 'gebruiksrechten') {
			return $this->documentRemoval->destroyGebruiksrecht(uuid: $uuid);
		}

		if ($resource === self::EIO_RESOURCE) {
			return $this->documentRemoval->destroyEio(uuid: $uuid);
		}

		return $this->zgwService->handleDestroy($this->request, self::ZGW_API, $resource, $uuid);
	}//end destroy()

	/**
	 * Download the binary file content for an EIO document.
	 *
	 * Rate-limit rationale: lower than the sibling reads — a download moves
	 * file bytes.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function download(string $uuid): DataDownloadResponse|JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return $this->documentDownload->download(uuid: $uuid);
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
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function lock(string $uuid): JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return $this->locks->lock(objectService: $objectService, uuid: $uuid);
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
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function unlock(string $uuid): JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		return $this->locks->unlock(objectService: $objectService, uuid: $uuid);
	}//end unlock()

	/**
	 * List audit trail entries for a resource.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function audittrailIndex(string $resource, string $uuid): JSONResponse {
		// Drc-008c (VNG): Return 404 if the parent resource no longer exists.
		return $this->requireValidJwt()
			?? $this->missingResourceRefusal(resource: $resource, uuid: $uuid, detail: $this->l10n->t('Not found.'))
			?? $this->zgwService->handleAudittrailIndex($this->request, self::ZGW_API, $resource, $uuid);
	}//end audittrailIndex()

	/**
	 * Retrieve a single audit trail entry for a resource.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 * @param string $auditUuid The audit trail entry UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function audittrailShow(string $resource, string $uuid, string $auditUuid): JSONResponse {
		return $this->audittrailEntry(resource: $resource, uuid: $uuid, auditUuid: $auditUuid);
	}//end audittrailShow()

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
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function uploadChunk(string $uuid): JSONResponse {
		$objectService = $this->authorisedObjectService();
		if ($objectService instanceof JSONResponse) {
			return $objectService;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return $this->zgwService->mappingNotFoundResponse(self::ZGW_API, self::EIO_RESOURCE);
		}

		try {
			return $this->chunkedUpload->receive(uuid: $uuid, objectService: $objectService, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->loggedFailure(logPrefix: 'DRC chunk upload error: ', e: $e);
		}//end try
	}//end uploadChunk()

	/**
	 * Pass the JWT check and answer the object service, or the auth error or 503 that stops the request.
	 *
	 * @return object The object service, or the JSONResponse that refuses the request.
	 */
	private function authorisedObjectService(): object {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		$objectService = $this->zgwService->getObjectService();
		if ($objectService === null) {
			return $this->zgwService->unavailableResponse();
		}

		return $objectService;
	}//end authorisedObjectService()

}//end class
