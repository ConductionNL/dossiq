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

use OCA\Dossiq\Controller\Support\DrcDocumentActs;
use OCA\Dossiq\Controller\Support\GuardsZgwRequests;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\MapsZgwRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * DRC (Documenten) API Controller
 *
 * Handles ZGW Documenten register resources with EIO-specific features:
 * base64 file content handling, document locking/unlocking, and downloads.
 *
 * @psalm-suppress UnusedClass
 * *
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
	 * The act helpers (create, update, removal, locks, the upload in parts, the download, the reference rules).
	 *
	 * @var DrcDocumentActs
	 */
	private readonly DrcDocumentActs $acts;

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The incoming request.
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IL10N $l10n The localization service.
	 * @param ZgwDocumentServiceInterface $documents Stores and reads the document files.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
		ZgwDocumentServiceInterface $documents,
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

		return $this->zgwService->resources()->index($this->request, self::ZGW_API, $resource);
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
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, $resource);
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

		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, self::ZGW_API, $resource);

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

		return $this->createResource(resource: $resource);
	}//end create()

	/**
	 * Create a resource once the write scope is granted.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function createResource(string $resource): JSONResponse {
		// Drc-006 (VNG): Gebruiksrechten create — set indicatieGebruiksrecht to true on EIO.
		if ($resource === 'gebruiksrechten') {
			return $this->createUsageRights(resource: $resource);
		}

		// For non-EIO resources, use generic create.
		if ($resource !== self::EIO_RESOURCE) {
			return $this->createGeneric(resource: $resource);
		}

		return $this->createEio(resource: $resource);
	}//end createResource()

	/**
	 * Create a gebruiksrecht and mark its EIO as carrying one.
	 *
	 * @param string $resource The ZGW resource name (gebruiksrechten).
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function createUsageRights(string $resource): JSONResponse {
		$response = $this->createGeneric(resource: $resource);
		if ($response->getStatus() === Http::STATUS_CREATED) {
			$this->acts->referenceRules()->markFromCreated(response: $response);
		}

		return $response;
	}//end createUsageRights()

	/**
	 * Create a resource through the shared ZGW service.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function createGeneric(string $resource): JSONResponse {
		return $this->zgwService->resources()->create(
			$this->zgwRoute(resource: $resource),
			null,
			true
		);
	}//end createGeneric()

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
		if ($this->openRegister->objectService() === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, $resource);
		}

		try {
			return $this->acts->create()->create(resource: $resource, mappingConfig: $mappingConfig);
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
		$response = $this->zgwService->resources()->show($this->request, self::ZGW_API, $resource, $uuid);

		// Add bestandsdelen for EIO resources with pending chunked uploads.
		if ($resource === self::EIO_RESOURCE
			&& $response->getStatus() === Http::STATUS_OK
			&& $this->openRegister->objectService() !== null
		) {
			$this->acts->chunkedUpload()->enrichWithBestandsdelen(response: $response, uuid: $uuid);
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
			return $this->acts->update()->update(resource: $resource, uuid: $uuid, partial: false);
		}

		return $this->forcedResourceUpdate(resource: $resource, uuid: $uuid);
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
			return $this->acts->update()->update(resource: $resource, uuid: $uuid, partial: true);
		}

		return $this->forcedResourcePatch(resource: $resource, uuid: $uuid);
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
			return $this->acts->removal()->destroyGebruiksrecht(uuid: $uuid);
		}

		if ($resource === self::EIO_RESOURCE) {
			return $this->acts->removal()->destroyEio(uuid: $uuid);
		}

		return $this->forcedResourceDestroy(resource: $resource, uuid: $uuid);
	}//end destroy()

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
			?? $this->missingResourceRefusal(
				objectService: $this->openRegister->objectService(),
				lookup: ['resource' => $resource, 'uuid' => $uuid, 'detail' => $this->l10n->t('Not found.')]
			)
			?? $this->zgwService->auditTrail()->listAnswer($this->request, self::ZGW_API, $resource, $uuid);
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

}//end class
