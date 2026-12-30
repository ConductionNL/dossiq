<?php

/**
 * Throughput summary unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Doorlooptijd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Doorlooptijd;

use DateTimeImmutable;
use OCA\Dossiq\Service\Doorlooptijd\CaseTypeThroughputCalculator;
use OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The summary figures the processing-time page shows above its charts.
 *
 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
 */
#[CoversClass(\OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator::class)]
#[CoversClass(\OCA\Dossiq\Service\Doorlooptijd\CaseTypeThroughputCalculator::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Doorlooptijd\ThroughputBuckets::class)]
#[UsesClass(\OCA\Dossiq\Service\Doorlooptijd\ClosedCaseTally::class)]
class ThroughputSummaryTest extends TestCase {

	/**
	 * One enriched case as the enricher leaves it.
	 *
	 * @param string      $caseType The case type id.
	 * @param string|null $end      The end date, null while open.
	 * @param int|null    $days     The throughput days.
	 * @param string|null $deadline The deadline.
	 *
	 * @return array<string, mixed>
	 */
	private function closed(string $caseType, ?string $end, ?int $days, ?string $deadline): array {
		return [
			'caseType' => $caseType,
			'_isOpen' => $end === null,
			'_endDate' => $end,
			'_throughputDays' => $days,
			'_deadline' => $deadline,
		];
	}//end closed()

	/**
	 * The average, the year count and the months come from closed cases only.
	 *
	 * @return void
	 */
	public function testSummaryAveragesClosedCasesPerMonth(): void {
		$cases = [
			$this->closed('woo', '2026-09-10', 20, '2026-09-30'),
			$this->closed('woo', '2026-09-20', 30, '2026-09-15'),
			$this->closed('bezwaar', '2026-08-05', 10, '2026-09-01'),
			$this->closed('bezwaar', '2025-06-01', 99, '2025-07-01'),
			$this->closed('woo', null, null, '2026-11-01'),
		];

		$summary = (new DeadlineComplianceCalculator())->computeSummary($cases, '3m', new DateTimeImmutable('2026-10-16'));

		self::assertSame(20, $summary['avgDays']);
		self::assertSame(20.0, $summary['avgDaysDecimal']);
		self::assertSame(3, $summary['closedThisYear']);
		self::assertSame(['2026-08', '2026-09', '2026-10'], $summary['monthlyAvgDays']['labels']);
		self::assertSame([10, 25, null], $summary['monthlyAvgDays']['values']);
	}//end testSummaryAveragesClosedCasesPerMonth()

	/**
	 * A year grouped per quarter: the window stays twelve months, the
	 * averages are per quarter (board DqLeadTime "Kwartaal").
	 *
	 * @return void
	 */
	public function testSummaryGroupsTheWindowPerQuarter(): void {
		$cases = [
			$this->closed('woo', '2026-09-10', 20, null),
			$this->closed('woo', '2026-07-20', 30, null),
			$this->closed('bezwaar', '2026-02-05', 10, null),
			$this->closed('bezwaar', '2025-06-01', 99, null),
		];

		$summary = (new DeadlineComplianceCalculator())->computeSummary($cases, '12m', new DateTimeImmutable('2026-10-16'), 'quarter');

		self::assertSame('quarter', $summary['granularity']);
		self::assertSame(['2025-Q4', '2026-Q1', '2026-Q2', '2026-Q3', '2026-Q4'], $summary['monthlyAvgDays']['labels']);
		self::assertSame([null, 10, null, 25, null], $summary['monthlyAvgDays']['values']);
	}//end testSummaryGroupsTheWindowPerQuarter()

	/**
	 * A quarter grouped per ISO week, each week once, today's week last.
	 *
	 * @return void
	 */
	public function testSummaryGroupsTheWindowPerWeek(): void {
		$cases = [
			$this->closed('woo', '2026-10-13', 4, null),
			$this->closed('woo', '2026-10-15', 6, null),
			$this->closed('woo', '2026-08-03', 8, null),
		];

		$summary = (new DeadlineComplianceCalculator())->computeSummary($cases, '3m', new DateTimeImmutable('2026-10-16'), 'week');

		$labels = $summary['monthlyAvgDays']['labels'];
		self::assertSame('week', $summary['granularity']);
		self::assertSame('2026-W31', $labels[0]);
		self::assertSame('2026-W42', end($labels));
		self::assertSame(count($labels), count(array_unique($labels)));
		$values = array_combine($labels, $summary['monthlyAvgDays']['values']);
		self::assertSame(5, $values['2026-W42']);
		self::assertSame(8, $values['2026-W32']);
	}//end testSummaryGroupsTheWindowPerWeek()

	/**
	 * Per month is the default and says so.
	 *
	 * @return void
	 */
	public function testSummaryGroupsPerMonthByDefault(): void {
		$summary = (new DeadlineComplianceCalculator())->computeSummary([], '12m', new DateTimeImmutable('2026-10-16'));

		self::assertSame('month', $summary['granularity']);
		self::assertCount(12, $summary['monthlyAvgDays']['labels']);
		self::assertSame('2025-11', $summary['monthlyAvgDays']['labels'][0]);
	}//end testSummaryGroupsPerMonthByDefault()

	/**
	 * Per year: the twelve-month window spans two calendar years.
	 *
	 * @return void
	 */
	public function testSummaryGroupsTheWindowPerYear(): void {
		$cases = [$this->closed('woo', '2026-03-10', 12, null), $this->closed('woo', '2025-12-01', 6, null)];

		$summary = (new DeadlineComplianceCalculator())->computeSummary($cases, '12m', new DateTimeImmutable('2026-10-16'), 'year');

		self::assertSame(['2025', '2026'], $summary['monthlyAvgDays']['labels']);
		self::assertSame([6, 12], $summary['monthlyAvgDays']['values']);
	}//end testSummaryGroupsTheWindowPerYear()

	/**
	 * An unknown grouping falls back to per month, and a closed case without
	 * a day count or without an end date is left out of every figure.
	 *
	 * @return void
	 */
	public function testSummaryFallsBackToMonthAndSkipsIncompleteCases(): void {
		$incomplete = $this->closed('woo', '2026-09-10', null, null);
		$noEnd = ['caseType' => 'woo', '_isOpen' => false, '_endDate' => null, '_throughputDays' => 7, '_deadline' => null];
		$cases = [$this->closed('woo', '2026-10-01', 4, null), $incomplete, $noEnd];

		$summary = (new DeadlineComplianceCalculator())->computeSummary($cases, 'bogus', new DateTimeImmutable('2026-10-16'), 'decade');

		self::assertSame('month', $summary['granularity']);
		self::assertSame(4, $summary['avgDays']);
		self::assertSame(1, $summary['closedThisYear']);
		self::assertSame([null, 4], array_slice($summary['monthlyAvgDays']['values'], -2));
	}//end testSummaryFallsBackToMonthAndSkipsIncompleteCases()

	/**
	 * The share within the norm is counted per case type, by its title.
	 *
	 * @return void
	 */
	public function testWithinNormIsSharedPerCaseType(): void {
		$cases = [
			$this->closed('woo', '2026-09-10', 20, '2026-09-30'),
			$this->closed('woo', '2026-09-20', 30, '2026-09-15'),
			$this->closed('bezwaar', '2026-08-05', 10, '2026-09-01'),
			$this->closed('bezwaar', '2026-08-06', 11, null),
		];
		$caseTypes = [
			['id' => 'woo', 'title' => 'Woo-verzoek'],
			['id' => 'bezwaar', 'title' => 'Bezwaar'],
		];

		$shares = (new CaseTypeThroughputCalculator())->computeWithinNormByCaseType($cases, $caseTypes);

		self::assertSame(['Woo-verzoek', 'Bezwaar'], $shares['labels']);
		self::assertSame([50, 100], $shares['shares']);

		$busiest = (new CaseTypeThroughputCalculator())->computeWithinNormByCaseType($cases, $caseTypes, 1);
		self::assertSame(['Woo-verzoek'], $busiest['labels']);
	}//end testWithinNormIsSharedPerCaseType()
	/**
	 * The decimal average keeps the fraction the whole-number average rounds away.
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 *
	 * @return void
	 */
	public function testSummaryGivesTheAverageToOneDecimal(): void {
		$cases = [
			$this->closed('a', '2026-11-20', 3, '2026-11-30'),
			$this->closed('a', '2026-11-21', 4, '2026-11-30'),
			$this->closed('b', '2026-11-22', 3, '2026-11-30'),
			$this->closed('b', '2026-11-23', 3, '2026-11-30'),
			$this->closed('b', '2026-11-24', 4, '2026-11-30'),
		];

		$summary = (new DeadlineComplianceCalculator())->computeSummary($cases, '1m', new DateTimeImmutable('2026-12-03'));

		self::assertSame(3, $summary['avgDays']);
		self::assertSame(3.4, $summary['avgDaysDecimal']);
	}//end testSummaryGivesTheAverageToOneDecimal()

	/**
	 * Without closed cases both averages are null.
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 *
	 * @return void
	 */
	public function testSummaryDecimalAverageIsNullWithoutClosedCases(): void {
		$summary = (new DeadlineComplianceCalculator())->computeSummary([], '1m', new DateTimeImmutable('2026-12-03'));

		self::assertNull($summary['avgDays']);
		self::assertNull($summary['avgDaysDecimal']);
	}//end testSummaryDecimalAverageIsNullWithoutClosedCases()

}//end class
