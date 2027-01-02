<?php

/**
 * One page of a ZGW resource: the window, the search, the outbound mapping and the envelope.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Lists one page of a ZGW resource over OpenRegister's object store.
 *
 * The page number is at least one and the page size between one and a
 * hundred (twenty when not asked). The query is translated to store filters,
 * one window of the mapped schema is searched (or of both besluit stores,
 * decidiq first, when the service hands over decidiq's records,
 * REQ-BRC-023), each object is mapped outbound and the page is wrapped in
 * the ZGW pagination envelope. The translation, base URL and mapping are
 * asked of the ZGW service, so a service that overrides them lists with
 * its own.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwResourceList {

	/**
	 * Constructor.
	 *
	 * @param ZgwService          $zgw           The ZGW service: query translation, base URL and outbound mapping.
	 * @param ZgwPaginationHelper $pagination    Wraps a page in the ZGW envelope.
	 * @param object              $objectService OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Where a failure is written.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwService $zgw,
		private readonly ZgwPaginationHelper $pagination,
		private readonly object $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The answer to a list request: 404 for a disabled mapping, the page, or a 500 that names nothing of a failure.
	 *
	 * @param ResourceRoute $route         The request, API group and resource
	 * @param array         $mappingConfig The mapping configuration
	 * @param \Closure      $records       Gives decidiq's besluiten when this route reads both stores, else null
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function answer(ResourceRoute $route, array $mappingConfig, \Closure $records): JSONResponse {
		if (($mappingConfig['enabled'] ?? true) === false) {
			$detail = "ZGW mapping for {$route->api}/{$route->resource} is disabled";

			return new JSONResponse(data: ['detail' => $detail], statusCode: Http::STATUS_NOT_FOUND);
		}

		try {
			return $this->page(route: $route, mappingConfig: $mappingConfig, records: $records());
		} catch (\Throwable $e) {
			$this->logger->error('ZGW list error: ' . $e->getMessage(), ['exception' => $e]);

			return new JSONResponse(data: ['detail' => 'Internal server error'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end answer()

	/**
	 * Search one page of a resource and map it outbound.
	 *
	 * @param ResourceRoute              $route         The request, API group and resource
	 * @param array                      $mappingConfig The mapping configuration
	 * @param DecidiqDecisionRecords|null $records       decidiq's besluiten when this route reads both stores, else null
	 *
	 * @return JSONResponse The paginated list
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	public function page(ResourceRoute $route, array $mappingConfig, ?DecidiqDecisionRecords $records): JSONResponse {
		$params  = $route->request->getParams();
		$filters = $this->zgw->fieldMapping()->queryFilters(params: $params, mappingConfig: $mappingConfig);

		[$page, $pageSize] = $this->pageWindow(params: $params);

		$window = ['offset' => (($page - 1) * $pageSize), 'limit' => $pageSize];
		$result = $this->listedPage(filters: $filters, window: $window, mappingConfig: $mappingConfig, records: $records);

		$objects = $result['results'] ?? [];
		$baseUrl = $this->zgw->requestParts()->baseUrl(request: $route->request, zgwApi: $route->api, resource: $route->resource);
		$mapped  = $this->mapListObjects(objects: $objects, mappingConfig: $mappingConfig, baseUrl: $baseUrl);

		return $this->pageResponse(mapped: $mapped, totalCount: $result['total'] ?? count($objects), params: $params, baseUrl: $baseUrl);
	}//end page()

	/**
	 * One page of a resource: of the mapped schema, or of both besluit stores, decidiq first.
	 *
	 * @param array                      $filters       The translated filters.
	 * @param array                      $window        The `offset` and `limit` of the page.
	 * @param array                      $mappingConfig The mapping configuration
	 * @param DecidiqDecisionRecords|null $records       decidiq's besluiten, or null to read the mapped schema alone
	 *
	 * @return array The paginated search result (`results`, `total`)
	 *
	 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md#requirement-the-brc-reads-both-stores-decidiq-first-req-brc-023
	 */
	private function listedPage(array $filters, array $window, array $mappingConfig, ?DecidiqDecisionRecords $records): array {
		if ($records === null) {
			return $this->searchPage(
				searchParams: array_merge($filters, ['_limit' => $window['limit'], '_offset' => $window['offset']]),
				mappingConfig: $mappingConfig
			);
		}

		return $records->pageOverBothStores(
			filters: $filters,
			offset: $window['offset'],
			limit: $window['limit'],
			localSearch: fn (array $params): array => $this->searchPage(searchParams: $params, mappingConfig: $mappingConfig)
		);
	}//end listedPage()

	/**
	 * The page number and page size a list request asks for, clamped.
	 *
	 * @param array $params The request parameters
	 *
	 * @return array{0: int, 1: int} The page (>= 1) and the page size (1..100)
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function pageWindow(array $params): array {
		$page     = max(1, (int)($params['page'] ?? 1));
		$pageSize = max(1, min(100, (int)($params['pageSize'] ?? 20)));

		return [$page, $pageSize];
	}//end pageWindow()

	/**
	 * Wrap one mapped page in the ZGW pagination envelope.
	 *
	 * @param array  $mapped     The mapped objects of the page
	 * @param int    $totalCount The total number of matching objects
	 * @param array  $params     The request parameters
	 * @param string $baseUrl    The resource base URL
	 *
	 * @return JSONResponse The paginated list
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function pageResponse(array $mapped, int $totalCount, array $params, string $baseUrl): JSONResponse {
		[$page, $pageSize] = $this->pageWindow(params: $params);

		$paginatedResult = $this->pagination->wrapResults(
			mappedObjects: $mapped,
			window: ['page' => $page, 'pageSize' => $pageSize, 'totalCount' => $totalCount],
			baseUrl: $baseUrl,
			queryParams: $params
		);

		return new JSONResponse(data: $paginatedResult);
	}//end pageResponse()

	/**
	 * Search one page of the stored objects of a mapping.
	 *
	 * @param array $searchParams  The filters plus `_limit` and `_offset`
	 * @param array $mappingConfig The mapping configuration
	 *
	 * @return array The paginated search result (`results`, `total`)
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function searchPage(array $searchParams, array $mappingConfig): array {
		$query = $this->objectService->buildSearchQuery(
			requestParams: $searchParams,
			register: $mappingConfig['sourceRegister'],
			schema: $mappingConfig['sourceSchema']
		);
		return $this->objectService->searchObjectsPaginated(
			query: $query
		);
	}//end searchPage()

	/**
	 * Map each listed object outbound.
	 *
	 * @param array  $objects       The stored objects
	 * @param array  $mappingConfig The mapping configuration
	 * @param string $baseUrl       The resource base URL
	 *
	 * @return array The mapped objects
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function mapListObjects(array $objects, array $mappingConfig, string $baseUrl): array {
		$outboundMapping = $this->zgw->fieldMapping()->outboundEntity(mappingConfig: $mappingConfig);
		$outbound = new ZgwOutboundMapping(mapping: $outboundMapping, mappingConfig: $mappingConfig, baseUrl: $baseUrl);
		$mapped = [];
		foreach ($objects as $object) {
			$objectData = $object;
			if (is_array($object) === false) {
				$objectData = $object->jsonSerialize();
			}

			$mapped[] = $this->zgw->fieldMapping()->outbound(objectData: $objectData, outbound: $outbound);
		}

		return $mapped;
	}//end mapListObjects()
}//end class
