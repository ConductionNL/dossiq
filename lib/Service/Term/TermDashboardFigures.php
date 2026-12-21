<?php

/**
 * Dossiq TermDashboardFigures.
 *
 * The figures the deadline dashboard leads with: the terms that still run,
 * the ones ending within a week or already past their end, the penalty
 * payments still accruing, and the share decided on time per case type.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/specs/termijn-reporting/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Service\Money\MoneyConfigKeys;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Term\DayCount;
use OCP\IL10N;

/**
 * Computes the deadline dashboard's running figures and on-time shares, and
 * the KPI counters (moved here unchanged out of
 * DeadlineReportingService::getTermijnKpi()).
 *
 * @spec openspec/specs/termijn-reporting/spec.md
 */
class TermDashboardFigures {
	use SearchesObjects;

	/**
	 * The statuses of a term that still runs.
	 *
	 * @var array<int, string>
	 */
	private const RUNNING = ['lopend', 'paused', 'verlengd'];

	/**
	 * The KPI counters before any row is counted.
	 *
	 * @var array{total:int,within:int,missed:int,overrun:int,durations:array<int,int>}
	 */
	private const EMPTY_TALLY = [
		'total' => 0,
		'within' => 0,
		'missed' => 0,
		'overrun' => 0,
		'durations' => [],
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService      $settingsService Settings and the object service.
	 * @param TermCaseTypeResolver $caseTypes       Resolves each term's case type.
	 * @param IL10N|null           $l10n            Words the notes under the figures; without it they are empty.
	 * @param TermOutcome          $outcomes        Classifies each term as met, missed, running or suspended.
	 * @param DayCount             $days            Counts the days between two moments.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TermCaseTypeResolver $caseTypes,
		private readonly ?IL10N $l10n = null,
		private readonly TermOutcome $outcomes = new TermOutcome(),
		private readonly DayCount $days = new DayCount(),
	) {
	}//end __construct()

	/**
	 * The window the share on time covers: the one given, else the quarter
	 * that holds the day.
	 *
	 * @param DateTimeImmutable|null $today The day; now when absent.
	 * @param string|null            $from  First day (YYYY-MM-DD) of a given window.
	 * @param string|null            $until Last day (YYYY-MM-DD) of a given window.
	 *
	 * @return array{from: string, until: string}
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	public function window(?DateTimeImmutable $today, ?string $from, ?string $until): array {
		if ($from !== null && $from !== '') {
			return ['from' => substr($from, 0, 10), 'until' => substr((string)($until ?? '2999-12-31'), 0, 10)];
		}

		$day = ($today ?? new DateTimeImmutable());
		$firstMonth = ((int)floor(((int)$day->format('n') - 1) / 3) * 3) + 1;
		$start = $day->setDate((int)$day->format('Y'), $firstMonth, 1);

		return ['from' => $start->format('Y-m-d'), 'until' => $start->modify('+3 months -1 day')->format('Y-m-d')];
	}//end window()

	/**
	 * Every figure the dashboard adds to the KPI row.
	 *
	 * @param array<int, array<string, mixed>>    $rows    All term instances.
	 * @param DateTimeImmutable|null              $today   The day the figures are read on; now when absent.
	 * @param array<string, array<string, mixed>> $perType The per case type aggregates of the window.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	public function forDashboard(array $rows, ?DateTimeImmutable $today, array $perType): array {
		return [
			...$this->running(rows: $rows, today: ($today ?? new DateTimeImmutable())),
			...$this->penalties(),
			'onTimeByCaseType' => $this->onTime(perType: $perType),
		];
	}//end forDashboard()

	/**
	 * Count the terms that still run: all of them, those ending within seven
	 * days, those already past their end date, and the case types they span.
	 *
	 * @param array<int, array<string, mixed>> $rows  Instance rows.
	 * @param DateTimeImmutable                $today The day the figures are read on.
	 *
	 * @return array{runningCount:int,runningCaseTypeCount:int,dueThisWeekCount:int,dueThisWeekNote:string,overdueCount:int}
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function running(array $rows, DateTimeImmutable $today): array {
		$running = self::runningRows(rows: $rows);
		$ends = self::endDates(rows: $running);
		$weekEnds = self::endingWithinWeek(ends: $ends, today: $today);
		$types = $this->caseTypes->resolve(rows: $running);

		return [
			'runningCount' => count($running),
			'runningCaseTypeCount' => count(array_unique(array_column($types['byRow'], 'key'))),
			'dueThisWeekCount' => count($weekEnds),
			'dueThisWeekNote' => $this->leadCaseTypeNote(types: array_intersect_key($types['byRow'], $weekEnds)),
			'overdueCount' => count(self::endingBefore(ends: $ends, day: $today->format('Y-m-d'))),
		];
	}//end running()

	/**
	 * The end date (Y-m-d) of each row that has one, keyed like the rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Instance rows.
	 *
	 * @return array<int, string>
	 */
	private static function endDates(array $rows): array {
		return array_filter(array_map(static fn (array $row): string => substr((string)($row['endDateCurrent'] ?? ''), 0, 10), $rows));
	}//end endDates()

	/**
	 * The end dates that fall before the given day.
	 *
	 * @param array<int, string> $ends End dates (Y-m-d), keyed like the rows.
	 * @param string             $day  The day (Y-m-d).
	 *
	 * @return array<int, string>
	 */
	private static function endingBefore(array $ends, string $day): array {
		return array_filter($ends, static fn (string $end): bool => $end < $day);
	}//end endingBefore()

	/**
	 * The end dates from today up to and including seven days later.
	 *
	 * @param array<int, string> $ends  End dates (Y-m-d), keyed like the rows.
	 * @param DateTimeImmutable  $today The day the figures are read on.
	 *
	 * @return array<int, string>
	 */
	private static function endingWithinWeek(array $ends, DateTimeImmutable $today): array {
		$todayDate = $today->format('Y-m-d');
		$weekEnd = $today->modify('+7 days')->format('Y-m-d');

		return array_filter($ends, static fn (string $end): bool => $end >= $todayDate && $end <= $weekEnd);
	}//end endingWithinWeek()

	/**
	 * The term instances that are running.
	 *
	 * @param array<int, array<string, mixed>> $rows The term instances.
	 *
	 * @return array<int, array<string, mixed>> The running ones, reindexed.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private static function runningRows(array $rows): array {
		return array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => in_array((string)($row['status'] ?? ''), self::RUNNING, true)
			)
		);
	}//end runningRows()

	/**
	 * The case type most of the given terms belong to, as "2 at Woo-verzoek";
	 * empty without terms, without a titled case type or without words.
	 *
	 * @param array<int, array{key: string, title: string}> $types The case type of each term.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function leadCaseTypeNote(array $types): string {
		$titled = array_filter($types, static fn (array $type): bool => $type['title'] !== '');
		if ($titled === [] || $this->l10n === null) {
			return '';
		}

		$counts = array_count_values(array_column($titled, 'key'));
		arsort($counts);
		$lead = array_key_first($counts);
		$titles = array_column($titled, 'title', 'key');

		return $this->l10n->n('%n at %s', '%n at %s', $counts[$lead], [$titles[$lead]]);
	}//end leadCaseTypeNote()

	/**
	 * How far the running penalties are, as "1 case, day 9 of 42": the day of
	 * the longest running one and the last day its rate bands reach. Empty
	 * without a running penalty or without words.
	 *
	 * @param array<int, array<string, mixed>> $running The running penalty calculations.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function penaltyNote(array $running): string {
		if ($running === [] || $this->l10n === null) {
			return '';
		}

		$longest = $this->longestRunning(running: $running);
		$day = (int)($longest['currentDag'] ?? 0);
		$lastDay = $this->lastRateDay(calculation: $longest);
		$count = count(value: $running);

		if ($lastDay === 0) {
			return $this->l10n->n('%n case, day %s', '%n cases, the longest at day %s', $count, [$day]);
		}

		return $this->l10n->n('%n case, day %1$s of %2$s', '%n cases, the longest at day %1$s of %2$s', $count, [$day, $lastDay]);
	}//end penaltyNote()

	/**
	 * The running penalty that has run the most days.
	 *
	 * @param array<int, array<string, mixed>> $running The running penalty calculations, at least one.
	 *
	 * @return array<string, mixed>
	 */
	private function longestRunning(array $running): array {
		$longest = $running[0];
		foreach ($running as $row) {
			if ((int)($row['currentDag'] ?? 0) > (int)($longest['currentDag'] ?? 0)) {
				$longest = $row;
			}
		}

		return $longest;
	}//end longestRunning()

	/**
	 * The last day a calculation's rate bands reach (42 under Awb 4:17), or 0
	 * without bands.
	 *
	 * @param array<string, mixed> $calculation The penalty calculation.
	 *
	 * @return int
	 */
	private function lastRateDay(array $calculation): int {
		$lastDay = 0;
		foreach ((array)($calculation['rateBands'] ?? []) as $band) {
			$upTo = 0;
			if (is_array($band) === true) {
				$upTo = (int)($band['upTo'] ?? 0);
			}

			if ($upTo > $lastDay) {
				$lastDay = $upTo;
			}
		}

		return $lastDay;
	}//end lastRateDay()

	/**
	 * Sum the penalty payments that are still accruing, in euros.
	 *
	 * @return array{penaltyRunningEuros:float,penaltyRunningCount:int,penaltyRunningNote:string}
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function penalties(): array {
		$rows = $this->accruingRows();
		if ($rows === null) {
			return ['penaltyRunningEuros' => 0.0, 'penaltyRunningCount' => 0, 'penaltyRunningNote' => ''];
		}

		$running = array_filter($rows, static fn (array $row): bool => (string)($row['status'] ?? '') === 'lopend');
		$cents = array_sum(array_map(static fn (array $row): int => (int)($row['cumulativeAmount'] ?? 0), $running));

		return [
			'penaltyRunningEuros' => round($cents / 100, 2),
			'penaltyRunningCount' => count($running),
			'penaltyRunningNote'  => $this->penaltyNote(running: array_values($running)),
		];
	}//end penalties()

	/**
	 * Every accruing amount in the register; empty when the read fails, null
	 * when no object service, register or accruing amount schema is set.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function accruingRows(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue(MoneyConfigKeys::ACCRUING_AMOUNT_SCHEMA);
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		try {
			return $this->searchObjectsAsArrays(objectService: $objectService, register: $register, schema: $schema, filters: []);
		} catch (\Throwable $e) {
			return [];
		}
	}//end accruingRows()

	/**
	 * The share of decided terms met per case type, as parallel arrays a
	 * chart reads directly. A case type with nothing decided is left out.
	 *
	 * @param array<string, array<string, mixed>> $perType The per case type aggregates.
	 *
	 * @return array{labels:array<int,string>,shares:array<int,float>}
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	private function onTime(array $perType): array {
		$decided = array_filter($perType, static fn (array $row): bool => $row['withinTermPct'] !== null);

		$labels = [];
		foreach ($decided as $key => $row) {
			$labels[] = (string)$key;
			if ((string)$row['title'] !== '') {
				$labels[array_key_last($labels)] = (string)$row['title'];
			}
		}

		return [
			'labels' => $labels,
			'shares' => array_values(array_map(static fn (array $row): float => (float)$row['withinTermPct'], $decided)),
		];
	}//end onTime()

	/**
	 * The penalty the counted terms owe, in cents: what each term's accruing amounts hold.
	 *
	 * Counts the same rows as {@see self::tally()}: every term, or those of one case type.
	 *
	 * @param array<int, array<string, mixed>>        $rows     Instance rows.
	 * @param array<string, mixed>                    $filters  Optional filters (caseType).
	 * @param array<string, array<string, mixed>>     $accruals Per instance id: `cents`, the definitive (else accrued) amount.
	 *
	 * @return int The total in cents.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 */
	public function penaltyCents(array $rows, array $filters, array $accruals): int {
		$total = 0;
		foreach ($rows as $row) {
			if (isset($filters['caseType']) === true && (string)($row['caseType'] ?? '') !== $filters['caseType']) {
				continue;
			}

			$total += (int)($accruals[(string)($row['id'] ?? '')]['cents'] ?? 0);
		}

		return $total;
	}//end penaltyCents()

	/**
	 * Tally the dashboard KPI counters over the instance rows.
	 *
	 * @param array<int, array<string, mixed>> $rows    Instance rows.
	 * @param array<string, mixed>             $filters Optional filters (caseType).
	 *
	 * @return array{total:int,within:int,missed:int,overrun:int,durations:array<int,int>} Counters plus the collected durations.
	 *
	 * @spec openspec/specs/termijn-reporting/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function tally(array $rows, array $filters): array {
		$totals = self::EMPTY_TALLY;
		foreach ($rows as $row) {
			if (isset($filters['caseType']) === true && (string)($row['caseType'] ?? '') !== $filters['caseType']) {
				continue;
			}

			$totals = $this->countRow(totals: $totals, row: $row);
		}

		return $totals;
	}//end tally()

	/**
	 * Count one instance row into the KPI counters.
	 *
	 * @param array{total:int,within:int,missed:int,overrun:int,durations:array<int,int>} $totals The counters so far.
	 * @param array<string, mixed>                                                           $row    An instance row.
	 *
	 * @return array{total:int,within:int,missed:int,overrun:int,durations:array<int,int>} The counters.
	 */
	private function countRow(array $totals, array $row): array {
		$totals['total']++;
		$totals = $this->countOutcome(totals: $totals, row: $row);
		if ((string)($row['status'] ?? '') === 'exceeded') {
			$totals['overrun']++;
		}

		$duration = $this->durationOf(row: $row);
		if ($duration !== null) {
			$totals['durations'][] = $duration;
		}

		return $totals;
	}//end countRow()

	/**
	 * Count one instance row's outcome: met into `within`, missed into `missed`.
	 *
	 * @param array{total:int,within:int,missed:int,overrun:int,durations:array<int,int>} $totals The counters so far.
	 * @param array<string, mixed>                                                           $row    An instance row.
	 *
	 * @return array{total:int,within:int,missed:int,overrun:int,durations:array<int,int>} The counters.
	 */
	private function countOutcome(array $totals, array $row): array {
		$outcome = $this->outcomes->classify(row: $row);
		if ($outcome === TermOutcome::MET) {
			$totals['within']++;
		}

		if ($outcome === TermOutcome::MISSED) {
			$totals['missed']++;
		}

		return $totals;
	}//end countOutcome()

	/**
	 * The days from an instance's start to its current end, or null when either is missing.
	 *
	 * @param array<string, mixed> $row An instance row.
	 *
	 * @return int|null
	 */
	private function durationOf(array $row): ?int {
		$start = (string)($row['startDate'] ?? '');
		$end = (string)($row['endDateCurrent'] ?? '');
		if ($start === '' || $end === '') {
			return null;
		}

		return $this->days->between(from: new DateTimeImmutable(substr($start, 0, 10)), to: new DateTimeImmutable($end));
	}//end durationOf()
}//end class
