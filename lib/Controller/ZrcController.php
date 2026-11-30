<?php

/**
 * Dossiq ZRC (Zaken Register) Controller
 *
 * Handles the ZGW Zaken register API endpoints: zaken, statussen, resultaten,
 * rollen, zaakeigenschappen, zaakinformatieobjecten, zaakobjecten, klantcontacten.
 *
 * Delegates shared operations to ZgwService while implementing ZRC-specific
 * behaviour such as zaak-closed resolution, eindstatus side effects,
 * authorization-based filtering (zrc-006), and OIO cross-register sync (zrc-005).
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

use OCA\Dossiq\Controller\Support\GuardsZgwRequests;
use OCA\Dossiq\Controller\Support\ZrcCaseBodyChecks;
use OCA\Dossiq\Controller\Support\ZrcCreateChecks;
use OCA\Dossiq\Controller\Support\ZrcCreate;
use OCA\Dossiq\Controller\Support\ZrcCreateEffects;
use OCA\Dossiq\Controller\Support\ZrcCaseReadAccess;
use OCA\Dossiq\Controller\Support\ZrcCaseRemoval;
use OCA\Dossiq\Controller\Support\ZrcDestroy;
use OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync;
use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Controller\Support\ZrcUpdate;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Support\MapsZgwRows;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * ZRC (Zaken Register) Controller
 *
 * Serves ZGW-compliant Zaken API endpoints on top of English-language
 * OpenRegister data with bidirectional mapping.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class ZrcController extends ZgwController {
	use MapsZgwRows;
	use GuardsZgwRequests;

	/**
	 * The ZGW API group for this controller.
	 *
	 * @var string
	 */
	private const ZGW_API = 'zaken';

	/**
	 * The DRC document links, built on first use.
	 *
	 * @var ZrcDocumentLinkSync|null
	 */
	private ?ZrcDocumentLinkSync $documentLinks = null;

	/**
	 * The zaak body checks, built on first use.
	 *
	 * @var ZrcCaseBodyChecks|null
	 */
	private ?ZrcCaseBodyChecks $bodyChecks = null;

	/**
	 * The relevanteAndereZaken mapping, built on first use.
	 *
	 * @var ZrcRelatedCases|null
	 */
	private ?ZrcRelatedCases $relatedCases = null;

	/**
	 * The delete path of a zaak or a zaak sub-resource, built on first use.
	 *
	 * @var ZrcDestroy|null
	 */
	private ?ZrcDestroy $destroyPath = null;

	/**
	 * The update and patch path after its refusals, built on first use.
	 *
	 * @var ZrcUpdate|null
	 */
	private ?ZrcUpdate $updatePath = null;

	/**
	 * Who may read which zaak, built on first use.
	 *
	 * @var ZrcCaseReadAccess|null
	 */
	private ?ZrcCaseReadAccess $caseReadAccess = null;

	/**
	 * The checks a create passes before its save, built on first use.
	 *
	 * @var ZrcCreateChecks|null
	 */
	private ?ZrcCreateChecks $createChecks = null;

	/**
	 * The create path after its refusals, built on first use.
	 *
	 * @var ZrcCreate|null
	 */
	private ?ZrcCreate $createPath = null;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The incoming request
	 * @param ZgwServiceInterface $zgwService The shared ZGW service
	 * @param IL10N $l10n The localization service
	 * @param CaseRelationServiceInterface $caseRelationService Typed peer-relation service
	 * @param ZrcStatusEffectsInterface $statusEffects What a new status or resultaat does to its zaak
	 * @param DocumentJoinHomingInterface $joinHoming Refuses a join to a case without a folder, and moves the file into it
	 */
	public function __construct(
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
		private readonly CaseRelationServiceInterface $caseRelationService,
		private readonly ZrcStatusEffectsInterface $statusEffects,
		private readonly DocumentJoinHomingInterface $joinHoming,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * List resources.
	 *
	 * ZRC-specific: for zaken, applies authorization-based filtering (zrc-006a).
	 *
	 * @param string $resource The ZGW resource name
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
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function listOf(string $resource): JSONResponse {
		$response = $this->zgwService->handleIndex($this->request, self::ZGW_API, $resource);

		// Zrc-006a: Filter zaken results based on consumer's vertrouwelijkheidaanduiding.
		if ($resource === 'zaken' && $response->getStatus() === Http::STATUS_OK) {
			$response = $this->caseReadAccess()->filtered(response: $response);
			// Related-case-linking: populate relevanteAndereZaken per result.
			$response = $this->relatedCases()->enrichCasesListRelevanteAndereCases(response: $response);
		}

		return $response;
	}//end listOf()

	/**
	 * Create a resource.
	 *
	 * ZRC-specific: resolves zaak-closed from the request body before validation,
	 * triggers eindstatus side effects when creating statussen, checks scopes
	 * for zaken creation (zrc-006c), and syncs OIO for zaakinformatieobjecten (zrc-005a).
	 *
	 * @param string $resource The ZGW resource name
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
		$refusal = $this->createRefusal(resource: $resource);
		if ($refusal !== null) {
			return $refusal;
		}

		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->mappingNotFoundResponse(self::ZGW_API, $resource);
		}

		try {
			return $this->createPath()->run(resource: $resource, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->createFailure(e: $e);
		}//end try
	}//end create()

	/**
	 * Log a failed create and answer it as 400 with the failure's message.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse
	 */
	private function createFailure(\Throwable $e): JSONResponse {
		return $this->loggedFailure(logPrefix: 'ZRC create error: ', e: $e);
	}//end createFailure()

	/**
	 * Why this consumer may not create this resource now, or null.
	 *
	 * Zrc-006c / M3: zaken need zaken.aanmaken, every other resource
	 * zaken.bijwerken; the object store must be reachable.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse|null
	 */
	private function createRefusal(string $resource): ?JSONResponse {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		$requiredScope = 'zaken.bijwerken';
		if ($resource === 'zaken') {
			$requiredScope = 'zaken.aanmaken';
		}

		if ($this->zgwService->consumerHasScope($this->request, 'zrc', $requiredScope) === false) {
			return $this->permissionDeniedResponse();
		}

		if ($this->zgwService->getObjectService() === null) {
			return $this->zgwService->unavailableResponse();
		}

		return null;
	}//end createRefusal()

	/**
	 * Show a specific resource.
	 *
	 * ZRC-specific: for zaken, checks zaken.lezen scope and vertrouwelijkheidaanduiding (zrc-006b).
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function show(string $resource, string $uuid): JSONResponse {
		$refusal = $this->showRefusal(resource: $resource, uuid: $uuid);
		if ($refusal !== null) {
			return $refusal;
		}

		$response = $this->zgwService->handleShow($this->request, self::ZGW_API, $resource, $uuid);

		// Related-case-linking: populate relevanteAndereZaken from relatedCases.
		if ($resource === 'zaken' && $response->getStatus() === Http::STATUS_OK) {
			$response = $this->relatedCases()->enrichCaseRelevanteAndereCases(response: $response);
		}

		return $response;
	}//end show()

	/**
	 * Why this consumer may not read this resource, or null.
	 *
	 * The token comes first; a zaak also needs zaken.lezen and a
	 * vertrouwelijkheidaanduiding the consumer may read (zrc-006b).
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid     The resource UUID
	 *
	 * @return JSONResponse|null
	 */
	private function showRefusal(string $resource, string $uuid): ?JSONResponse {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		if ($resource !== 'zaken') {
			return null;
		}

		return $this->caseReadAccess()->refusal(uuid: $uuid);
	}//end showRefusal()

	/**
	 * Full update a resource.
	 *
	 * ZRC-specific: resolves zaak-closed from existing data before delegating.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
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
		// Resolve UUID from URL path — body "uuid" can override controller args.
		$uuid = $this->zgwService->resolvePathUuid($this->request, $uuid);

		$refusal = $this->updateRefusal(resource: $resource);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->updatePath()->applyUpdate(resource: $resource, uuid: $uuid, isPatch: false);
	}//end update()

	/**
	 * Why an update or patch may not go ahead: no valid token, no zrc.bijwerken scope, or a bad zaak body.
	 *
	 * @param string $resource The ZGW resource name
	 *
	 * @return JSONResponse|null The refusal, or null when the update may go on
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function updateRefusal(string $resource): ?JSONResponse {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		// C3: Gate updates and patches on zrc.bijwerken scope.
		if ($this->zgwService->consumerHasScope($this->request, 'zrc', 'zaken.bijwerken') === false) {
			return $this->permissionDeniedResponse();
		}

		// Zrc-010/zrc-015: Pre-validate body fields that don't require
		// the existing object, so validation errors are returned even
		// when the OpenRegister find() call fails transiently.
		if ($resource === 'zaken') {
			return $this->bodyChecks()->bodyRefusal();
		}

		return null;
	}//end updateRefusal()

	/**
	 * Partial update a resource.
	 *
	 * ZRC-specific: resolves zaak-closed from existing data before delegating.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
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
		// Resolve UUID from URL path — body "uuid" can override controller args.
		$uuid = $this->zgwService->resolvePathUuid($this->request, $uuid);

		$refusal = $this->updateRefusal(resource: $resource);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->updatePath()->applyUpdate(resource: $resource, uuid: $uuid, isPatch: true);
	}//end patch()

	/**
	 * Delete a resource.
	 *
	 * Checks the token and the zaken.verwijderen scope, then hands the delete to
	 * ZrcDestroy: a zaak with its cascade (zrc-023), or a sub-resource with its
	 * zaak-closed state and, for zaakinformatieobjecten, the
	 * ObjectInformatieObject in DRC (zrc-005b).
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function destroy(string $resource, string $uuid): JSONResponse {
		$authError = $this->requireValidJwt();
		if ($authError !== null) {
			return $authError;
		}

		// C3, C4: both the zaak and the sub-resource delete need zaken.verwijderen first.
		$scopeDenial = $this->scopeDenial(scope: 'zaken.verwijderen');
		if ($scopeDenial !== null) {
			return $scopeDenial;
		}

		return $this->destroyPath()->destroy(resource: $resource, uuid: $uuid);
	}//end destroy()


	/**
	 * Search zaken (POST /zaken/v1/zaken/_zoek).
	 *
	 * Delegates to index and returns HTTP 201 per the ZGW specification.
	 *
	 * Rate-limit rationale: lower than a plain read — zoek is the most
	 * expensive query in this controller, and it is reachable anonymously.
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
	public function zoek(): JSONResponse {
		$indexResponse = $this->index(resource: 'zaken');
		// The zoek endpoint reuses the list handler but returns 201 Created.
		// No instanceof guard: index() is declared to return JSONResponse, so the
		// check was always true (PHPStan 2: instanceof.alwaysTrue).
		$responseData = ($indexResponse->getData() ?? []);

		return new JSONResponse(data: $responseData, statusCode: Http::STATUS_CREATED);
	}//end zoek()

	/**
	 * Get audit trail for a resource.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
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
		return $this->audittrailList(resource: $resource, uuid: $uuid);
	}//end audittrailIndex()

	/**
	 * Get a specific audit trail entry.
	 *
	 * @param string $resource The ZGW resource name
	 * @param string $uuid The resource UUID
	 * @param string $auditUuid The audit trail entry UUID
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
	 * Build a permission denied response (zrc-006/zrc-007).
	 *
	 * @return JSONResponse
	 */
	private function permissionDeniedResponse(): JSONResponse {
		return new JSONResponse(
			data: [
				'detail' => $this->l10n->t('You do not have the correct permissions for this action.'),
				'code' => 'permission_denied',
			],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end permissionDeniedResponse()

	/**
	 * The zaak body checks, built on first use.
	 *
	 * @return ZrcCaseBodyChecks
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function bodyChecks(): ZrcCaseBodyChecks {
		return $this->bodyChecks ??= new ZrcCaseBodyChecks(zgwService: $this->zgwService, request: $this->request, l10n: $this->l10n);
	}//end bodyChecks()

	/**
	 * The zaak's relevanteAndereZaken, both ways, built on first use.
	 *
	 * @return ZrcRelatedCases
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function relatedCases(): ZrcRelatedCases {
		return $this->relatedCases ??= new ZrcRelatedCases(
			caseRelationService: $this->caseRelationService,
			zgwService: $this->zgwService,
			request: $this->request
		);
	}//end relatedCases()

	/**
	 * The DRC document links of this request's zaken, built on first use.
	 *
	 * @return ZrcDocumentLinkSync
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function documentLinks(): ZrcDocumentLinkSync {
		return $this->documentLinks ??= new ZrcDocumentLinkSync(zgwService: $this->zgwService, request: $this->request, l10n: $this->l10n);
	}//end documentLinks()

	/**
	 * The update and patch path after its refusals, built on first use.
	 *
	 * @return ZrcUpdate
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function updatePath(): ZrcUpdate {
		return $this->updatePath ??= new ZrcUpdate(zgwService: $this->zgwService, request: $this->request, relatedCases: $this->relatedCases());
	}//end updatePath()

	/**
	 * The delete path of a zaak or a zaak sub-resource, built on first use.
	 *
	 * @return ZrcDestroy
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function destroyPath(): ZrcDestroy {
		return $this->destroyPath ??= new ZrcDestroy(
			zgwService: $this->zgwService,
			request: $this->request,
			documentLinks: $this->documentLinks(),
			caseRemoval: new ZrcCaseRemoval(
				zgwService: $this->zgwService,
				request: $this->request,
				l10n: $this->l10n,
				caseRelationService: $this->caseRelationService
			)
		);
	}//end destroyPath()

	/**
	 * Who may read which zaak (zrc-006a, zrc-006b), built on first use.
	 *
	 * @return ZrcCaseReadAccess
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function caseReadAccess(): ZrcCaseReadAccess {
		return $this->caseReadAccess ??= new ZrcCaseReadAccess(
			zgwService: $this->zgwService,
			request: $this->request,
			denied: fn (): JSONResponse => $this->permissionDeniedResponse()
		);
	}//end caseReadAccess()

	/**
	 * The rules run of a create and its refusals before the save, built on first use.
	 *
	 * @return ZrcCreateChecks
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function createChecks(): ZrcCreateChecks {
		return $this->createChecks ??= new ZrcCreateChecks(
			zgwService: $this->zgwService,
			statusEffects: $this->statusEffects,
			joinHoming: $this->joinHoming,
			scopeDenial: fn (string $scope): ?JSONResponse => $this->scopeDenial(scope: $scope)
		);
	}//end createChecks()

	/**
	 * The create path after its refusals, built on first use.
	 *
	 * @return ZrcCreate
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function createPath(): ZrcCreate {
		return $this->createPath ??= new ZrcCreate(
			zgwService: $this->zgwService,
			request: $this->request,
			checks: $this->createChecks(),
			effects: new ZrcCreateEffects(
				relatedCases: $this->relatedCases(),
				documentLinks: $this->documentLinks(),
				statusEffects: $this->statusEffects,
				joinHoming: $this->joinHoming
			)
		);
	}//end createPath()

	/**
	 * The permission denied response when the consumer lacks the given ZRC scope, else null.
	 *
	 * @param string $scope The ZRC scope.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function scopeDenial(string $scope): ?JSONResponse {
		if ($this->zgwService->consumerHasScope($this->request, 'zrc', $scope) === false) {
			return $this->permissionDeniedResponse();
		}

		return null;
	}//end scopeDenial()
}//end class
