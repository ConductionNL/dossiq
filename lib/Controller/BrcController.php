<?php

/**
 * Dossiq BRC (Besluiten) Controller
 *
 * Controller for serving ZGW Besluiten API endpoints (besluiten,
 * besluitinformatieobjecten). Implements BRC-specific business rules
 * including cross-register OIO sync, cascade delete, and immutability.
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
use OCA\Dossiq\Kernel\Contracts\BrcCrossRegisterSyncInterface;
use OCA\Dossiq\Kernel\Contracts\BrcDocumentLinkHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\BrcDecisionDeletion;
use OCA\Dossiq\Service\Zgw\BrcHelperFactory;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * BRC (Besluiten) API Controller
 *
 * Handles ZGW Besluiten register resources: besluiten and
 * besluitinformatieobjecten. Implements BRC-specific business rules:
 *
 * - brc-004: PUT/PATCH on besluitinformatieobjecten returns 405
 * - brc-005: Cross-register OIO sync on BIO create/delete
 * - brc-006: Zaak-besluit relation (via ZRC zaakbesluiten endpoint)
 * - brc-009: Cascade delete of BIOs and OIOs when deleting a besluit
 *
 * The besluitinformatieobject routes are `Zgw\BrcDocumentLinkHandler`; what is
 * kept in step in the other registers is `Zgw\BrcCrossRegisterSync`.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class BrcController extends ZgwController {
	use GuardsZgwRequests;

	/**
	 * The ZGW API identifier for the Besluiten register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'besluiten';

	/**
	 * What the Besluiten API keeps in step in the Zaken and Documenten registers.
	 *
	 * @var BrcCrossRegisterSyncInterface
	 */
	private readonly BrcCrossRegisterSyncInterface $sync;

	/**
	 * Deletes a besluit after its destroy rules, with its OIOs in DRC.
	 *
	 * @var BrcDecisionDeletion
	 */
	private readonly BrcDecisionDeletion $decisions;

	/**
	 * The besluitinformatieobject routes.
	 *
	 * @var BrcDocumentLinkHandlerInterface
	 */
	private readonly BrcDocumentLinkHandlerInterface $documentLinks;

	/**
	 * Constructor.
	 *
	 * Builds the two collaborators from what it is given, so the container and
	 * the routes still see one Besluiten controller.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The incoming request.
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param LoggerInterface $logger Where a failed sync or delete is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		SettingsServiceInterface $settingsService,
		LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		parent::__construct(appName: $appName, request: $request);
		$helpers = new BrcHelperFactory();
		$this->sync = $helpers->brcCrossRegisterSync(
			zgwService: $zgwService,
			settingsService: $settingsService,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->documentLinks = $helpers->brcDocumentLinkHandler(
			zgwService: $zgwService,
			sync: $this->sync,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->decisions = new BrcDecisionDeletion(zgwService: $zgwService, sync: $this->sync, logger: $logger);
	}//end __construct()

	/**
	 * List resources of the given type.
	 *
	 * @param string $resource The ZGW resource name (e.g. besluiten).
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
		// BesluitInformatieObjecten returns a plain array per ZGW spec.
		if ($resource === 'besluitinformatieobjecten') {
			return $this->documentLinks->index(request: $this->request);
		}

		return $this->zgwService->resources()->index($this->request, self::ZGW_API, $resource);
	}//end listOf()

	/**
	 * Create a new resource of the given type.
	 *
	 * For besluitinformatieobjecten, also creates an ObjectInformatieObject
	 * in the DRC register (brc-005a).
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
		$refusal = $this->requireWriteScope(scope: 'besluiten.aanmaken');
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
		// For besluitinformatieobjecten: use custom create with OIO sync.
		if ($resource === 'besluitinformatieobjecten') {
			return $this->documentLinks->create(request: $this->request);
		}

		// Brc-006: For besluiten with a zaak, sync zaakbesluit to ZRC after creation.
		if ($resource === 'besluiten') {
			return $this->createDecisionWithCaseSync();
		}

		return $this->zgwService->resources()->create(
			$this->zgwRoute(resource: $resource),
			null,
			true
		);
	}//end createResource()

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
		return $this->requireValidJwt() ?? $this->zgwService->resources()->show($this->request, self::ZGW_API, $resource, $uuid);
	}//end show()

	/**
	 * Full update (PUT) a resource by UUID.
	 *
	 * For besluitinformatieobjecten, returns 405 Method Not Allowed (brc-004a).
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
		return $this->updateRefusal(resource: $resource)
			?? $this->forcedResourceUpdate(resource: $resource, uuid: $uuid);
	}//end update()

	/**
	 * Partial update (PATCH) a resource by UUID.
	 *
	 * For besluitinformatieobjecten, returns 405 Method Not Allowed (brc-004b).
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
		return $this->updateRefusal(resource: $resource)
			?? $this->forcedResourcePatch(resource: $resource, uuid: $uuid);
	}//end patch()

	/**
	 * Delete a resource by UUID.
	 *
	 * For besluiten: cascade deletes related BesluitInformatieObjecten
	 * and their OIOs in DRC (brc-009).
	 * For besluitinformatieobjecten: also deletes the OIO in DRC (brc-005b).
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
		$refusal = $this->requireWriteScope(scope: 'besluiten.verwijderen');
		if ($refusal !== null) {
			return $refusal;
		}

		// Brc-009: Cascade delete for besluiten.
		if ($resource === 'besluiten') {
			return $this->destroyDecision(uuid: $uuid);
		}

		// Brc-005b: Delete OIO when deleting BIO.
		if ($resource === 'besluitinformatieobjecten') {
			return $this->documentLinks->destroy(request: $this->request, uuid: $uuid);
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
		// Brc-009d: Verify the parent resource exists before returning audit trail.
		return $this->requireValidJwt()
			?? $this->missingDecisionRefusal(resource: $resource, uuid: $uuid)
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

	/**
	 * The JWT refusal, else the scope refusal for a consumer without the given besluiten scope, else null.
	 *
	 * The JWT is checked first and the scope only for a valid token, so a
	 * write is refused before anything is read or written.
	 *
	 * @param string $scope The scope the write needs (canonical format).
	 *
	 * @return JSONResponse|null The refusal, or null when the write may go ahead.
	 */
	private function requireWriteScope(string $scope): ?JSONResponse {
		return $this->scopedWriteRefusal(component: 'brc', scope: $scope);
	}//end requireWriteScope()

	/**
	 * The write refusal for an update or patch, else a 405 for a besluitinformatieobject, else null.
	 *
	 * Brc-004a/b: a BesluitInformatieObject is immutable, so PUT and PATCH return 405.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse|null The refusal, or null when the update may go ahead.
	 */
	private function updateRefusal(string $resource): ?JSONResponse {
		$refusal = $this->requireWriteScope(scope: 'besluiten.bijwerken');
		if ($refusal !== null || $resource !== 'besluitinformatieobjecten') {
			return $refusal;
		}

		return new JSONResponse(
			data: ['detail' => 'Method not allowed'],
			statusCode: Http::STATUS_METHOD_NOT_ALLOWED
		);
	}//end updateRefusal()

	/**
	 * Create a besluit with zaak-besluit sync to ZRC (brc-006).
	 *
	 * After creating the besluit, if it references a zaak, creates a
	 * zaakbesluit relation in the ZRC register.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function createDecisionWithCaseSync(): JSONResponse {
		$response = $this->zgwService->resources()->create(
			$this->zgwRoute(resource: 'besluiten'),
			null,
			true
		);

		// Brc-006: If created successfully and has a zaak, sync to ZRC.
		$data = $response->getData();
		if ($response->getStatus() === Http::STATUS_CREATED && is_array($data) === true) {
			$this->syncDecisionToCase(data: $data);
		}

		return $response;
	}//end createDecisionWithCaseSync()

	/**
	 * Record a created besluit on its zaak in the ZRC register, when it names both.
	 *
	 * @param array<string, mixed> $data The created besluit.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function syncDecisionToCase(array $data): void {
		$caseUrl = $data['case'] ?? '';
		$decisionUrl = $data['url'] ?? '';
		if ($caseUrl !== '' && $decisionUrl !== '') {
			$this->sync->syncCaseDecisionToZrc(caseUrl: $caseUrl, decisionUrl: $decisionUrl);
		}
	}//end syncDecisionToCase()

	/**
	 * Delete a besluit with cascade to BIOs and OIOs (brc-009).
	 *
	 * @param string $uuid The besluit UUID to delete
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function destroyDecision(string $uuid): JSONResponse {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return $this->zgwService->errorAnswers()->unavailable();
		}

		$resource = 'besluiten';
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null) {
			return $this->zgwService->errorAnswers()->mappingNotFound(self::ZGW_API, $resource);
		}

		$refusal = $this->decisions->delete(
			objectService: $objectService,
			mappingConfig: $this->decisionMapping(uuid: $uuid, mappingConfig: $mappingConfig),
			uuid: $uuid,
			request: $this->request
		);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->notifiedDeletion(resource: $resource, uuid: $uuid);
	}//end destroyBesluit()

	/**
	 * The 404 for a resource that exists in neither store; a besluit decidiq holds exists (REQ-BRC-023).
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID.
	 *
	 * @return JSONResponse|null The 404, or null when the resource exists
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function missingDecisionRefusal(string $resource, string $uuid): ?JSONResponse {
		if ($resource === 'besluiten') {
			$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
			if ($mappingConfig !== null && $this->decisionMapping(uuid: $uuid, mappingConfig: $mappingConfig) !== $mappingConfig) {
				return null;
			}
		}

		return $this->missingResourceRefusal(
			objectService: $this->openRegister->objectService(),
			lookup: ['resource' => $resource, 'uuid' => $uuid, 'detail' => 'Not found']
		);
	}//end missingDecisionRefusal()

	/**
	 * The mapping that finds a besluit: decidiq's when decidiq holds it, else the given one.
	 *
	 * A lookup that fails falls back to the given mapping, so the local read answers as before.
	 *
	 * @param string               $uuid          The besluit UUID.
	 * @param array<string, mixed> $mappingConfig The besluiten mapping.
	 *
	 * @return array<string, mixed> The mapping to find the besluit with
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function decisionMapping(string $uuid, array $mappingConfig): array {
		try {
			$records = $this->zgwService->resources()->decidiqBesluiten(mappingConfig: $mappingConfig);

			return $records?->mappingFor(uuid: $uuid, mappingConfig: $mappingConfig) ?? $mappingConfig;
		} catch (\Throwable) {
			return $mappingConfig;
		}
	}//end decisionMapping()

	/**
	 * Publish the delete notification and answer 204.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The deleted resource's UUID.
	 *
	 * @return JSONResponse
	 */
	private function notifiedDeletion(string $resource, string $uuid): JSONResponse {
		$this->zgwService->notifications()->deleted(request: $this->request, zgwApi: self::ZGW_API, resource: $resource, uuid: $uuid);

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end notifiedDeletion()
}//end class
