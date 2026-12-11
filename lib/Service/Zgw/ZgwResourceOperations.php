<?php

/**
 * The list, show, create, update and delete of a ZGW resource.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\ZgwBusinessRulesServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the five generic operations on a ZGW resource: it reads the mapping, refuses when the
 * store or the mapping is missing, and hands the request to the part that lists, shows, writes or deletes.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class ZgwResourceOperations {

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface       $zgw           The ZGW service (mapping, request parts, error answers)
	 * @param ZgwResourceParts          $parts         The lister, reader, writer and deleter
	 * @param object|null               $objectService The OpenRegister ObjectService; null when it is not installed
	 * @param DecidiqDecisionStore|null  $besluitStore   Where a new besluit goes when decidiq carries it (REQ-BRC-022)
	 * @param DecidiqBesluitRecords|null $besluitRecords The besluiten decidiq holds, read beside the own schema (REQ-BRC-023)
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgw,
		private readonly ZgwResourceParts $parts,
		private readonly ?object $objectService,
		private readonly ?DecidiqDecisionStore $besluitStore,
		private readonly ?DecidiqBesluitRecords $besluitRecords = null,
	) {
	}//end __construct()

	/**
	 * The business rules every ZGW write is checked against, for callers that check a write themselves.
	 *
	 * @return ZgwBusinessRulesServiceInterface
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function rules(): ZgwBusinessRulesServiceInterface {
		return $this->parts->rules();
	}//end rules()

	/**
	 * List one page of a ZGW resource.
	 *
	 * @param IRequest $request  The request object
	 * @param string   $zgwApi   The ZGW API group
	 * @param string   $resource The ZGW resource name
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function index(IRequest $request, string $zgwApi, string $resource): JSONResponse {
		$route = new ResourceRoute(request: $request, api: $zgwApi, resource: $resource);
		$mappingConfig = $this->mappingOrRefusal(route: $route);
		if ($mappingConfig instanceof JSONResponse) {
			return $mappingConfig;
		}

		return $this->parts->lister()->answer(
			route: $route,
			mappingConfig: $mappingConfig,
			records: fn (): ?DecidiqBesluitRecords => $this->besluitRecordsFor(route: $route, mappingConfig: $mappingConfig)
		);
	}//end index()

	/**
	 * Create an object of a ZGW resource.
	 *
	 * @param IRequest  $request             The request object
	 * @param string    $zgwApi              The ZGW API group
	 * @param string    $resource            The ZGW resource name
	 * @param bool|null $caseClosed          Whether the parent zaak is closed (zrc-007)
	 * @param bool      $hasForceer          Whether the consumer has geforceerd-bijwerken scope
	 * @param bool|null $parentCaseTypeDraft Whether parent zaaktype is draft (ztc-010)
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function create(
		IRequest $request,
		string $zgwApi,
		string $resource,
		?bool $caseClosed,
		bool $hasForceer,
		?bool $parentCaseTypeDraft = null,
	): JSONResponse {
		$route = new ResourceRoute(request: $request, api: $zgwApi, resource: $resource);
		$mappingConfig = $this->mappingOrRefusal(route: $route);
		if ($mappingConfig instanceof JSONResponse) {
			return $mappingConfig;
		}

		return $this->parts->writer()->create(
			draft: new ResourceWrite(route: $route, mapping: $mappingConfig),
			flags: new RuleFlags(action: 'create', parentCaseTypeDraft: $parentCaseTypeDraft, caseClosed: $caseClosed, hasGeforceerd: $hasForceer),
			decidiq: fn (): ?DecidiqDecisionStore => $this->besluitStoreFor(route: $route)
		);
	}//end create()

	/**
	 * Show one object of a ZGW resource.
	 *
	 * @param IRequest $request  The request object
	 * @param string   $zgwApi   The ZGW API group
	 * @param string   $resource The ZGW resource name
	 * @param string   $uuid     The resource UUID
	 *
	 * @return JSONResponse The mapped object, or the 503, 404 or store failure answer
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function show(IRequest $request, string $zgwApi, string $resource, string $uuid): JSONResponse {
		$route = new ResourceRoute(request: $request, api: $zgwApi, resource: $resource, uuid: $uuid);
		$mappingConfig = $this->mappingOrRefusal(route: $route);
		if ($mappingConfig instanceof JSONResponse) {
			return $mappingConfig;
		}

		try {
			$records = $this->besluitRecordsFor(route: $route, mappingConfig: $mappingConfig);
		} catch (\Throwable $e) {
			return $this->zgw->errorAnswers()->storeFailure(error: $e, operation: 'ZGW show', object: $route->objectLabel());
		}

		return $this->parts->reader()->show(route: $route, mappingConfig: $mappingConfig, records: $records);
	}//end show()

	/**
	 * Update (PUT) or patch (PATCH) one object of a ZGW resource.
	 *
	 * @param IRequest  $request       The request object
	 * @param string    $zgwApi        The ZGW API group
	 * @param string    $resource      The ZGW resource name
	 * @param string    $uuid          The resource UUID
	 * @param bool      $partial       Whether this is a partial update (PATCH)
	 * @param bool|null $parentZtDraft Whether parent zaaktype is draft (ztc-010)
	 * @param bool|null $caseClosed    Whether the parent zaak is closed (zrc-007)
	 * @param bool      $hasForceer    Whether consumer has geforceerd-bijwerken
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function update(
		IRequest $request,
		string $zgwApi,
		string $resource,
		string $uuid,
		bool $partial,
		?bool $parentZtDraft,
		?bool $caseClosed,
		bool $hasForceer,
	): JSONResponse {
		// The uuid comes from the URL path: Nextcloud's getParam() merges the JSON body
		// into controller args, so a body "uuid" field can override the route's {uuid}.
		$route = new ResourceRoute(
			request: $request,
			api: $zgwApi,
			resource: $resource,
			uuid: $this->zgw->requestParts()->pathUuid(request: $request, uuid: $uuid)
		);
		$action = match ($partial) { true => 'patch', default => 'update' };
		$flags = new RuleFlags(action: $action, parentCaseTypeDraft: $parentZtDraft, caseClosed: $caseClosed, hasGeforceerd: $hasForceer);

		$draft = $this->existingWrite(route: $route, operation: 'ZGW update');
		if ($draft instanceof JSONResponse) {
			return $draft;
		}

		$records = fn (): ?DecidiqBesluitRecords => $this->besluitRecordsFor(route: $route, mappingConfig: $draft->mapping);

		return $this->parts->writer()->update(draft: $draft, flags: $flags, records: $records);
	}//end update()

	/**
	 * Delete one object of a ZGW resource.
	 *
	 * @param IRequest  $request       The request object
	 * @param string    $zgwApi        The ZGW API group
	 * @param string    $resource      The ZGW resource name
	 * @param string    $uuid          The resource UUID
	 * @param bool|null $parentZtDraft Whether parent zaaktype is draft (ztc-010)
	 * @param bool|null $caseClosed    Whether the parent zaak is closed (zrc-007)
	 * @param bool      $hasForceer    Whether consumer has geforceerd-bijwerken
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function destroy(
		IRequest $request,
		string $zgwApi,
		string $resource,
		string $uuid,
		?bool $parentZtDraft,
		?bool $caseClosed,
		bool $hasForceer,
	): JSONResponse {
		$route = new ResourceRoute(request: $request, api: $zgwApi, resource: $resource, uuid: $uuid);
		$flags = new RuleFlags(action: 'destroy', parentCaseTypeDraft: $parentZtDraft, caseClosed: $caseClosed, hasGeforceerd: $hasForceer);

		$write = $this->existingWrite(route: $route, operation: 'ZGW delete');
		if ($write instanceof JSONResponse) {
			return $write;
		}

		return $this->parts->destroyer()->destroy(write: $write, flags: $flags);
	}//end destroy()

	/**
	 * The mapping configuration of a route, or the answer when the store or the mapping is missing.
	 *
	 * @param ResourceRoute $route The route.
	 *
	 * @return array|JSONResponse The mapping configuration, or the 503 or 404 answer
	 */
	private function mappingOrRefusal(ResourceRoute $route): array|JSONResponse {
		if ($this->objectService === null) {
			return $this->zgw->errorAnswers()->unavailable();
		}

		$mappingConfig = $this->zgw->loadMappingConfig(zgwApi: $route->api, resource: $route->resource);
		if ($mappingConfig === null) {
			return $this->zgw->errorAnswers()->mappingNotFound(zgwApi: $route->api, resource: $route->resource);
		}

		return $mappingConfig;
	}//end mappingOrRefusal()

	/**
	 * The besluiten decidiq holds, when a besluiten mapping reads decidiq beside its own schema.
	 *
	 * @param array<string, mixed> $mappingConfig The besluiten mapping.
	 *
	 * @return DecidiqBesluitRecords|null The records, or null to read the mapped schema alone
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function decidiqBesluiten(array $mappingConfig): ?DecidiqBesluitRecords {
		$records = $this->besluitRecords;
		if ($records === null || $records->readsBeside(mappingConfig: $mappingConfig) === false) {
			return null;
		}

		return $records;
	}//end decidiqBesluiten()

	/**
	 * The decidiq besluit records when this route reads both besluit stores, else null.
	 *
	 * Null without decidiq, for any resource but besluiten, and when the mapping
	 * already points at decidiq's schema (REQ-BRC-020): then there is one store.
	 *
	 * @param ResourceRoute $route         The route.
	 * @param array         $mappingConfig The mapping configuration
	 *
	 * @return DecidiqBesluitRecords|null The records, or null to read the mapped schema alone
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function besluitRecordsFor(ResourceRoute $route, array $mappingConfig): ?DecidiqBesluitRecords {
		if ($route->api !== 'besluiten' || $route->resource !== 'besluiten') {
			return null;
		}

		return $this->decidiqBesluiten(mappingConfig: $mappingConfig);
	}//end besluitRecordsFor()

	/**
	 * The decidiq store when this route writes a new besluit and decidiq carries it, else null.
	 *
	 * @param ResourceRoute $route The route.
	 *
	 * @return DecidiqDecisionStore|null The store, or null to write to the mapped schema
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-new-besluiten-are-written-to-decidiq-req-brc-022
	 */
	private function besluitStoreFor(ResourceRoute $route): ?DecidiqDecisionStore {
		if ($route->api !== 'besluiten' || $route->resource !== 'besluiten') {
			return null;
		}

		if ($this->besluitStore === null || $this->besluitStore->receivesNewDecisions() === false) {
			return null;
		}

		return $this->besluitStore;
	}//end besluitStoreFor()

	/**
	 * The write on a stored object, or the answer when the store, the mapping or the object is missing.
	 *
	 * @param ResourceRoute $route     The route, with the object id.
	 * @param string        $operation What the request asks (`ZGW delete`), for the log
	 *
	 * @return ResourceWrite|JSONResponse The write, or the 503, 404 or 403 answer
	 */
	private function existingWrite(ResourceRoute $route, string $operation): ResourceWrite|JSONResponse {
		$mappingConfig = $this->mappingOrRefusal(route: $route);
		if ($mappingConfig instanceof JSONResponse) {
			return $mappingConfig;
		}

		$records      = fn (): ?DecidiqBesluitRecords => $this->besluitRecordsFor(route: $route, mappingConfig: $mappingConfig);
		$existingData = $this->parts->storedObject()->read(route: $route, mappingConfig: $mappingConfig, operation: $operation, records: $records);
		if ($existingData instanceof JSONResponse) {
			return $existingData;
		}

		return new ResourceWrite(route: $route, mapping: $mappingConfig, existing: $existingData);
	}//end existingWrite()
}//end class
