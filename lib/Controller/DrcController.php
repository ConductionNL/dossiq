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
use OCA\Dossiq\Controller\Support\DrcDocumentLocks;
use OCA\Dossiq\Controller\Support\DrcDocumentUpdate;
use OCA\Dossiq\Controller\Support\GuardsZgwRequests;
use OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent;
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
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class DrcController extends ZgwController {
	use GuardsZgwRequests;
	use MapsAndStoresDocumentContent;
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
	 * Default chunk size for bestandsdelen (10 MB).
	 *
	 * @var int
	 */
	private const DEFAULT_CHUNK_SIZE = 10485760;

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
		$this->objects        = new MappedObjectCalls();
		$this->referenceRules = new DocumentReferenceRules(zgwService: $zgwService, l10n: $l10n, objects: $this->objects);
		$this->locks          = new DrcDocumentLocks(zgwService: $zgwService, request: $request, l10n: $l10n, objects: $this->objects);
		$this->documentUpdate = new DrcDocumentUpdate(zgwService: $zgwService, request: $request, l10n: $l10n, objects: $this->objects);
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
			return $this->flatArrayErrorResponse(resource: $resource, e: $e);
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

		return $this->mapFlatArrayObjects(objects: $rows, resource: $resource, mappingConfig: $mappingConfig);
	}//end listFlatArray()

	/**
	 * Apply the outbound mapping to each object of a flat-array listing.
	 *
	 * @param array  $objects       The OpenRegister objects
	 * @param string $resource      The ZGW resource name
	 * @param array  $mappingConfig The resource mapping configuration
	 *
	 * @return array The mapped ZGW objects
	 */
	private function mapFlatArrayObjects(array $objects, string $resource, array $mappingConfig): array {
		$baseUrl = $this->zgwService->buildBaseUrl($this->request, self::ZGW_API, $resource);

		return $this->outboundRows(rows: $objects, mappingConfig: $mappingConfig, baseUrl: $baseUrl);
	}//end mapFlatArrayObjects()

	/**
	 * Log a flat-array listing failure and build the 500 response.
	 *
	 * @param string     $resource The ZGW resource name
	 * @param \Throwable $e        The caught failure
	 *
	 * @return JSONResponse
	 */
	private function flatArrayErrorResponse(string $resource, \Throwable $e): JSONResponse {
		return $this->loggedServerError(logPrefix: 'DRC list ' . $resource . ' error: ', e: $e);
	}//end flatArrayErrorResponse()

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
			return $this->createValidatedEio(resource: $resource, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->loggedBadRequest(e: $e, logPrefix: 'DRC create error: ');
		}//end try
	}//end createEio()

	/**
	 * Validate the request body, save the document and answer it with its bestandsdelen.
	 *
	 * @param string $resource The ZGW resource name (the EIO resource).
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When validating, saving or storing fails.
	 */
	private function createValidatedEio(string $resource, array $mappingConfig): JSONResponse {
		$body = $this->validatedEioBody(resource: $resource, mappingConfig: $mappingConfig);
		if ($body instanceof JSONResponse) {
			return $body;
		}

		$bestandsomvang = (int)($body['bestandsomvang'] ?? 0);
		[$objectData, $objectUuid] = $this->saveNewEio(body: $body, mappingConfig: $mappingConfig);

		$baseUrl = $this->zgwService->buildBaseUrl($this->request, self::ZGW_API, $resource);
		$mapped = $this->mapEioOut(objectData: $objectData, mappingConfig: $mappingConfig, baseUrl: $baseUrl);

		// Add bestandsdelen for chunked upload responses.
		$mapped['bestandsdelen'] = $this->pendingBestandsdelen(objectData: $objectData, uuid: $objectUuid, fileSize: $bestandsomvang);

		$this->zgwService->publishNotification(
			self::ZGW_API,
			$resource,
			$baseUrl . '/' . $objectUuid,
			'create'
		);

		return new JSONResponse(data: $mapped, statusCode: Http::STATUS_CREATED);
	}//end createValidatedEio()

	/**
	 * Run the create business rules over the request body.
	 *
	 * @param string $resource The ZGW resource name (the EIO resource).
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array|JSONResponse The enriched body, or the validation error.
	 */
	private function validatedEioBody(string $resource, array $mappingConfig): array|JSONResponse {
		$body = $this->zgwService->getRequestBody($this->request);

		$ruleResult = $this->zgwService->getBusinessRulesService()->validate(
			zgwApi: self::ZGW_API,
			resource: $resource,
			action: 'create',
			body: $body,
			objectService: $this->zgwService->getObjectService(),
			mappingConfig: $mappingConfig
		);
		if ($ruleResult['valid'] === false) {
			return new JSONResponse(
				data: $this->zgwService->buildValidationError($ruleResult),
				statusCode: $ruleResult['status']
			);
		}

		return $ruleResult['enrichedBody'];
	}//end validatedEioBody()

	/**
	 * Save a new document from its validated body and store its inhoud when one was sent.
	 *
	 * @param array $body The validated body.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array{0: array, 1: string} The saved document and its uuid.
	 */
	private function saveNewEio(array $body, array $mappingConfig): array {
		$inhoud = $body['inhoud'] ?? null;

		$englishData = $this->eioEnglishData(body: $body, mappingConfig: $mappingConfig);

		$object = $this->objects->save(objectService: $this->zgwService->getObjectService(), data: $englishData, mapping: $mappingConfig);
		$objectData = $this->objectToArray(row: $object);

		$objectUuid = $objectData['id'] ?? ($objectData['@self']['id'] ?? '');

		// Store file content (only when inhoud is provided).
		if (empty($inhoud) === false && $objectUuid !== '') {
			$objectData = $this->storeInhoud(objectData: $objectData, objectUuid: $objectUuid, inhoud: $inhoud, mappingConfig: $mappingConfig);
		}

		return [$objectData, $objectUuid];
	}//end saveNewEio()

	/**
	 * Map a validated EIO body to English field names.
	 *
	 * Content sent as inhoud is stored as a file, so it never travels in the object. Without
	 * inhoud, a declared bestandsomvang opens a chunked upload: fileParts is set BEFORE the
	 * first save, which spares a second round-trip.
	 *
	 * @param array $body The validated body.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array The object to save.
	 */
	private function eioEnglishData(array $body, array $mappingConfig): array {
		$englishData = $this->mapEioBody(body: $body, mappingConfig: $mappingConfig);
		if (empty($body['inhoud'] ?? null) === false) {
			return $englishData;
		}

		$bestandsomvang = (int)($body['bestandsomvang'] ?? 0);
		if ($bestandsomvang > 0) {
			$englishData['fileParts'] = $this->pendingFileParts(fileSize: $bestandsomvang);
		}

		return $englishData;
	}//end eioEnglishData()

	/**
	 * The fileParts marker of a document whose content arrives in chunks.
	 *
	 * @param int $fileSize The declared bestandsomvang.
	 *
	 * @return string The JSON-encoded marker.
	 */
	private function pendingFileParts(int $fileSize): string {
		return (string)json_encode(
			[
				'pending' => true,
				'totalParts' => (int)ceil($fileSize / self::DEFAULT_CHUNK_SIZE),
				'chunkSize' => self::DEFAULT_CHUNK_SIZE,
				'fileSize' => $fileSize,
			]
		);
	}//end pendingFileParts()

	/**
	 * The bestandsdelen of a document with a pending chunked upload, else [].
	 *
	 * @param array $objectData The saved document.
	 * @param string $uuid The document uuid.
	 * @param int $fileSize The declared bestandsomvang, used when the marker has none.
	 *
	 * @return array The bestandsdelen.
	 */
	private function pendingBestandsdelen(array $objectData, string $uuid, int $fileSize): array {
		$chunkInfo = $this->parseFileParts(objectData: $objectData);
		if ($chunkInfo === null || ($chunkInfo['pending'] ?? false) !== true) {
			return [];
		}

		return $this->buildBestandsdelenArray(
			uuid: $uuid,
			fileSize: ($chunkInfo['fileSize'] ?? $fileSize),
			totalParts: ($chunkInfo['totalParts'] ?? 1)
		);
	}//end pendingBestandsdelen()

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
			$this->enrichWithBestandsdelen(response: $response, uuid: $uuid);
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
			return $this->destroyGebruiksrecht(uuid: $uuid);
		}

		if ($resource === self::EIO_RESOURCE) {
			return $this->destroyEio(uuid: $uuid);
		}

		return $this->zgwService->handleDestroy($this->request, self::ZGW_API, $resource, $uuid);
	}//end destroy()

	/**
	 * Delete a gebruiksrecht, and clear its document's indicatieGebruiksrecht when it was the last.
	 *
	 * @param string $uuid The gebruiksrecht uuid.
	 *
	 * @return JSONResponse
	 */
	private function destroyGebruiksrecht(string $uuid): JSONResponse {
		$grData = $this->referenceRules->documentOf(uuid: $uuid);
		$response = $this->zgwService->handleDestroy($this->request, self::ZGW_API, 'gebruiksrechten', $uuid);
		if ($response->getStatus() === Http::STATUS_NO_CONTENT && $grData !== null) {
			$this->referenceRules->clearWhenNoneRemain(eioUuid: $grData['informatieobjectUuid']);
		}

		return $response;
	}//end destroyGebruiksrecht()

	/**
	 * Delete an enkelvoudiginformatieobject.
	 *
	 * Refused while ObjectInformatieObjecten point at it (drc-008a), and refused when that could
	 * not be looked up. After a successful delete its
	 * gebruiksrechten go (drc-008), and its stored files go when the document could be read
	 * before the delete.
	 *
	 * @param string $uuid The document uuid.
	 *
	 * @return JSONResponse
	 */
	private function destroyEio(string $uuid): JSONResponse {
		$hasStoredFiles = $this->isReadableEio(uuid: $uuid);

		// Drc-008a (VNG): Block EIO deletion when OIO relations exist.
		$refusal = $this->referenceRules->deleteRefusal(uuid: $uuid);
		if ($refusal !== null) {
			return $refusal;
		}

		$response = $this->zgwService->handleDestroy($this->request, self::ZGW_API, self::EIO_RESOURCE, $uuid);
		if ($response->getStatus() !== Http::STATUS_NO_CONTENT) {
			return $response;
		}

		$this->cleanUpDeletedEio(uuid: $uuid, hasStoredFiles: $hasStoredFiles);

		return $response;
	}//end destroyEio()

	/**
	 * Remove what a deleted document leaves behind: its gebruiksrechten and its stored files.
	 *
	 * @param string $uuid The document UUID.
	 * @param bool $hasStoredFiles Whether the document had stored files.
	 *
	 * @return void
	 */
	private function cleanUpDeletedEio(string $uuid, bool $hasStoredFiles): void {
		// Drc-008 (VNG): Cascade delete gebruiksrechten after EIO deletion.
		$this->referenceRules->cascadeDelete(eioUuid: $uuid);

		if ($hasStoredFiles === true) {
			$this->deleteStoredFiles(uuid: $uuid);
		}
	}//end cleanUpDeletedEio()

	/**
	 * Delete a deleted document's stored files, logging a failure instead of raising it.
	 *
	 * @param string $uuid The document UUID.
	 *
	 * @return void
	 */
	private function deleteStoredFiles(string $uuid): void {
		try {
			$this->zgwService->getDocumentService()->deleteFiles(uuid: $uuid);
		} catch (\Throwable $e) {
			$this->zgwService->getLogger()->warning(
				'DRC file cleanup failed: ' . $e->getMessage(),
				['exception' => $e]
			);
		}
	}//end deleteStoredFiles()

	/**
	 * Whether the document can be read, which is what decides whether its files are cleaned up.
	 *
	 * @param string $uuid The document uuid.
	 *
	 * @return bool True when the document was found.
	 */
	private function isReadableEio(string $uuid): bool {
		if ($this->zgwService->getObjectService() === null) {
			return false;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return false;
		}

		try {
			$this->objects->find(objectService: $this->zgwService->getObjectService(), uuid: $uuid, mapping: $mappingConfig);
			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}//end isReadableEio()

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

		$mappingConfig = $this->zgwService->getZgwMappingService()->getMapping('enkelvoudiginformatieobject');
		if ($mappingConfig === null) {
			return new JSONResponse(data: ['detail' => 'Document mapping not configured'], statusCode: Http::STATUS_NOT_FOUND);
		}

		try {
			return $this->downloadStoredFile(uuid: $uuid, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->downloadFailure(e: $e);
		}//end try
	}//end download()

	/**
	 * Log a failed download and answer it as not found.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse
	 */
	private function downloadFailure(\Throwable $e): JSONResponse {
		$this->zgwService->getLogger()->error(
			'DRC download error: ' . $e->getMessage(),
			['exception' => $e]
		);

		return new JSONResponse(
			data: ['detail' => 'Not found'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end downloadFailure()

	/**
	 * Answer a document's stored file, or 404 when it has none.
	 *
	 * @param string $uuid The document UUID.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 *
	 * @throws \Throwable When the document or its file cannot be read.
	 */
	private function downloadStoredFile(string $uuid, array $mappingConfig): DataDownloadResponse|JSONResponse {
		$object = $this->objects->find(objectService: $this->zgwService->getObjectService(), uuid: $uuid, mapping: $mappingConfig);
		$objectData = $this->objectToArray(row: $object);

		$fileName = $this->documentFileName(objectData: $objectData);

		$format = $objectData['format'] ?? 'application/octet-stream';

		if ($this->zgwService->getDocumentService()->fileExists(uuid: $uuid, fileName: $fileName) === false) {
			return new JSONResponse(
				data: ['detail' => $this->l10n->t('File not found.')],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		$content = $this->zgwService->getDocumentService()->getContent(uuid: $uuid, fileName: $fileName);

		return new DataDownloadResponse(data: $content, filename: $fileName, contentType: $format);
	}//end downloadStoredFile()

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
			return $this->receiveChunk(uuid: $uuid, objectService: $objectService, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->loggedBadRequest(e: $e, logPrefix: 'DRC chunk upload error: ');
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

	/**
	 * Log a failed write and answer it as 400 with the failure's message.
	 *
	 * @param \Throwable $e The failure.
	 * @param string $logPrefix What the log line starts with.
	 *
	 * @return JSONResponse
	 */
	private function loggedBadRequest(\Throwable $e, string $logPrefix): JSONResponse {
		return $this->loggedFailure(logPrefix: $logPrefix, e: $e);
	}//end loggedBadRequest()

	/**
	 * Check a chunk against the document's pending upload, read it from the body and store it.
	 *
	 * @param string $uuid The document UUID.
	 * @param object $objectService The object service.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return JSONResponse
	 *
	 * @throws \Throwable When finding, storing or merging fails.
	 */
	private function receiveChunk(string $uuid, object $objectService, array $mappingConfig): JSONResponse {
		// Find the EIO object.
		$existing = $this->objects->find(objectService: $objectService, uuid: $uuid, mapping: $mappingConfig);
		$objectData = $this->objectToArray(row: $existing);

		// Verify this document has a pending chunked upload, and the volgnummer (query
		// parameter or request body) falls inside it.
		$chunkInfo = $this->parseFileParts(objectData: $objectData);
		$totalParts = (int)($chunkInfo['totalParts'] ?? 0);
		$sequenceNumber = (int)($this->request->getParam('sequenceNumber') ?? 0);
		$content = $this->chunkContentOrRefusal(chunkInfo: $chunkInfo, totalParts: $totalParts, sequenceNumber: $sequenceNumber);
		if ($content instanceof JSONResponse) {
			return $content;
		}

		[$chunkSize, $uploadedParts] = $this->storeChunkAndCount(uuid: $uuid, sequenceNumber: $sequenceNumber, content: $content, totalParts: $totalParts);

		if ($uploadedParts === $totalParts) {
			// All chunks present — merge into final file.
			$mergedSize = $this->mergeUploadedChunks(objectData: $objectData, uuid: $uuid, totalParts: $totalParts, mappingConfig: $mappingConfig);

			return $this->chunkProgress(
				progress: [
					'sequenceNumber' => $sequenceNumber,
					'size' => $chunkSize,
					'uploadComplete' => true,
					'bestandsomvang' => $mergedSize,
					'uploadedParts' => $uploadedParts,
					'totalParts' => $totalParts,
				]
			);
		}//end if

		return $this->chunkProgress(
			progress: [
				'sequenceNumber' => $sequenceNumber,
				'size' => $chunkSize,
				'uploadComplete' => false,
				'uploadedParts' => $uploadedParts,
				'totalParts' => $totalParts,
			]
		);
	}//end receiveChunk()

	/**
	 * Store one chunk, then count how many of the document's chunks are in.
	 *
	 * @param string $uuid The document UUID.
	 * @param int $sequenceNumber The volgnummer of the chunk.
	 * @param string $content The raw chunk content.
	 * @param int $totalParts The number of parts expected.
	 *
	 * @return array{0: int, 1: int} The stored chunk's size and the number of uploaded parts.
	 */
	private function storeChunkAndCount(string $uuid, int $sequenceNumber, string $content, int $totalParts): array {
		// Store the chunk.
		$docService = $this->zgwService->getDocumentService();
		$chunkSize = $docService->storeChunk(
			uuid: $uuid,
			sequenceNumber: $sequenceNumber,
			content: $content
		);

		// Check if all chunks have been uploaded.
		$uploaded = $docService->getUploadedChunks(uuid: $uuid, totalParts: $totalParts);

		return [$chunkSize, count($uploaded)];
	}//end storeChunkAndCount()

	/**
	 * Refuse a chunk that does not fit the pending upload or arrived without content; otherwise read the content.
	 *
	 * @param array|null $chunkInfo The document's fileParts marker.
	 * @param int $totalParts The number of parts it expects.
	 * @param int $sequenceNumber The volgnummer sent.
	 *
	 * @return string|JSONResponse The raw chunk content, or the refusal.
	 */
	private function chunkContentOrRefusal(?array $chunkInfo, int $totalParts, int $sequenceNumber): string|JSONResponse {
		$refusal = $this->refuseChunk(chunkInfo: $chunkInfo, totalParts: $totalParts, sequenceNumber: $sequenceNumber);
		if ($refusal !== null) {
			return $refusal;
		}

		// Read raw body content.
		$content = file_get_contents('php://input');
		if ($content === false || $content === '') {
			return new JSONResponse(
				data: ['detail' => $this->l10n->t('No file content received.')],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $content;
	}//end chunkContentOrRefusal()

	/**
	 * Merge a document's uploaded chunks into its file, and close the chunked upload on the object.
	 *
	 * @param array $objectData The stored document.
	 * @param string $uuid The document uuid.
	 * @param int $totalParts The number of chunks.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return int The merged file size.
	 */
	private function mergeUploadedChunks(array $objectData, string $uuid, int $totalParts, array $mappingConfig): int {
		$fileName = $this->documentFileName(objectData: $objectData);

		$mergedSize = $this->zgwService->getDocumentService()->mergeChunks(
			uuid: $uuid,
			fileName: $fileName,
			totalParts: $totalParts
		);

		// Update the object: clear chunk metadata, set file size.
		unset(
			$objectData['@self'],
			$objectData['id'],
			$objectData['organisation']
		);
		$objectData['fileParts'] = '';
		$objectData['fileSize'] = $mergedSize;

		// Same stamp as the single-shot path: the merged file is the first moment a chunked
		// upload HAS a node to point at.
		$mergedFileId = $this->resolveStoredFileId(uuid: $uuid, fileName: $fileName);
		if ($mergedFileId > 0) {
			$objectData['fileId'] = $mergedFileId;
		}

		$this->objects->save(objectService: $this->zgwService->getObjectService(), data: $objectData, mapping: $mappingConfig, uuid: $uuid);

		return $mergedSize;
	}//end mergeUploadedChunks()

	/**
	 * Refuse a chunk for a document without a pending upload, with a broken chunk
	 * configuration, or with a volgnummer outside 1..totalParts.
	 *
	 * @param array|null $chunkInfo The document's fileParts marker.
	 * @param int $totalParts The number of parts it expects.
	 * @param int $sequenceNumber The volgnummer sent.
	 *
	 * @return JSONResponse|null The refusal, or null when the chunk may be stored.
	 */
	private function refuseChunk(?array $chunkInfo, int $totalParts, int $sequenceNumber): ?JSONResponse {
		$detail = null;
		if ($chunkInfo === null || ($chunkInfo['pending'] ?? false) !== true) {
			$detail = $this->l10n->t('This document has no pending chunked upload.');
		} elseif ($totalParts <= 0) {
			$detail = $this->l10n->t('Invalid chunk configuration.');
		} elseif ($sequenceNumber <= 0 || $sequenceNumber > $totalParts) {
			$detail = $this->l10n->t('Invalid sequence number. Expected 1-%s.', [$totalParts]);
		}

		if ($detail === null) {
			return null;
		}

		return new JSONResponse(data: ['detail' => $detail], statusCode: Http::STATUS_BAD_REQUEST);
	}//end refuseChunk()

	/**
	 * The answer to a stored chunk: the chunk's facts, then how many parts are in.
	 *
	 * @param array $progress The chunk's sequenceNumber, size, uploadComplete (and bestandsomvang when complete),
	 *                        then the number of parts uploaded so far and the number expected.
	 *
	 * @return JSONResponse
	 */
	private function chunkProgress(array $progress): JSONResponse {
		return new JSONResponse(
			data: $progress,
			statusCode: Http::STATUS_OK
		);
	}//end chunkProgress()

	/**
	 * Enrich a show response with bestandsdelen if a chunked upload is pending.
	 *
	 * @param JSONResponse $response The show response
	 * @param string $uuid The document UUID
	 *
	 * @return void
	 */
	private function enrichWithBestandsdelen(JSONResponse $response, string $uuid): void {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, self::EIO_RESOURCE);
		if ($mappingConfig === null) {
			return;
		}

		try {
			$objectData = $this->storedEioData(uuid: $uuid, mappingConfig: $mappingConfig);

			$data = $response->getData();
			if (is_array($data) === false) {
				return;
			}

			$data['bestandsdelen'] = $this->shownBestandsdelen(objectData: $objectData, uuid: $uuid);

			$response->setData(data: $data);
		} catch (\Throwable $e) {
			// Silently skip enrichment on errors.
		}//end try
	}//end enrichWithBestandsdelen()

	/**
	 * Read a stored document as an array.
	 *
	 * @param string $uuid The document UUID.
	 * @param array $mappingConfig The EIO mapping.
	 *
	 * @return array The stored document.
	 *
	 * @throws \Throwable When the document cannot be found.
	 */
	private function storedEioData(string $uuid, array $mappingConfig): array {
		$existing = $this->objects->find(objectService: $this->zgwService->getObjectService(), uuid: $uuid, mapping: $mappingConfig);

		return $this->objectToArray(row: $existing);
	}//end storedEioData()

	/**
	 * The bestandsdelen a shown document lists: its pending chunks, else [].
	 *
	 * @param array $objectData The stored document.
	 * @param string $uuid The document UUID.
	 *
	 * @return array The bestandsdelen.
	 */
	private function shownBestandsdelen(array $objectData, string $uuid): array {
		$chunkInfo = $this->parseFileParts(objectData: $objectData);
		$bestandsdelen = [];
		if ($chunkInfo !== null && ($chunkInfo['pending'] ?? false) === true) {
			$bestandsdelen = $this->buildBestandsdelenArray(
				uuid: $uuid,
				fileSize: (int)($chunkInfo['fileSize'] ?? 0),
				totalParts: (int)($chunkInfo['totalParts'] ?? 1)
			);
		}

		return $bestandsdelen;
	}//end shownBestandsdelen()

	/**
	 * Parse the fileParts JSON field from an object data array.
	 *
	 * @param array $objectData The object data array
	 *
	 * @return array|null Decoded chunk info, or null if not set
	 */
	private function parseFileParts(array $objectData): ?array {
		$raw = $objectData['fileParts'] ?? '';
		if ($raw === '') {
			return null;
		}

		if (is_string($raw) === true) {
			$decoded = json_decode($raw, true);
			if (is_array($decoded) === true) {
				return $decoded;
			}

			return null;
		}

		if (is_array($raw) === true) {
			return $raw;
		}

		return null;
	}//end parseFileParts()

	/**
	 * Build the bestandsdelen array for a chunked upload response.
	 *
	 * @param string $uuid The document UUID
	 * @param int $fileSize The total file size in bytes
	 * @param int $totalParts The total number of parts
	 *
	 * @return array The bestandsdelen array with volgnummer, omvang, and url
	 */
	private function buildBestandsdelenArray(string $uuid, int $fileSize, int $totalParts): array {
		$baseUrl = $this->zgwService->buildBaseUrl(
			$this->request,
			self::ZGW_API,
			'bestandsdelen'
		);

		$bestandsdelen = [];
		$remaining = $fileSize;

		for ($i = 1; $i <= $totalParts; $i++) {
			$chunkSize = min(self::DEFAULT_CHUNK_SIZE, $remaining);
			$remaining -= $chunkSize;

			$bestandsdelen[] = [
				'url' => $baseUrl . '/' . $uuid . '?volgnummer=' . $i,
				'sequenceNumber' => $i,
				'size' => $chunkSize,
				'lock' => '',
			];
		}

		return $bestandsdelen;
	}//end buildBestandsdelenArray()
}//end class
