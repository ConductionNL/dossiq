<?php

/**
 * Dossiq document references
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Zgw
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Controller\EioRelationLookup;
use OCA\Dossiq\Support\NormalisesObjectRows;
use Psr\Log\LoggerInterface;

/**
 * The stored objects that point at a document: the relations (OIO, ZIO, BIO)
 * a delete is refused over, with the refusal when they cannot be searched
 * (drc-008a), and the gebruiksrechten a delete cascades to (drc-008) and whose
 * count decides the document's usage rights indication (drc-006).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DocumentReferences {
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface   $logger  The logger the refusal of an unchecked delete is logged to.
	 * @param MappedObjectCalls $objects The calls on the object service for an object of a mapped schema.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly MappedObjectCalls $objects,
	) {
	}//end __construct()

	/**
	 * The ids of the first relations found to a document, searching the given schemas in order (drc-008a VNG).
	 *
	 * @param object                                           $objectService The OpenRegister object service.
	 * @param array<int, array{register: mixed, schema: mixed}> $schemas       The register and schema of each relation mapping.
	 * @param string                                           $eioUuid       The document UUID.
	 *
	 * @return array List of related object IDs linked to this document, [] when none.
	 *
	 * @throws \Throwable When a schema cannot be searched.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function relationIds(object $objectService, array $schemas, string $eioUuid): array {
		$lookup = new EioRelationLookup(objectService: $objectService, eioUuid: $eioUuid);
		foreach ($schemas as $schemaInfo) {
			$ids = $this->searchRelationsInSchema(lookup: $lookup, schemaInfo: $schemaInfo);
			if (empty($ids) === false) {
				return $ids;
			}
		}

		return [];
	}//end relationIds()

	/**
	 * The rule result when the relation check of a document delete could not run (drc-008a).
	 *
	 * The same refusal the rules give, logged with the rule and the document.
	 *
	 * @param string $uuid  The document uuid.
	 * @param string $cause Why the check could not run.
	 *
	 * @return array The rule result.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function relationCheckRefusal(string $uuid, string $cause): array {
		return (new ZtcHelperFactory())->zgwRuleResults(logger: $this->logger)
			->notVerified(rule: 'drc-008a', object: 'document ' . $uuid, cause: $cause);
	}//end relationCheckRefusal()

	/**
	 * Delete the gebruiksrechten of a document (drc-008).
	 *
	 * @param object     $objectService The OpenRegister object service.
	 * @param array|null $grConfig      The gebruiksrechten mapping.
	 * @param string     $eioUuid       The document UUID.
	 *
	 * @return bool False when the mapping names no searchable register and schema, so nothing could be searched.
	 *
	 * @throws \Throwable When the search or a delete fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function deleteUsageRightsOf(object $objectService, ?array $grConfig, string $eioUuid): bool {
		$grScope = $this->searchScope(mappingConfig: $grConfig);
		if ($grScope === null) {
			return false;
		}

		$params = ['document' => '%' . $eioUuid . '%', '_limit' => 100];
		$query = $objectService->buildSearchQuery(requestParams: $params, register: $grScope->register, schema: $grScope->schema);
		$result = $objectService->searchObjectsPaginated(query: $query);

		$this->deleteAll(objectService: $objectService, rights: ($result['results'] ?? []));

		return true;
	}//end deleteUsageRightsOf()

	/**
	 * Delete each gebruiksrecht of a search result.
	 *
	 * @param object   $objectService The object service
	 * @param iterable $rights        The gebruiksrechten found
	 *
	 * @return void
	 */
	private function deleteAll(object $objectService, iterable $rights): void {
		foreach ($rights as $gr) {
			$grData = $this->objectToArray(row: $gr);

			$grUuid = $grData['id'] ?? ($grData['@self']['id'] ?? '');
			if ($grUuid !== '') {
				$this->objects->delete(objectService: $objectService, uuid: $grUuid);
			}
		}
	}//end deleteAll()

	/**
	 * How many gebruiksrechten point at a document (drc-006).
	 *
	 * An unsearchable scope answers a search with an empty page and no error
	 * ({@see ZgwSearchScope}), so its zero would prove nothing: such a mapping
	 * is not searched at all.
	 *
	 * @param object     $objectService The OpenRegister object service.
	 * @param array|null $grConfig      The gebruiksrechten mapping.
	 * @param string     $eioUuid       The document UUID.
	 *
	 * @return mixed The total the search answers, null when the mapping names no searchable register and schema.
	 *
	 * @throws \Throwable When the search fails.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function countUsageRightsOf(object $objectService, ?array $grConfig, string $eioUuid): mixed {
		$grScope = $this->searchScope(mappingConfig: $grConfig);
		if ($grScope === null) {
			return null;
		}

		$query = $objectService->buildSearchQuery(
			requestParams: ['document' => $eioUuid, '_limit' => 1],
			register: $grScope->register,
			schema: $grScope->schema
		);
		$result = $objectService->searchObjectsPaginated(query: $query);

		return $result['total'] ?? count($result['results'] ?? []);
	}//end countUsageRightsOf()

	/**
	 * The search scope of a mapping, null when it names no searchable register and schema.
	 *
	 * @param array|null $mappingConfig The mapping.
	 *
	 * @return ZgwSearchScope|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function searchScope(?array $mappingConfig): ?ZgwSearchScope {
		return (new ZgwSearchScopes())->ofMapping(mappingConfig: $mappingConfig);
	}//end searchScope()

	/**
	 * Search for document relations in a specific schema.
	 *
	 * @param EioRelationLookup $lookup     The lookup: the object service and the document UUID.
	 * @param array             $schemaInfo The register and schema to search.
	 *
	 * @return array List of related object IDs. Empty means the search ran and found none.
	 *
	 * @throws \Throwable When the schema cannot be searched.
	 */
	private function searchRelationsInSchema(EioRelationLookup $lookup, array $schemaInfo): array {
		// Try exact UUID match (OIO may store just the UUID).
		$exact = $this->relationSearch(schemaInfo: $schemaInfo, requestParams: ['document' => $lookup->eioUuid, '_limit' => 1]);
		$ids = $this->relationIdsMatching(lookup: $lookup, search: $exact);
		if (empty($ids) === false) {
			return $ids;
		}

		// Fallback: full-text search by UUID (document field stores
		// the full URL, and field-specific LIKE is not supported).
		$fullText = $this->relationSearch(schemaInfo: $schemaInfo, requestParams: ['_search' => $lookup->eioUuid, '_limit' => 1]);

		return $this->relationIdsMatching(lookup: $lookup, search: $fullText);
	}//end searchRelationsInSchema()

	/**
	 * One relation search in a schema.
	 *
	 * @param array $schemaInfo    The register and schema to search.
	 * @param array $requestParams The search parameters.
	 *
	 * @return RelationSearch
	 */
	private function relationSearch(array $schemaInfo, array $requestParams): RelationSearch {
		return new RelationSearch(register: $schemaInfo['register'], schema: $schemaInfo['schema'], requestParams: $requestParams);
	}//end relationSearch()

	/**
	 * The ids of the relations one search finds.
	 *
	 * @param EioRelationLookup $lookup The lookup: the object service.
	 * @param RelationSearch    $search The register, schema and parameters to search with.
	 *
	 * @return array The ids found, [] when none.
	 */
	private function relationIdsMatching(EioRelationLookup $lookup, RelationSearch $search): array {
		$query = $lookup->objectService->buildSearchQuery(
			requestParams: $search->requestParams,
			register: $search->register,
			schema: $search->schema
		);

		return $this->extractIdsFromResults(result: $lookup->objectService->searchObjectsPaginated(query: $query));
	}//end relationIdsMatching()

	/**
	 * Extract IDs from a search result set.
	 *
	 * @param array $result The search result from searchObjectsPaginated
	 *
	 * @return array<string> Array of object IDs
	 */
	private function extractIdsFromResults(array $result): array {
		$ids = array_map(
			fn (mixed $obj): mixed => $this->idOf(data: $this->objectToArray(row: $obj)),
			$result['results'] ?? []
		);

		return array_values(array_filter($ids, static fn (mixed $id): bool => $id !== null));
	}//end extractIdsFromResults()

	/**
	 * The id of a stored row: its own, else the one in its metadata.
	 *
	 * @param array $data The row.
	 *
	 * @return mixed The id, null when the row carries none.
	 */
	private function idOf(array $data): mixed {
		return $data['id'] ?? ($data['@self']['id'] ?? null);
	}//end idOf()
}//end class
