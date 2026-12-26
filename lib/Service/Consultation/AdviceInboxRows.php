<?php

/**
 * Dossiq AdviceInboxRows.
 *
 * The inbox rows of an advisory body: searched, filtered, sorted and paged.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

/**
 * Narrow, order and cut the inbox rows the way the query asks.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
 */
class AdviceInboxRows {

	/**
	 * The inbox fields a reader may sort on besides the deadline.
	 *
	 * @var string[]
	 */
	private const SORTABLE = ['consultationNumber', 'subject', 'applicant', 'adviceAuthority', 'status', 'priority'];

	/**
	 * The rows that match the search text and the status of the query.
	 *
	 * @param array<int, array<string, mixed>> $rows  The team rows.
	 * @param array<string, mixed>             $query `search` and `status`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public function filteredRows(array $rows, array $query): array {
		$filter = [
			'search' => mb_strtolower(trim((string)($query['search'] ?? ''))),
			'status' => trim((string)($query['status'] ?? '')),
		];

		return array_values(array_filter($rows, fn (array $row): bool => $this->matches(row: $row, filter: $filter)));
	}//end filteredRows()

	/**
	 * Whether a row has the filter's status and holds its search text.
	 *
	 * @param array<string, mixed>  $row    The inbox row.
	 * @param array<string, string> $filter The lower-cased `search` and the `status`.
	 *
	 * @return bool
	 */
	private function matches(array $row, array $filter): bool {
		if ($filter['status'] !== '' && $row['status'] !== $filter['status']) {
			return false;
		}

		$text = mb_strtolower(implode(' ', [$row['consultationNumber'], $row['subject'], $row['applicant'], $row['adviceAuthority']]));

		return $filter['search'] === '' || str_contains($text, $filter['search']) === true;
	}//end matches()

	/**
	 * The rows in the order the query asks for.
	 *
	 * @param array<int, array<string, mixed>> $rows  The team rows.
	 * @param array<string, mixed>             $query `orderField` and `orderDirection`.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public function sortedRows(array $rows, array $query): array {
		$field = $this->sortField(query: $query);
		if ($field !== '') {
			usort($rows, static fn (array $first, array $second): int => strcmp((string)$first[$field], (string)$second[$field]));
		}

		if (strtolower((string)($query['orderDirection'] ?? 'asc')) === 'desc') {
			$rows = array_reverse($rows);
		}

		return $rows;
	}//end sortedRows()

	/**
	 * The row field the query sorts on; empty for the deadline order or a field a reader may not sort on.
	 *
	 * @param array<string, mixed> $query `orderField`.
	 *
	 * @return string
	 */
	private function sortField(array $query): string {
		$field = (string)($query['orderField'] ?? '');
		if (in_array($field, self::SORTABLE, true) === true) {
			return $field;
		}

		return '';
	}//end sortField()

	/**
	 * One page of the rows, with the totals.
	 *
	 * @param array<int, array<string, mixed>> $rows  The filtered and sorted rows.
	 * @param array<string, mixed>             $query `page` and `limit`.
	 *
	 * @return array<string, mixed> `{results, total, page, pages}`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
	 */
	public function pageOf(array $rows, array $query): array {
		$limit = max(1, min(500, (int)($query['limit'] ?? 20)));
		$total = count($rows);
		$pages = max(1, (int)ceil($total / $limit));
		$page  = max(1, min($pages, (int)($query['page'] ?? 1)));
		$slice = array_slice($rows, ($page - 1) * $limit, $limit);

		return [
			'results' => $this->resultsOf(slice: $slice),
			'total'   => $total,
			'page'    => $page,
			'pages'   => $pages,
		];
	}//end pageOf()

	/**
	 * The page's rows with the case and consultation ids and the latest response date put on them.
	 *
	 * @param array<int, array<string, mixed>> $slice The rows of one page.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function resultsOf(array $slice): array {
		return array_map(
			static fn (array $row): array => (['id' => $row['parentCase'], 'consultationId' => $row['id'], 'latestResponseDate' => $row['deadline']] + $row),
			$slice
		);
	}//end resultsOf()
}//end class
