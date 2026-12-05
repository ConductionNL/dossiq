<?php

/**
 * The OpenRegister filters a ZGW list query translates to.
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

/**
 * Translates the query parameters of a ZGW list request to OpenRegister filters over a resource's query mapping.
 *
 * Stateless: it reads only the parameters and the mapping it is given.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwQueryFilters {

	/**
	 * Translate ZGW query parameters to OpenRegister filter parameters.
	 *
	 * @param array $params The request query parameters
	 * @param array $mappingConfig The ZGW mapping configuration
	 *
	 * @return array Translated filter parameters
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function fromQuery(array $params, array $mappingConfig): array {
		$queryMapping = $mappingConfig['queryParameterMapping'] ?? [];
		$filters = [];

		$reserved = [
			'page',
			'pageSize',
			'_route',
			'zgwApi',
			'resource',
			'uuid',
		];

		foreach ($params as $key => $value) {
			if (in_array($key, $reserved, true) === true) {
				continue;
			}

			if (isset($queryMapping[$key]) === true) {
				$mapped = $queryMapping[$key];
				$filterKey = $this->filterKeyOf(mapped: $mapped, key: $key);
				$filters[$filterKey] = $this->filterValueOf(mapped: $mapped, value: $value);
			}
		}//end foreach

		return $filters;
	}//end fromQuery()

	/**
	 * The OpenRegister filter key a mapped ZGW query parameter translates to.
	 *
	 * @param array      $mapped The parameter's query mapping
	 * @param int|string $key    The ZGW query parameter
	 *
	 * @return mixed The field, suffixed with `.operator` when the mapping declares one
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function filterKeyOf(array $mapped, int|string $key): mixed {
		$field = $mapped['field'] ?? $key;
		$operator = $mapped['operator'] ?? null;

		$filterKey = $field;
		if ($operator !== null) {
			$filterKey = $field . '.' . $operator;
		}

		return $filterKey;
	}//end filterKeyOf()

	/**
	 * The filter value of a mapped ZGW query parameter, reduced to its last path segment when the mapping extracts a UUID.
	 *
	 * @param array $mapped The parameter's query mapping
	 * @param mixed $value  The query parameter value
	 *
	 * @return mixed The filter value
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function filterValueOf(array $mapped, mixed $value): mixed {
		if (($mapped['extractUuid'] ?? false) === true
			&& is_string($value) === true
		) {
			$parts = explode('/', rtrim($value, '/'));
			$value = end($parts);
		}

		return $value;
	}//end filterValueOf()
}//end class
