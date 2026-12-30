<?php

/**
 * RetentionTemplateFigures reads the retention figures out of the report engine's json render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Archival;

/**
 * Turns the json documents of the `retention` and `retention-overdue` templates into the
 * figures the retention route answers with.
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */
final class RetentionTemplateFigures {

	public const TO_DESTROY = 'toDestroy';

	public const TO_TRANSFER = 'toTransfer';

	public const CASES = 'cases';

	public const OVERDUE = 'overdue';

	/**
	 * The year's figures from the `retention` render.
	 *
	 * @param array<string, mixed> $render The json document of the `retention` template.
	 * @param int                  $year   The rendered year.
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
	 *
	 * @return array{year: int, toDestroy: int, toTransfer: int, cases: array<int, array<string, string>>}
	 */
	public function year(array $render, int $year): array {
		return [
			'year' => $year,
			'toDestroy' => $this->count(render: $render, key: self::TO_DESTROY),
			'toTransfer' => $this->count(render: $render, key: self::TO_TRANSFER),
			'cases' => $this->cases(render: $render),
		];
	}//end year()

	/**
	 * The number of cases past their archive action date and still waiting, from the `retention-overdue` render.
	 *
	 * @param array<string, mixed> $render The json document of the `retention-overdue` template.
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
	 *
	 * @return int The overdue count.
	 */
	public function overdue(array $render): int {
		return $this->count(render: $render, key: self::OVERDUE);
	}//end overdue()

	/**
	 * The per-year totals from the `retention-by-year` render, oldest year first, years without a case left out.
	 *
	 * @param array<string, mixed> $render The json document of the `retention-by-year` template.
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
	 *
	 * @return array<int, array{year: int, toDestroy: int, toTransfer: int, total: int}> The years.
	 */
	public function byYear(array $render): array {
		$years = [];
		foreach (['toDestroy' => self::TO_DESTROY, 'toTransfer' => self::TO_TRANSFER, 'total' => 'total'] as $field => $key) {
			foreach ((array)($this->section(render: $render, key: $key)['groups'] ?? []) as $group) {
				$group = (array)$group;
				$year = (int)substr((string)($group['label'] ?? $group['key'] ?? ''), 0, 4);
				if ($year === 0) {
					continue;
				}

				$years[$year] ??= ['year' => $year, 'toDestroy' => 0, 'toTransfer' => 0, 'total' => 0];
				$years[$year][$field] = (int)round((float)($group['value'] ?? 0));
			}
		}

		ksort($years);

		return array_values(array_filter($years, static fn (array $entry): bool => $entry['total'] > 0));
	}//end byYear()

	/**
	 * The value of a counted section, 0 when the render has none.
	 *
	 * @param array<string, mixed> $render The json document.
	 * @param string               $key    The section's key.
	 *
	 * @return int The count.
	 */
	private function count(array $render, string $key): int {
		$group = (array)(((array)($this->section(render: $render, key: $key)['groups'] ?? []))[0] ?? []);
		return (int)round((float)($group['value'] ?? 0));
	}//end count()

	/**
	 * The listed cases, one entry per table row with the route to its detail page.
	 *
	 * @param array<string, mixed> $render The json document of the `retention` template.
	 *
	 * @return array<int, array<string, string>> The cases.
	 */
	private function cases(array $render): array {
		$table = (array)($this->section(render: $render, key: self::CASES)['table'] ?? []);
		$columns = array_values((array)($table['columns'] ?? []));
		$cases = [];
		foreach ((array)($table['rows'] ?? []) as $row) {
			if (is_array($row) === false) {
				continue;
			}

			$cells = array_values($row);
			$case = [];
			foreach ($columns as $index => $column) {
				$case[(string)$column] = trim((string)($cells[$index] ?? ''));
			}

			$case['archiveActionDate'] = substr(($case['archiveActionDate'] ?? ''), 0, 10);
			$case['routeName'] = 'CaseDetail';
			$case['routeId'] = ($case['id'] ?? '');
			$cases[] = $case;
		}

		return $cases;
	}//end cases()

	/**
	 * The section of a render by its key, an empty array when it has none.
	 *
	 * @param array<string, mixed> $render The json document.
	 * @param string               $key    The section's key.
	 *
	 * @return array<string, mixed> The section.
	 */
	private function section(array $render, string $key): array {
		foreach ((array)($render['sections'] ?? []) as $section) {
			if (is_array($section) === true && ($section['key'] ?? null) === $key) {
				return $section;
			}
		}

		return [];
	}//end section()
}//end class
