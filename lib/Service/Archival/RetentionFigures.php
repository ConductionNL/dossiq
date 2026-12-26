<?php

/**
 * Dossiq RetentionFigures.
 *
 * The figures of the retention report behind the Archiving card on the reports
 * page (board DqRapportages; dossiq#5279): of the closed cases with an archive
 * action date, how many are destroyed and how many transferred in the chosen
 * year, how many passed their action date and are still waiting, the cases per
 * year their retention period ends, and the chosen year's cases in date order.
 * Pure: no I/O.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Archival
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
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Archival;

/**
 * Counts closed cases by archive action and the year it falls in.
 *
 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
 */
class RetentionFigures {
	/**
	 * The archive nominations: destroyed, or kept permanently and transferred.
	 */
	public const DESTROY = 'vernietigen';
	public const TRANSFER = 'blijvend_bewaren';

	/**
	 * The archive status of a case whose action has not been carried out.
	 */
	public const WAITING = 'nog_te_archiveren';

	/**
	 * The figures for one year.
	 *
	 * @param list<array<string, mixed>> $cases The closed cases with an archive action date.
	 * @param int                        $year  The chosen year.
	 * @param string                     $today Today as Y-m-d.
	 *
	 * @return array<string, mixed> `year`, `toDestroy`, `toTransfer`, `overdue`, `byYear` and `cases`.
	 *
	 * @spec openspec/specs/retention-report/spec.md#requirement-the-retention-report-counts-closed-cases-by-the-year-their-retention-period-ends
	 */
	public function compute(array $cases, int $year, string $today): array {
		$rows   = self::rowsOf(cases: $cases);
		$inYear = array_values(array_filter($rows, static fn (array $row): bool => self::actionYearOf(row: $row) === $year));
		usort($inYear, static fn (array $a, array $b): int => strcmp($a['archiveActionDate'], $b['archiveActionDate']));
		$counts = array_count_values(array_column($inYear, 'archiveNomination'));

		return [
			'year' => $year,
			'toDestroy' => (int)($counts[self::DESTROY] ?? 0),
			'toTransfer' => (int)($counts[self::TRANSFER] ?? 0),
			'overdue' => self::overdueOf(rows: $rows, today: $today),
			'byYear' => self::byYearOf(rows: $rows),
			'cases' => $inYear,
		];
	}//end compute()

	/**
	 * The retention rows of the cases that carry an archive action date.
	 *
	 * @param array<int, array<string, mixed>> $cases The cases.
	 *
	 * @return array<int, array<string, string>> The rows, in case order.
	 */
	private static function rowsOf(array $cases): array {
		$rows = [];
		foreach ($cases as $case) {
			$row = self::rowOf(case: $case);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * The year a row's archive action falls in.
	 *
	 * @param array<string, string> $row The row.
	 *
	 * @return int The year.
	 */
	private static function actionYearOf(array $row): int {
		return (int)substr($row['archiveActionDate'], 0, 4);
	}//end actionYearOf()

	/**
	 * How many rows still wait while their action date has passed.
	 *
	 * @param array<int, array<string, string>> $rows  The rows.
	 * @param string                            $today Today, Y-m-d.
	 *
	 * @return int The overdue count.
	 */
	private static function overdueOf(array $rows, string $today): int {
		$overdue = 0;
		foreach ($rows as $row) {
			if ($row['archiveStatus'] === self::WAITING && $row['archiveActionDate'] < $today) {
				$overdue++;
			}
		}

		return $overdue;
	}//end overdueOf()

	/**
	 * The per-year totals, oldest year first.
	 *
	 * @param array<int, array<string, string>> $rows The rows.
	 *
	 * @return array<int, array{year: int, toDestroy: int, toTransfer: int, total: int}> The years.
	 */
	private static function byYearOf(array $rows): array {
		$byYear = [];
		foreach ($rows as $row) {
			$actionYear = self::actionYearOf(row: $row);
			$byYear[$actionYear] ??= ['year' => $actionYear, 'toDestroy' => 0, 'toTransfer' => 0, 'total' => 0];
			$byYear[$actionYear]['total']++;
			$byYear[$actionYear][self::counterOf(nomination: $row['archiveNomination'])]++;
		}

		ksort($byYear);

		return array_values($byYear);
	}//end byYearOf()

	/**
	 * The counter a nomination adds to.
	 *
	 * @param string $nomination The archive nomination.
	 *
	 * @return string `toDestroy` or `toTransfer`.
	 */
	private static function counterOf(string $nomination): string {
		if ($nomination === self::DESTROY) {
			return 'toDestroy';
		}

		return 'toTransfer';
	}//end counterOf()

	/**
	 * A case as the report's row, or null when it has no archive action to count.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return array<string, string>|null The row.
	 */
	private static function rowOf(array $case): ?array {
		$date = substr(trim((string)($case['archiveActionDate'] ?? '')), 0, 10);
		$nomination = trim((string)($case['archiveNomination'] ?? ''));
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || in_array($nomination, [self::DESTROY, self::TRANSFER], true) === false) {
			return null;
		}

		$id = (string)($case['id'] ?? ($case['@self']['id'] ?? ''));

		return [
			'id' => $id,
			'identifier' => trim((string)($case['identifier'] ?? '')),
			'title' => trim((string)($case['title'] ?? '')),
			'archiveNomination' => $nomination,
			'archiveActionDate' => $date,
			'archiveStatus' => trim((string)($case['archiveStatus'] ?? '')),
			'routeName' => 'CaseDetail',
			'routeId' => $id,
		];
	}//end rowOf()
}//end class
