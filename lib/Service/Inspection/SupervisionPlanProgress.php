<?php

/**
 * How far a year's supervision plan has come, counted from its inspections.
 *
 * The plan stores what is planned per category and nothing else. Completed and
 * cancelled are read off the field inspections that name the category in
 * `planCategory`: an inspection with `completedAt` is completed, one with
 * `cancelledAt` is cancelled, any other is still to do. So an inspection
 * completed in the field counts at once, and no figure can drift from the
 * records it summarises.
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
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Inspection;

use DateTimeImmutable;

/**
 * Count a plan's inspections per category and per quarter.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */
final class SupervisionPlanProgress {

	/**
	 * The figures count the whole year.
	 */
	public const YEAR = 'year';

	/**
	 * The figures count the reader's quarter.
	 */
	public const QUARTER = 'quarter';

	/**
	 * Sums the category rows into the board's figures.
	 *
	 * @var SupervisionPlanFigures
	 */
	private readonly SupervisionPlanFigures $figures;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->figures = new SupervisionPlanFigures();
	}//end __construct()

	/**
	 * The figures of one plan.
	 *
	 * @param array<string, mixed> $records The supervisionPlan record (`plan`), its supervisionPlanCategory rows
	 *                                      (`categories`) and the field inspections naming one of those categories
	 *                                      (`inspections`).
	 * @param array<string, mixed> $reading Optional: `today`, the day the figures are read on (now when absent), and
	 *                                      `period`, `year` (the default) or `quarter`: the board's Jaar | Kwartaal
	 *                                      choice. `quarter` counts the four figures and the category rows over the
	 *                                      reader's quarter (the one the quarter tiles show); the tiles, forecast,
	 *                                      capacity and risk stay on the year.
	 *
	 * @phpstan-param array{plan: array<string, mixed>, categories: list<array<string, mixed>>, inspections: list<array<string, mixed>>} $records
	 * @phpstan-param array{today?: DateTimeImmutable|null, period?: string} $reading
	 *
	 * @return array<string, mixed> Totals, the completion share, capacity and demand, per category and per quarter.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function measure(array $records, array $reading=[]): array {
		$plan        = $records['plan'];
		$categories  = $records['categories'];
		$inspections = $records['inspections'];
		$today       = ($reading['today'] ?? null);
		$period      = ($reading['period'] ?? self::YEAR);

		$year       = (int)($plan['year'] ?? 0);
		$byCategory = $this->groupByCategory(inspections: $inspections);
		$rows       = $this->rowsOf(categories: $categories, byCategory: $byCategory);

		$quarters = $this->quarters(inspections: $this->planned(byCategory: $byCategory, rows: $rows));
		$quarter  = self::currentQuarter(quarters: $quarters, year: $year, today: $today);
		$scope            = ['categories' => $categories, 'inspections' => $inspections, 'period' => $period, 'quarter' => $quarter['quarter']];
		[$period, $shown] = $this->shown(scope: $scope);

		return ['year' => $year, 'period' => $period]
			+ $this->figures->periodTotals(shown: $shown)
			+ $this->figures->hours(plan: $plan, rows: $rows)
			+ ['categories' => $shown, 'quarters' => $quarters, 'quarter' => $quarter]
			+ $this->outlook(plan: $plan, scope: ['categories' => $categories, 'rows' => $rows, 'today' => $today]);
	}//end measure()

	/**
	 * The period shown and its category rows.
	 *
	 * @param array<string, mixed> $scope The plan's categories and field inspections, the period asked for and the current quarter (1 to 4).
	 *
	 * @phpstan-param array{categories: list<array<string, mixed>>, inspections: list<array<string, mixed>>, period: string, quarter: int} $scope
	 *
	 * @return array{0: string, 1: list<array<string, mixed>>} The period and its rows.
	 */
	private function shown(array $scope): array {
		$scope = (new SupervisionPlanQuarter())->narrow(...$scope);

		$byCategory = $this->groupByCategory(inspections: $scope['inspections']);

		return [$scope['period'], $this->rowsOf(categories: $scope['categories'], byCategory: $byCategory)];
	}//end shown()

	/**
	 * The year's forecast, risk, next visits and capacity suggestion.
	 *
	 * @param array<string, mixed> $plan  The plan.
	 * @param array<string, mixed> $scope The plan's categories, the year's category rows, and today (null for now).
	 *
	 * @phpstan-param array{categories: list<array<string, mixed>>, rows: list<array<string, mixed>>, today: DateTimeImmutable|null} $scope
	 *
	 * @return array<string, mixed> `forecast`, `risk`, `riskProfiles` and `capacitySuggestion`.
	 */
	private function outlook(array $plan, array $scope): array {
		$year  = (int)($plan['year'] ?? 0);
		$hours = $this->figures->hours(plan: $plan, rows: $scope['rows']);

		return [
			'forecast'           => self::forecast(rows: $scope['rows'], when: ['year' => $year, 'today' => $scope['today']]),
			'risk'               => $this->riskRows(categories: $this->ordered(categories: $scope['categories'])),
			'riskProfiles'       => $this->nextVisits(categories: $scope['categories'], today: $scope['today']),
			'capacitySuggestion' => (new SupervisionCapacitySuggestion())->suggest(
				categories: $scope['categories'],
				capacity: $hours['capacityHours'],
				demand: $hours['demandHours'],
				year: $year
			),
		];
	}//end outlook()

	/**
	 * Where the year ends at the current pace.
	 *
	 * @param list<array<string, mixed>>                      $rows The year's category rows.
	 * @param array{year: int, today: DateTimeImmutable|null} $when The plan's year, and today (null for now).
	 *
	 * @return list<array<string, mixed>> The forecast row, or none.
	 */
	private static function forecast(array $rows, array $when): array {
		$totals = ['target' => (int)array_sum(array_column($rows, 'planned')), 'completed' => (int)array_sum(array_column($rows, 'completed'))];

		return (new SupervisionPlanForecast())->project(...($totals + $when));
	}//end forecast()

	/**
	 * The categories' risk profiles with their next visits.
	 *
	 * @param list<array<string, mixed>> $categories The plan's categories.
	 * @param DateTimeImmutable|null     $today      Today, or null for now.
	 *
	 * @return list<array<string, mixed>> The profiles.
	 */
	private function nextVisits(array $categories, DateTimeImmutable|null $today): array {
		return (new SupervisionNextVisits())->addTo(
			rows: $this->riskProfiles(categories: $categories),
			today: ($today ?? new DateTimeImmutable())
		);
	}//end nextVisits()

	/**
	 * The frequency per risk profile: one row per category and profile, with the visits it demands.
	 *
	 * @param list<array<string, mixed>> $categories The categories, in their order.
	 *
	 * @return list<array<string, mixed>> Category, profile, objects, visits per year and demand per row.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-2
	 */
	public function riskRows(array $categories): array {
		$rows = [];
		foreach ($categories as $category) {
			$frequencies = $category['riskFrequency'] ?? [];
			if (is_array($frequencies) === false) {
				continue;
			}

			foreach ($frequencies as $frequency) {
				if (is_array($frequency) === false) {
					continue;
				}

				$objects = max(0, (int)($frequency['objects'] ?? 0));
				$visits  = max(0.0, (float)($frequency['visitsPerYear'] ?? 0));
				$rows[]  = [
					'category'      => (string)($category['name'] ?? ''),
					'profile'       => (string)($frequency['profile'] ?? ''),
					'objects'       => $objects,
					'visitsPerYear' => $visits,
					'demand'        => (int)ceil((float)$objects * $visits),
				];
			}
		}

		return $rows;
	}//end riskRows()

	/**
	 * The frequency per risk profile across the categories, as board DqSupervisionPlan's
	 * "Frequency by risk" draws it: one row per profile and visit rate, high first.
	 *
	 * The rate is also given in words' parts: `everyMonths` above one visit a year,
	 * `everyYears` below it, `yearly` at exactly one, so the page can say "Every 6 months",
	 * "Yearly" or "Every 2 years" in the reader's language.
	 *
	 * @param list<array<string, mixed>> $categories The categories.
	 *
	 * @return list<array<string, mixed>> Profile, objects, visits per year, its words' parts and the demand.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
	 */
	public function riskProfiles(array $categories): array {
		$grouped = [];
		foreach ($this->riskRows(categories: $categories) as $row) {
			$key = $row['profile'].'|'.$row['visitsPerYear'];
			if (isset($grouped[$key]) === false) {
				$grouped[$key] = ['profile' => $row['profile'], 'objects' => 0, 'visitsPerYear' => $row['visitsPerYear'], 'demand' => 0];
			}

			$grouped[$key]['objects'] += $row['objects'];
			$grouped[$key]['demand']  += $row['demand'];
		}

		$rank = ['high' => 0, 'medium' => 1, 'low' => 2];
		$rows = array_values($grouped);
		usort(
			$rows,
			static fn (array $left, array $right): int => [($rank[$left['profile']] ?? 3), $left['profile'], -$left['visitsPerYear']]
				<=> [($rank[$right['profile']] ?? 3), $right['profile'], -$right['visitsPerYear']]
		);

		$rate = new SupervisionVisitRate();

		return array_map(static fn (array $row): array => array_merge($row, $rate->inWords(visitsPerYear: $row['visitsPerYear'])), $rows);
	}//end riskProfiles()

	/**
	 * The quarter the reader is in, for the board's four tiles: today's quarter in the
	 * plan's own year, the last quarter of a past year and the first of a coming one.
	 *
	 * @param list<array<string, int>> $quarters The four quarters.
	 * @param int                      $year     The plan's year.
	 * @param DateTimeImmutable|null   $today    The day; now when null.
	 *
	 * @return array<string, int> The quarter's row with its `year`.
	 */
	private static function currentQuarter(array $quarters, int $year, ?DateTimeImmutable $today): array {
		$today       = ($today ?? new DateTimeImmutable());
		$currentYear = (int)$today->format('Y');
		$quarter     = (intdiv((int)$today->format('n') - 1, 3) + 1);
		if ($year < $currentYear) {
			$quarter = 4;
		} else if ($year > $currentYear) {
			$quarter = 1;
		}

		return array_merge($quarters[$quarter - 1], ['year' => $year]);
	}//end currentQuarter()

	/**
	 * The record's uuid, from its top level or its `@self` block.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return string The uuid, '' when it has none.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function idOf(array $record): string {
		$self = $record['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		return (string)($record['id'] ?? ($self['id'] ?? ($record['uuid'] ?? '')));
	}//end idOf()

	/**
	 * The inspections a category demands in a year: objects times visits, rounded up per risk profile.
	 *
	 * @param array<string, mixed> $category The supervisionPlanCategory row.
	 *
	 * @return int The demand; the planned count when the category names no risk frequency.
	 *
	 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
	 */
	public function demandOf(array $category): int {
		$rows = $category['riskFrequency'] ?? [];
		if (is_array($rows) === false || $rows === []) {
			return max(0, (int)($category['planned'] ?? 0));
		}

		$demand = 0;
		foreach ($rows as $row) {
			if (is_array($row) === true) {
				$demand += (int)ceil((float)max(0, (int)($row['objects'] ?? 0)) * max(0.0, (float)($row['visitsPerYear'] ?? 0)));
			}
		}

		return $demand;
	}//end demandOf()

	/**
	 * The inspections per category uuid; one without a category is left out.
	 *
	 * @param list<array<string, mixed>> $inspections The inspections.
	 *
	 * @return array<string, list<array<string, mixed>>> The inspections per category.
	 */
	private function groupByCategory(array $inspections): array {
		$grouped = [];
		foreach ($inspections as $inspection) {
			$category = (string)($inspection['planCategory'] ?? '');
			if ($category !== '') {
				$grouped[$category][] = $inspection;
			}
		}

		return $grouped;
	}//end groupByCategory()

	/**
	 * The categories in their declared order, then by name.
	 *
	 * @param list<array<string, mixed>> $categories The categories.
	 *
	 * @return list<array<string, mixed>> The same rows, ordered.
	 */
	private function ordered(array $categories): array {
		usort(
			$categories,
			static fn (array $left, array $right): int => [(int)($left['order'] ?? PHP_INT_MAX), (string)($left['name'] ?? '')]
				<=> [(int)($right['order'] ?? PHP_INT_MAX), (string)($right['name'] ?? '')]
		);

		return $categories;
	}//end ordered()

	/**
	 * One category's planned, completed, cancelled and remaining, with its demand.
	 *
	 * @param array<string, mixed>       $category    The category row.
	 * @param list<array<string, mixed>> $inspections Its inspections.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function categoryRow(array $category, array $inspections): array {
		$planned   = max(0, (int)($category['planned'] ?? 0));
		$completed = count(array_filter($inspections, static fn (array $row): bool => self::stateOf(inspection: $row) === 'completed'));
		$cancelled = count(array_filter($inspections, static fn (array $row): bool => self::stateOf(inspection: $row) === 'cancelled'));
		$demand    = $this->demandOf(category: $category);

		return [
			'id'          => $this->idOf(record: $category),
			'name'        => (string)($category['name'] ?? ''),
			'planned'     => $planned,
			'completed'   => $completed,
			'cancelled'   => $cancelled,
			'remaining'   => max(0, $planned - $completed - $cancelled),
			'completion'  => $this->figures->percent(part: $completed, whole: $planned),
			'inspectors'  => self::inspectorsOf(inspections: $inspections),
			'label'       => $completed.' of '.$planned,
			'demand'      => $demand,
			'demandHours' => (float)$demand * max(0.0, (float)($category['hoursPerInspection'] ?? 0)),
		];
	}//end categoryRow()

	/**
	 * One row per category, in their order, over the inspections given per category.
	 *
	 * @param list<array<string, mixed>>                $categories The categories.
	 * @param array<string, list<array<string, mixed>>> $byCategory The inspections per category.
	 *
	 * @return list<array<string, mixed>> The rows, as categoryRow() writes them.
	 */
	private function rowsOf(array $categories, array $byCategory): array {
		$rows = [];
		foreach ($this->ordered(categories: $categories) as $category) {
			$rows[] = $this->categoryRow(category: $category, inspections: ($byCategory[$this->idOf(record: $category)] ?? []));
		}

		return $rows;
	}//end rowsOf()

	/**
	 * How many people inspect a category: the distinct `inspectorRef` of its inspections.
	 *
	 * @param list<array<string, mixed>> $inspections The category's inspections.
	 *
	 * @return int The count.
	 */
	private static function inspectorsOf(array $inspections): int {
		$inspectors = [];
		foreach ($inspections as $inspection) {
			$ref = trim((string)($inspection['inspectorRef'] ?? ''));
			if ($ref !== '') {
				$inspectors[$ref] = true;
			}
		}

		return count($inspectors);
	}//end inspectorsOf()

	/**
	 * The inspections of the plan's own categories, in one list.
	 *
	 * @param array<string, list<array<string, mixed>>> $byCategory The inspections per category.
	 * @param list<array<string, mixed>>                $rows       The category rows.
	 *
	 * @return list<array<string, mixed>> The inspections.
	 */
	private function planned(array $byCategory, array $rows): array {
		$inspections = [];
		foreach ($rows as $row) {
			$inspections = array_merge($inspections, ($byCategory[$row['id']] ?? []));
		}

		return $inspections;
	}//end planned()

	/**
	 * The four quarters: scheduled, completed, cancelled and remaining, with a forecast.
	 *
	 * An inspection falls in the quarter of its `scheduledAt`; one with no date is
	 * left out of the quarters but still counts in its category. The forecast is
	 * what the quarter will have completed if everything still open is done.
	 *
	 * @param list<array<string, mixed>> $inspections The inspections.
	 *
	 * @return list<array<string, int>> One row per quarter.
	 */
	private function quarters(array $inspections): array {
		$quarters = [];
		foreach ([1, 2, 3, 4] as $quarter) {
			$quarters[$quarter] = ['quarter' => $quarter, 'scheduled' => 0, 'completed' => 0, 'cancelled' => 0, 'remaining' => 0, 'forecast' => 0];
		}

		foreach ($inspections as $inspection) {
			$quarter = self::quarterOf(date: (string)($inspection['scheduledAt'] ?? ''));
			if ($quarter === null) {
				continue;
			}

			$state = self::stateOf(inspection: $inspection);
			$quarters[$quarter]['scheduled']++;
			$quarters[$quarter][$state]++;
		}

		foreach ($quarters as $quarter => $row) {
			$quarters[$quarter]['forecast'] = $row['completed'] + $row['remaining'];
		}

		return array_values($quarters);
	}//end quarters()

	/**
	 * Completed, cancelled or still to do.
	 *
	 * @param array<string, mixed> $inspection The inspection.
	 *
	 * @return string `completed`, `cancelled` or `remaining`.
	 */
	private static function stateOf(array $inspection): string {
		if (trim((string)($inspection['cancelledAt'] ?? '')) !== '') {
			return 'cancelled';
		}

		if (trim((string)($inspection['completedAt'] ?? '')) !== '') {
			return 'completed';
		}

		return 'remaining';
	}//end stateOf()

	/**
	 * The quarter (1 to 4) of an ISO date, null when it is not one.
	 *
	 * @param string $date The date.
	 *
	 * @return int|null The quarter.
	 */
	private static function quarterOf(string $date): ?int {
		if (preg_match('/^\d{4}-(\d{2})/', $date, $match) !== 1) {
			return null;
		}

		$month = (int)$match[1];
		if ($month < 1 || $month > 12) {
			return null;
		}

		return intdiv($month - 1, 3) + 1;
	}//end quarterOf()

}//end class
