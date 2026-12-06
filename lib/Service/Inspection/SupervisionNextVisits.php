<?php

/**
 * When a risk profile's objects come up for their next inspection.
 *
 * The plan holds how many objects a category has per risk profile and how
 * often each returns, not a date per object. So the next visits are the
 * profile's objects spread evenly over one interval from next month on, as the
 * schedule proposal spreads its visits: a profile visited more than once a
 * year is read per month for the coming two months ("12 in November, 9 in
 * December"), one visited yearly or less often per calendar year, the years
 * after the first together ("18 in 2026, 188 in 2027 and 2028").
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

use DateTimeImmutable;

/**
 * A risk profile's next visits, per month or per year.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
final class SupervisionNextVisits {

	/**
	 * The months a profile visited more than once a year is read over, as the board draws it.
	 */
	private const MONTHS_SHOWN = 2;

	/**
	 * Each risk profile row with when its objects come up next (`nextVisits`), as the board's "Next inspection" column.
	 *
	 * @param list<array<string, mixed>> $rows  The rows of SupervisionPlanProgress::riskProfiles().
	 * @param DateTimeImmutable          $today The day the plan is read on.
	 *
	 * @return list<array<string, mixed>> The rows, each with `nextVisits` (see forProfile()).
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function addTo(array $rows, DateTimeImmutable $today): array {
		return array_map(
			fn (array $row): array => $row + [
				'nextVisits' => $this->forProfile(objects: (int)($row['objects'] ?? 0), visitsPerYear: (float)($row['visitsPerYear'] ?? 0), today: $today),
			],
			$rows
		);
	}//end addTo()

	/**
	 * The next visits of one risk profile row.
	 *
	 * @param int               $objects       The profile's objects.
	 * @param float             $visitsPerYear How often each returns.
	 * @param DateTimeImmutable $today         The day the plan is read on.
	 *
	 * @return list<array{count: int, month?: string, years?: list<int>}> Per month (`month`, YYYY-MM) or per calendar
	 *                                                                    year (`years`); none without objects or visits.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function forProfile(int $objects, float $visitsPerYear, DateTimeImmutable $today): array {
		if ($objects <= 0 || $visitsPerYear <= 0.0) {
			return [];
		}

		$interval = max(1, (int)round(12.0 / $visitsPerYear));
		if ($interval < 12) {
			return $this->perMonth(objects: $objects, interval: $interval, today: $today);
		}

		return $this->perYear(objects: $objects, interval: $interval, today: $today);
	}//end forProfile()

	/**
	 * The visits in each of the coming months, for a profile visited more than once a year.
	 *
	 * @param int               $objects  The profile's objects.
	 * @param int               $interval Months between two visits of one object.
	 * @param DateTimeImmutable $today    The day the plan is read on.
	 *
	 * @return list<array{count: int, month: string}> One row per month, in order.
	 */
	private function perMonth(int $objects, int $interval, DateTimeImmutable $today): array {
		$rows  = [];
		$first = $today->modify('first day of next month');
		for ($month = 1; $month <= min(self::MONTHS_SHOWN, $interval); $month++) {
			$upTo   = self::share(objects: $objects, upTo: $month, interval: $interval);
			$before = self::share(objects: $objects, upTo: ($month - 1), interval: $interval);
			$rows[] = [
				'count' => ($upTo - $before),
				'month' => $first->modify('+'.($month - 1).' months')->format('Y-m'),
			];
		}

		return $rows;
	}//end perMonth()

	/**
	 * The visits left in this year, then the rest over the years after, for a profile visited yearly or less.
	 *
	 * @param int               $objects  The profile's objects.
	 * @param int               $interval Months between two visits of one object.
	 * @param DateTimeImmutable $today    The day the plan is read on.
	 *
	 * @return list<array{count: int, years: list<int>}> This year's row (when months are left in it), then the rest.
	 */
	private function perYear(int $objects, int $interval, DateTimeImmutable $today): array {
		$year       = (int)$today->format('Y');
		$monthsLeft = min($interval, 12 - (int)$today->format('n'));
		$thisYear   = self::share(objects: $objects, upTo: $monthsLeft, interval: $interval);

		$rows = [];
		if ($monthsLeft > 0) {
			$rows[] = ['count' => $thisYear, 'years' => [$year]];
		}

		$lastMonth = $today->modify('first day of next month')->modify('+'.($interval - 1).' months');
		$rows[]    = [
			'count' => ($objects - $thisYear),
			'years' => range(($year + 1), max(($year + 1), (int)$lastMonth->format('Y'))),
		];

		return $rows;
	}//end perYear()

	/**
	 * The objects whose visit falls in the first months of the interval, rounded so the parts add up to the whole.
	 *
	 * @param int $objects  The profile's objects.
	 * @param int $upTo     The months counted from the start of the interval.
	 * @param int $interval Months between two visits of one object.
	 *
	 * @return int The objects.
	 */
	private static function share(int $objects, int $upTo, int $interval): int {
		return (int)round($objects * $upTo / $interval);
	}//end share()
}//end class
