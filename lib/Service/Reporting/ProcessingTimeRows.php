<?php

/**
 * Processing-time table rows: open records at risk and the per-type breakdown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Reporting;

use DateTimeImmutable;
use OCA\Dossiq\Service\Term\DayCount;

/**
 * Pure arithmetic over the prepared records and types described on
 * {@see ProcessingTimeCalculator}, for the two tables of the dashboard.
 *
 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
 */
class ProcessingTimeRows {

	/**
	 * Days left at or below which an open record reads as critical.
	 *
	 * @var int
	 */
	public const CRITICAL_DAYS = 7;

	/**
	 * Days left at or below which an open record reads as at risk, whatever
	 * share of its target that is.
	 *
	 * @var int
	 */
	public const WARNING_DAYS = 14;

	/**
	 * The share of the target used beyond which a record counts as displayed
	 * at its cap, so one far-overdue record does not stretch a progress bar.
	 *
	 * @var float
	 */
	public const PERCENT_USED_CAP = 1.5;


	/**
	 * Constructor.
	 *
	 * @param ProcessingTimeCalculator $calculator Processing days and percentages.
	 * @param DayCount                 $days       Whole-day arithmetic.
	 */
	public function __construct(
		private readonly ProcessingTimeCalculator $calculator = new ProcessingTimeCalculator(),
		private readonly DayCount $days = new DayCount(),
	) {
	}//end __construct()

	/**
	 * Open records that used at least `1 - $threshold` of their target, or ran
	 * past it, most urgent first.
	 *
	 * `severity` is `overdue` past the target, `critical` within
	 * {@see self::CRITICAL_DAYS} of it, `warning` within
	 * {@see self::WARNING_DAYS} or inside the threshold, and `ok` otherwise
	 * (only reachable with a threshold of 1).
	 *
	 * @param array<int, array<string, mixed>>    $open      Open records.
	 * @param array<string, array<string, mixed>> $types     Prepared types keyed by id.
	 * @param float                               $threshold Remaining share at or below which a record is listed.
	 * @param DateTimeImmutable                   $today     The reference day.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function atRisk(array $open, array $types, float $threshold, DateTimeImmutable $today): array {
		$scan = new AtRiskScan(types: $types, threshold: $threshold);
		// Counted between calendar dates in one zone, so a reference day at
		// the tenant's midnight does not lose a day against a UTC start date.
		$scan->today = new DateTimeImmutable($today->format('Y-m-d'));

		return $this->rowsAtRisk(scan: $scan, open: $open);
	}//end atRisk()

	/**
	 * The at-risk row of every open record the scan lists, least time left first.
	 *
	 * @param AtRiskScan                       $scan The scan.
	 * @param array<int, array<string, mixed>> $open The open records.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsAtRisk(AtRiskScan $scan, array $open): array {
		$rows = [];
		foreach ($open as $record) {
			$measure = $this->measure(scan: $scan, record: $record);
			if ($measure !== null && self::isAtRisk(scan: $scan, measure: $measure) === true) {
				$rows[] = $this->riskRow(scan: $scan, measure: $measure);
			}
		}

		usort(
			$rows,
			static fn (array $left, array $right): int => ($left['remainingDays'] <=> $right['remainingDays'])
		);

		return $rows;
	}//end rowsAtRisk()

	/**
	 * Measure an open record against its type's target, or null when it has no target or start.
	 *
	 * @param AtRiskScan           $scan   The scan.
	 * @param array<string, mixed> $record The open record.
	 *
	 * @return RiskMeasure|null The measure.
	 */
	private function measure(AtRiskScan $scan, array $record): ?RiskMeasure {
		$typeId = (string)($record['caseType'] ?? '');
		$target = ($scan->types[$typeId]['targetDays'] ?? null);
		$start  = ($record['startDate'] ?? null);
		if ($target === null || is_string($start) === false) {
			return null;
		}

		$measure          = new RiskMeasure();
		$measure->record  = $record;
		$measure->typeId  = $typeId;
		$measure->target  = $target;
		$measure->elapsed = $this->days->signed(from: new DateTimeImmutable($start), to: $scan->today);
		$term = $this->runningTerm(measure: $measure);
		$measure->remaining   = ($term - $measure->elapsed);
		$measure->percentUsed = ($measure->elapsed / max(1, $term));

		return $measure;
	}//end measure()

	/**
	 * Whether a measured record ran past its term or has no more than the threshold left.
	 *
	 * @param AtRiskScan  $scan    The scan.
	 * @param RiskMeasure $measure The measure.
	 *
	 * @return bool True when the record is listed.
	 */
	private static function isAtRisk(AtRiskScan $scan, RiskMeasure $measure): bool {
		return ($measure->remaining < 0 || (1.0 - (float)$measure->percentUsed) <= $scan->threshold);
	}//end isAtRisk()

	/**
	 * The at-risk row of a measured record.
	 *
	 * @param AtRiskScan  $scan    The scan.
	 * @param RiskMeasure $measure The measure.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function riskRow(AtRiskScan $scan, RiskMeasure $measure): array {
		$record    = $measure->record;
		$shownUsed = min($measure->percentUsed, self::PERCENT_USED_CAP);

		return [
			'id'                 => (string)($record['id'] ?? ''),
			'title'              => (string)($record['title'] ?? ''),
			'identifier'         => (string)($record['identifier'] ?? ''),
			'caseType'           => $measure->typeId,
			'caseTypeName'       => (string)($scan->types[$measure->typeId]['name'] ?? ''),
			'deadline'           => ($record['deadline'] ?? null),
			'targetDays'         => $measure->target,
			'elapsedDays'        => $measure->elapsed,
			'remainingDays'      => $measure->remaining,
			'percentUsed'        => $shownUsed,
			'percentUsedDisplay' => (int)round((float)$shownUsed * 100.0),
			'isOverdue'          => ($measure->remaining < 0),
			'severity'           => $this->severity(scan: $scan, measure: $measure),
		];
	}//end riskRow()

	/**
	 * Per-type performance rows, including types without completed records.
	 *
	 * `status` is `good` at 90% or more within target, `warning` at 70% or
	 * more, `critical` below, and `no-target` without a target or records.
	 *
	 * @param array<int, array<string, mixed>>    $completed Completed records.
	 * @param array<string, array<string, mixed>> $types     Prepared types keyed by id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function performance(array $completed, array $types): array {
		$tallies = $this->familyTallies(tallies: $this->tally(completed: $completed, types: $types), types: $types);

		$rows = [];
		foreach ($tallies as $typeId => $tally) {
			$rows[] = $this->performanceRow(typed: ['id' => $typeId, 'type' => $types[$typeId]], tally: $tally);
		}

		return $rows;
	}//end performance()

	/**
	 * The performance row of one case type.
	 *
	 * @param array{id: int|string, type: array<string, mixed>} $typed The type id, and the prepared type.
	 * @param array<string, mixed>                              $tally Its tally.
	 *
	 * @return array<string, mixed>
	 */
	private function performanceRow(array $typed, array $tally): array {
		$typeId = $typed['id'];
		$type = $typed['type'];
		$target = $type['targetDays'];
		$avg    = $this->averageDays(tally: $tally);
		$rate   = $this->complianceRate(target: $target, tally: $tally);

		return [
			'id'             => (string)$typeId,
			'name'           => (string)$type['name'],
			'targetDays'     => $target,
			'avgActualDays'  => $avg,
			'complianceRate' => $rate,
			'total'          => $tally['total'],
			'withinSla'      => $tally['withinSla'],
			'status'         => $this->performanceStatus(rate: $rate),
		];
	}//end performanceRow()

	/**
	 * The average processing time in days, or null when nothing completed.
	 *
	 * @param array<string, mixed> $tally The tally.
	 *
	 * @return int|null
	 */
	private function averageDays(array $tally): ?int {
		$avg = null;
		if ($tally['total'] > 0) {
			$avg = (int)round($tally['totalDays'] / $tally['total']);
		}

		return $avg;
	}//end averageDays()

	/**
	 * The share completed within the target, or null when the type has no target.
	 *
	 * @param mixed                $target The target in days, or null.
	 * @param array<string, mixed> $tally  The tally.
	 *
	 * @return int|null
	 */
	private function complianceRate(mixed $target, array $tally): ?int {
		$rate = null;
		if ($target !== null) {
			$rate = $this->calculator->percent(part: $tally['withinSla'], whole: $tally['total']);
		}

		return $rate;
	}//end complianceRate()

	/**
	 * The tallies of every version of one case type added together, under the
	 * version that holds the most completed records (its name and target are
	 * the row's). A type without a family is its own.
	 *
	 * @param array<string, array{total: int, totalDays: int, withinSla: int}> $tallies One tally per type id.
	 * @param array<string, array<string, mixed>>                              $types   Prepared types keyed by id.
	 *
	 * @return array<string, array{total: int, totalDays: int, withinSla: int}> One tally per family, keyed by its leading type id.
	 */
	private function familyTallies(array $tallies, array $types): array {
		$lead = [];
		foreach ($tallies as $typeId => $tally) {
			$family = (string)($types[$typeId]['family'] ?? $typeId);
			$current = ($lead[$family] ?? null);
			if ($current === null || $tally['total'] > $tallies[$current]['total']) {
				$lead[$family] = (string)$typeId;
			}
		}

		$out = [];
		foreach ($tallies as $typeId => $tally) {
			$key = $lead[(string)($types[$typeId]['family'] ?? $typeId)];
			$out[$key] ??= ['total' => 0, 'totalDays' => 0, 'withinSla' => 0];
			$out[$key]['total']     += $tally['total'];
			$out[$key]['totalDays'] += $tally['totalDays'];
			$out[$key]['withinSla'] += $tally['withinSla'];
		}

		return $out;
	}//end familyTallies()

	/**
	 * Completed-record counts, day totals and within-target counts per type.
	 *
	 * @param array<int, array<string, mixed>>    $completed Completed records.
	 * @param array<string, array<string, mixed>> $types     Prepared types keyed by id.
	 *
	 * @return array<string, array{total: int, totalDays: int, withinSla: int}> One tally per type.
	 */
	private function tally(array $completed, array $types): array {
		$tallies = array_fill_keys(array_keys($types), ['total' => 0, 'totalDays' => 0, 'withinSla' => 0]);

		foreach ($completed as $record) {
			$typeId = (string)($record['caseType'] ?? '');
			$actual = $this->calculator->processingDays(record: $record);
			if (isset($tallies[$typeId]) === false || $actual === null) {
				continue;
			}

			$target = $types[$typeId]['targetDays'];
			$tallies[$typeId]['total']++;
			$tallies[$typeId]['totalDays'] += $actual;
			$tallies[$typeId]['withinSla']  += (int)($target !== null && $actual <= $target);
		}

		return $tallies;
	}//end tally()

	/**
	 * The days of the term the record runs on: from its start to its own
	 * deadline when it has one, else its type's target.
	 *
	 * A case's deadline follows its running statutory term (an extension, a
	 * suspension, a Woo request's own four weeks); the type's target is the
	 * norm the type was given. Measuring a case against the target alone put a
	 * Woo request four days from its deadline in the "on track" half (r33).
	 *
	 * @param RiskMeasure $measure The open record, with a start date, and its type's target days.
	 *
	 * @return int The term in days.
	 *
	 * @spec openspec/specs/at-risk-reads-the-running-term/spec.md#requirement-at-risk-reads-the-cases-running-term
	 */
	private function runningTerm(RiskMeasure $measure): int {
		$start    = (string)$measure->record['startDate'];
		$target   = (int)$measure->target;
		$deadline = ($measure->record['deadline'] ?? null);
		if (is_string($deadline) === false || $deadline === '') {
			return $target;
		}

		$term = $this->days->signed(from: new DateTimeImmutable($start), to: new DateTimeImmutable($deadline));
		if ($term <= 0) {
			return $target;
		}

		return $term;
	}//end runningTerm()

	/**
	 * The severity band of one open record.
	 *
	 * @param AtRiskScan  $scan    The scan, with the remaining share at or below which a record is at risk.
	 * @param RiskMeasure $measure The days left until the target and the share of the target used.
	 *
	 * @return string One of overdue, critical, warning, ok.
	 */
	private function severity(AtRiskScan $scan, RiskMeasure $measure): string {
		$remaining = $measure->remaining;
		if ($remaining < 0) {
			return 'overdue';
		}

		if ($remaining <= self::CRITICAL_DAYS) {
			return 'critical';
		}

		if ($remaining <= self::WARNING_DAYS || (1.0 - (float)$measure->percentUsed) <= min($scan->threshold, 0.25)) {
			return 'warning';
		}

		return 'ok';
	}//end severity()

	/**
	 * The performance band of a compliance rate.
	 *
	 * @param int|null $rate The rate in percent, or null.
	 *
	 * @return string One of good, warning, critical, no-target.
	 */
	private function performanceStatus(?int $rate): string {
		if ($rate === null) {
			return 'no-target';
		}

		if ($rate >= 90) {
			return 'good';
		}

		if ($rate >= 70) {
			return 'warning';
		}

		return 'critical';
	}//end performanceStatus()
}//end class
