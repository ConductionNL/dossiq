<?php

/**
 * Dossiq ZTC (Catalogi) Controller
 *
 * Controller for serving ZGW Catalogi API endpoints (catalogussen, zaaktypen,
 * statustypen, resultaattypen, roltypen, eigenschappen, informatieobjecttypen,
 * besluittypen, zaaktype-informatieobjecttypen). Delegates shared operations
 * to ZgwService. Publishing lives in ZtcPublishController.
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
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\RuleFlags;
use OCA\Dossiq\Service\Zgw\ValidityDateFilter;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Service\Zgw\ZtcHelperFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * ZTC (Catalogi) API Controller
 *
 * Handles ZGW Catalogi register resources. Publishing a zaaktype,
 * besluittype or informatieobjecttype is ZtcPublishController's.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class ZtcController extends ZgwController {
	use GuardsZgwRequests;

	/**
	 * The ZGW API identifier for the Catalogi register.
	 *
	 * @var string
	 */
	private const ZGW_API = 'catalogi';

	/**
	 * Resources that need URL validity filtering in responses.
	 *
	 * Maps resource name to the fields containing URL arrays that need filtering,
	 * and the schema config key to look up each referenced type.
	 *
	 * @var array<string, array<string, array{schemaKey: string, nested: bool}>>
	 */
	private const URL_FILTER_FIELDS = [
		'zaaktypen' => [
			'informatieobjecttypen' => [
				'schemaKey' => 'document_type_schema',
				'nested' => false,
			],
			'besluittypen' => [
				'schemaKey' => 'decision_type_schema',
				'nested' => false,
			],
			'deelzaaktypen' => [
				'schemaKey' => 'case_type_schema',
				'nested' => false,
			],
			'gerelateerdeZaaktypen' => [
				'schemaKey' => 'case_type_schema',
				'nested' => true,
			],
		],
		'besluittypen' => [
			'informatieobjecttypen' => [
				'schemaKey' => 'document_type_schema',
				'nested' => false,
			],
			'zaaktypen' => [
				'schemaKey' => 'case_type_schema',
				'nested' => false,
			],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The incoming request.
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param ZgwParentStateResolver $parentState Answers whether the parent zaaktype is a draft.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly ZgwParentStateResolver $parentState,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * List resources of the given type.
	 *
	 * @param string $resource The ZGW resource name (e.g. catalogussen, zaaktypen).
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
		$response = $this->zgwService->resources()->index($this->request, self::ZGW_API, $resource);

		if ($response->getStatus() !== Http::STATUS_OK) {
			return $response;
		}

		$data = $response->getData();
		if (is_array($data) === false || isset($data['results']) === false || is_array($data['results']) === false) {
			return $response;
		}

		$data = $this->postProcessIndex(resource: $resource, data: $data);

		return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
	}//end listOf()

	/**
	 * Filter a page of ZTC results by datumGeldigheid, and enrich and filter each result's
	 * cross-references.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param array $data The page, with its `results` list.
	 *
	 * @return array The processed page.
	 */
	private function postProcessIndex(string $resource, array $data): array {
		// ZTC datumGeldigheid: post-filter results by date validity.
		$dateValidity = $this->request->getParam('datumGeldigheid');
		if ($dateValidity !== null && $dateValidity !== '') {
			$data['results'] = (new ValidityDateFilter())->keep(results: $data['results'], date: $dateValidity);
			$data['count'] = count($data['results']);
		}

		// Enrich cross-references and filter invalid URLs from paginated results.
		if (isset(self::URL_FILTER_FIELDS[$resource]) === true) {
			foreach ($data['results'] as $idx => $item) {
				$item = $this->enrichCrossReferences(resource: $resource, data: $item);
				$data['results'][$idx] = $this->filterValidUrls(resource: $resource, data: $item);
			}
		}

		return $data;
	}//end postProcessIndex()

	/**
	 * Create a new resource of the given type.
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
		return $this->requireWriteScope() ?? $this->createdResource(resource: $resource);
	}//end create()

	/**
	 * Create one resource once the write scope is granted.
	 *
	 * @param string $resource The ZGW resource name.
	 *
	 * @return JSONResponse
	 */
	private function createdResource(string $resource): JSONResponse {
		// Ztc-010: Resolve parent zaaktype draft status for sub-resource creation.
		$body = $this->zgwService->requestParts()->body($this->request);
		$parentCaseTypeDraft = $this->parentDraftOf(resource: $resource, body: $body);

		$this->resolveDocumentTypeName(resource: $resource, body: $body);

		$resources = $this->zgwService->resources();
		$response = $resources->create(
			$this->zgwRoute(api: self::ZGW_API, resource: $resource),
			caseClosed: null,
			hasForceer: true,
			parentCaseTypeDraft: $parentCaseTypeDraft
		);

		return $this->createdAnswer(resource: $resource, response: $response);
	}//end createdResource()

	/**
	 * The parent zaaktype's draft status for a sub-resource named in the body.
	 *
	 * @param string               $resource The ZGW resource name.
	 * @param array<string, mixed> $body     The request body.
	 *
	 * @return bool|null The draft status, or null if not applicable.
	 */
	private function parentDraftOf(string $resource, array $body): bool|null {
		$objects = $this->openRegister->objectService();
		return $this->parentState->resolveParentZaaktypeDraftFromBody(objectService: $objects, resource: $resource, body: $body);
	}//end parentDraftOf()

	/**
	 * Ztc-010m: for a ZIOT, resolve the informatieobjecttype by omschrijving if not a UUID/URL.
	 *
	 * @param string               $resource The ZGW resource name; any other than a ZIOT is left alone.
	 * @param array<string, mixed> $body     The request body.
	 *
	 * @return void
	 */
	private function resolveDocumentTypeName(string $resource, array $body): void {
		if ($resource !== 'zaaktype-informatieobjecttypen') {
			return;
		}

		(new ZtcHelperFactory())->ztcTypeNameResolver(
			zgwService: $this->zgwService,
			openRegister: $this->openRegister,
			logger: $this->logger
		)->resolveInformatieobjecttype(body: $body);
	}//end resolveDocumentTypeName()

	/**
	 * The create answer, its cross-references enriched when the resource was created.
	 *
	 * Without validity filtering: referenced types may not yet be published at creation time.
	 *
	 * @param string       $resource The ZGW resource name.
	 * @param JSONResponse $response The create answer.
	 *
	 * @return JSONResponse
	 */
	private function createdAnswer(string $resource, JSONResponse $response): JSONResponse {
		if (isset(self::URL_FILTER_FIELDS[$resource]) === true
			&& $response->getStatus() === Http::STATUS_CREATED
		) {
			$data = $response->getData();
			$data = $this->enrichCrossReferences(resource: $resource, data: $data);

			return new JSONResponse(data: $data, statusCode: Http::STATUS_CREATED);
		}

		return $response;
	}//end createdAnswer()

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

		return $this->presented(resource: $resource, response: $response);
	}//end shownResource()

	/**
	 * Resolve the parent zaaktype draft status for a sub-resource.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid The resource UUID.
	 *
	 * @return bool|null The parent zaaktype draft status, or null if not applicable.
	 */
	private function resolveParentDraft(string $resource, string $uuid): ?bool {
		$mappingConfig = $this->zgwService->loadMappingConfig(self::ZGW_API, $resource);
		if ($mappingConfig === null || $this->openRegister->objectService() === null) {
			return null;
		}

		try {
			$existingObj = $this->openRegister->objectService()->find(
				$uuid,
				new ObjectFindOptions(
					register: $mappingConfig['sourceRegister'],
					schema: $mappingConfig['sourceSchema']
				)
			);
			$existingData = $this->objectToArray(row: $existingObj);

			return $this->parentState->resolveParentZaaktypeDraft(
				objectService: $this->openRegister->objectService(),
				resource: $resource,
				existingData: $existingData
			);
		} catch (\Throwable $e) {
			// Proceed without parent zaaktype info.
			return null;
		}
	}//end resolveParentDraft()

	/**
	 * Full update (PUT) a resource by UUID.
	 *
	 * For sub-resources of zaaktypen, resolves parentZaaktypeDraft before delegating.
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
		return $this->requireWriteScope() ?? $this->updated(resource: $resource, uuid: $uuid, isPatch: false);
	}//end update()

	/**
	 * Partial update (PATCH) a resource by UUID.
	 *
	 * For sub-resources of zaaktypen, resolves parentZaaktypeDraft before delegating.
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
		return $this->requireWriteScope() ?? $this->updated(resource: $resource, uuid: $uuid, isPatch: true);
	}//end patch()

	/**
	 * Update a resource with its parent zaaktype's draft state, presented.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param string $uuid     The resource UUID.
	 * @param bool   $isPatch  Whether this is a partial update.
	 *
	 * @return JSONResponse
	 */
	private function updated(string $resource, string $uuid, bool $isPatch): JSONResponse {
		$parentZtDraft = $this->resolveParentDraft(resource: $resource, uuid: $uuid);

		$response = $this->zgwService->resources()->update(
			$this->zgwRoute(api: self::ZGW_API, resource: $resource, uuid: $uuid),
			new RuleFlags(
				action: match ($isPatch) { true => 'patch', default => 'update' },
				parentCaseTypeDraft: $parentZtDraft,
				caseClosed: null,
				hasGeforceerd: true
			)
		);

		return $this->presented(resource: $resource, response: $response);
	}//end updated()

	/**
	 * Delete a resource by UUID.
	 *
	 * For sub-resources of zaaktypen, resolves parentZaaktypeDraft before delegating.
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
		$refusal = $this->requireWriteScope();
		if ($refusal !== null) {
			return $refusal;
		}

		$parentZtDraft = $this->resolveParentDraft(resource: $resource, uuid: $uuid);

		return $this->zgwService->resources()->destroy(
			$this->zgwRoute(api: self::ZGW_API, resource: $resource, uuid: $uuid),
			$parentZtDraft,
			null,
			true
		);
	}//end destroy()

	/**
	 * Filter URL arrays in a ZTC response to only include valid/existing references.
	 *
	 * Enrich response data with cross-reference URLs.
	 *
	 * For besluittypen: expand stored UUID arrays (documentTypes, caseTypes) to
	 * full ZGW URLs so that the response includes informatieobjecttypen/zaaktypen.
	 * For zaaktypen: query ZIOT records and besluittype records to populate
	 * informatieobjecttypen and besluittypen arrays.
	 *
	 * @param string $resource The ZGW resource name.
	 * @param array $data The outbound-mapped response data.
	 *
	 * @return array The enriched response data with cross-reference URLs.
	 */
	private function enrichCrossReferences(string $resource, array $data): array {
		$baseUrl = $this->request->getServerProtocol() . '://' . $this->request->getServerHost() . '/index.php/apps/dossiq/api/zgw/catalogi/v1';

		$enricher = (new ZtcHelperFactory())->ztcCrossReferenceEnricher(
			zgwService: $this->zgwService,
			openRegister: $this->openRegister,
			logger: $this->logger
		);

		return $enricher->enrich(resource: $resource, data: $data, baseUrl: $baseUrl);
	}//end enrichCrossReferences()

	/**
	 * The JWT refusal, else the scope refusal for a consumer that may not write the catalogue, else null.
	 *
	 * The JWT is checked first and the scope only for a valid token, so a
	 * write is refused before anything is read or written.
	 *
	 * @return JSONResponse|null The refusal, or null when the write may go ahead.
	 */
	private function requireWriteScope(): ?JSONResponse {
		return $this->scopedWriteRefusal(component: 'ztc', scope: 'catalogi.schrijven');
	}//end requireWriteScope()

	/**
	 * A successful zaaktype or besluittype answer with its cross-references enriched and invalid URLs filtered; any other answer as it is.
	 *
	 * @param string       $resource The ZGW resource name.
	 * @param JSONResponse $response The store's answer.
	 *
	 * @return JSONResponse The answer to send.
	 */
	private function presented(string $resource, JSONResponse $response): JSONResponse {
		// Enrich cross-references and filter invalid URLs.
		if (isset(self::URL_FILTER_FIELDS[$resource]) === true
			&& $response->getStatus() === Http::STATUS_OK
		) {
			$data = $response->getData();
			$data = $this->enrichCrossReferences(resource: $resource, data: $data);
			$filtered = $this->filterValidUrls(resource: $resource, data: $data);

			return new JSONResponse(data: $filtered, statusCode: Http::STATUS_OK);
		}

		return $response;
	}//end presented()

	/**
	 * For zaaktypen and besluittypen, removes URLs from array fields that point to
	 * objects which are not published or not currently valid (date-wise).
	 *
	 * @param string $resource The ZGW resource name.
	 * @param array $data The outbound-mapped response data.
	 *
	 * @return array The filtered response data.
	 */
	private function filterValidUrls(string $resource, array $data): array {
		return (new ZtcHelperFactory())->ztcUrlValidityFilter(zgwService: $this->zgwService, openRegister: $this->openRegister)->filter(
			fieldConfigs: self::URL_FILTER_FIELDS[$resource] ?? [],
			data: $data,
			today: date('Y-m-d')
		);
	}//end filterValidUrls()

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
		return $this->audittrailList(resource: $resource, uuid: $uuid);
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
