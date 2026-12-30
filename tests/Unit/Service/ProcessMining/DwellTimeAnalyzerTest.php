<?php

/**
 * DwellTimeAnalyzer Unit Tests
 *
 * Direct tests for dwell-interval extraction, per-status aggregation and
 * bottleneck ranking. These exercise the analyser as the unit under test
 * rather than through ProcessMiningService, so the coverage they produce is
 * attributed to this class instead of being discarded as a `@uses`
 * collaborator.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\ProcessMining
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
 * @spec openspec/changes/archive/2026-07-14-process-mining-bottlenecks/tasks.md#T04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\ProcessMining;

use DateTimeImmutable;
use OCA\Dossiq\Service\ProcessMining\DwellTimeAnalyzer;
use OCA\Dossiq\Service\ProcessMining\StatusVisit;
use OCA\Dossiq\Service\Status\StatusDwellService;
use OCA\Dossiq\Service\WorkingDayCalculator;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\Dossiq\Tests\Support\MatchesGoldenFiles;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\ProcessMining\DwellTimeAnalyzer::class)]
#[CoversClass(\OCA\Dossiq\Service\ProcessMining\DwellWindow::class)]
#[CoversClass(\OCA\Dossiq\Service\ProcessMining\CaseDwell::class)]
#[CoversClass(\OCA\Dossiq\Service\ProcessMining\StatusVisit::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Status\StatusDwellService::class)]
#[UsesClass(\OCA\Dossiq\Service\WorkingDayCalculator::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\TranslatedText::class)]
#[UsesClass(\OCA\Dossiq\Service\ProcessMining\StatusLabels::class)]
class DwellTimeAnalyzerTest extends TestCase {
	use MakesCaseDateNormaliser;
	use MatchesGoldenFiles;


	private DwellTimeAnalyzer $analyzer;

	private DateTimeImmutable $now;

	private DateTimeImmutable $from;

	private DateTimeImmutable $to;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->analyzer = new DwellTimeAnalyzer(dates: $this->caseDates());
		$this->now = new DateTimeImmutable('2026-07-01T00:00:00+00:00');
		$this->from = new DateTimeImmutable('2026-01-01');
		$this->to = new DateTimeImmutable('2026-12-31');

	}//end setUp()

	/**
	 * Helper: run computeDwellIntervals with the shared window.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $records Status records keyed by case id.
	 * @param array<string, array<string, mixed>> $cases Case rows keyed by case id.
	 *
	 * @return array<int, array{caseId: string, statusId: string, hours: float}>
	 */
	private function intervals(array $records, array $cases): array {
		return $this->analyzer->computeDwellIntervals(
			$records,
			$cases,
			$this->now,
			['from' => $this->from, 'to' => $this->to]
		);

	}//end intervals()

	/**
	 * A case with no status records contributes nothing.
	 *
	 * @return void
	 */
	public function testCaseWithNoRecordsIsSkipped(): void {
		self::assertSame([], $this->intervals(['case-1' => []], ['case-1' => []]));

	}//end testCaseWithNoRecordsIsSkipped()

	/**
	 * The exit boundary of a non-final visit is the next record's timestamp.
	 *
	 * @return void
	 */
	public function testIntermediateVisitExitsAtTheNextRecord(): void {
		$intervals = $this->intervals(
			[
				'case-1' => [
					['statusType' => 'intake', 'createdAt' => '2026-06-01T09:00:00+00:00'],
					['statusType' => 'review', 'createdAt' => '2026-06-02T09:00:00+00:00'],
				],
			],
			['case-1' => ['endDate' => '2026-06-05T09:00:00+00:00']]
		);

		self::assertCount(2, $intervals);
		self::assertSame('case-1', $intervals[0]['caseId']);
		self::assertEqualsWithDelta(24.0, $intervals[0]['hours'], 0.01);
		// Final visit of a closed case runs to endDate: 06-02 09:00 -> 06-05 09:00.
		self::assertEqualsWithDelta(72.0, $intervals[1]['hours'], 0.01);

	}//end testIntermediateVisitExitsAtTheNextRecord()

	/**
	 * An open case's final visit runs to "now", not to a close moment.
	 *
	 * @return void
	 */
	public function testOpenCaseFinalVisitRunsToNow(): void {
		$intervals = $this->intervals(
			['case-1' => [['statusType' => 'intake', 'createdAt' => '2026-06-29T00:00:00+00:00']]],
			['case-1' => ['endDate' => null]]
		);

		self::assertCount(1, $intervals);
		self::assertEqualsWithDelta(48.0, $intervals[0]['hours'], 0.01);

	}//end testOpenCaseFinalVisitRunsToNow()

	/**
	 * A record with no usable statusType or no parsable timestamp is skipped.
	 *
	 * @return void
	 */
	public function testUnusableRecordsAreSkipped(): void {
		$intervals = $this->intervals(
			[
				'case-1' => [
					['statusType' => '', 'createdAt' => '2026-06-01T09:00:00+00:00'],
					['statusType' => 'no-timestamp'],
					['statusType' => 'bad-timestamp', 'createdAt' => 'not-a-date'],
					['statusType' => 'empty-timestamp', 'createdAt' => ''],
				],
			],
			['case-1' => []]
		);

		self::assertSame([], $intervals);

	}//end testUnusableRecordsAreSkipped()

	/**
	 * A visit entered outside the reporting window is not counted, even
	 * though the case itself is in scope.
	 *
	 * @return void
	 */
	public function testVisitsEnteredOutsideTheWindowAreExcluded(): void {
		$intervals = $this->analyzer->computeDwellIntervals(
			[
				'case-1' => [
					['statusType' => 'too-early', 'createdAt' => '2026-05-31T23:00:00+00:00'],
					['statusType' => 'in-window', 'createdAt' => '2026-06-15T09:00:00+00:00'],
					['statusType' => 'too-late', 'createdAt' => '2026-07-01T09:00:00+00:00'],
				],
			],
			['case-1' => ['endDate' => null]],
			new DateTimeImmutable('2026-08-01T00:00:00+00:00'),
			['from' => new DateTimeImmutable('2026-06-01'), 'to' => new DateTimeImmutable('2026-06-30')]
		);

		self::assertCount(1, $intervals);
		self::assertSame('in-window', $intervals[0]['statusId']);

	}//end testVisitsEnteredOutsideTheWindowAreExcluded()

	/**
	 * A timestamp also resolves from OpenRegister's `@self` metadata block
	 * when the flattened `createdAt` key is absent.
	 *
	 * @return void
	 */
	public function testTimestampFallsBackToSelfMetadata(): void {
		$viaCreated = $this->intervals(
			['case-1' => [['statusType' => 'intake', '@self' => ['created' => '2026-06-29T00:00:00+00:00']]]],
			['case-1' => []]
		);
		self::assertCount(1, $viaCreated);
		self::assertEqualsWithDelta(48.0, $viaCreated[0]['hours'], 0.01);

		$viaCreatedAt = $this->intervals(
			['case-1' => [['statusType' => 'intake', '@self' => ['createdAt' => '2026-06-29T00:00:00+00:00']]]],
			['case-1' => []]
		);
		self::assertCount(1, $viaCreatedAt);
		self::assertEqualsWithDelta(48.0, $viaCreatedAt[0]['hours'], 0.01);

	}//end testTimestampFallsBackToSelfMetadata()

	/**
	 * An out-of-order history would give a negative duration; it is clamped
	 * to zero rather than reported as negative dwell time.
	 *
	 * @return void
	 */
	public function testNegativeDurationIsClampedToZero(): void {
		$intervals = $this->intervals(
			[
				'case-1' => [
					['statusType' => 'later', 'createdAt' => '2026-06-10T09:00:00+00:00'],
					['statusType' => 'earlier', 'createdAt' => '2026-06-01T09:00:00+00:00'],
				],
			],
			['case-1' => ['endDate' => '2026-06-20T09:00:00+00:00']]
		);

		self::assertCount(2, $intervals);
		self::assertSame(0.0, $intervals[0]['hours']);

	}//end testNegativeDurationIsClampedToZero()

	/**
	 * Two records with the same timestamp: the first visit is a zero-hour
	 * interval, kept rather than omitted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining-bottlenecks/spec.md
	 */
	public function testIdenticalTimestampsYieldAZeroHourInterval(): void {
		$intervals = $this->intervals(
			[
				'case-1' => [
					['statusType' => 'intake', 'createdAt' => '2026-06-01T09:00:00+00:00'],
					['statusType' => 'review', 'createdAt' => '2026-06-01T09:00:00+00:00'],
				],
			],
			['case-1' => ['endDate' => '2026-06-02T09:00:00+00:00']]
		);

		self::assertSame(['intake', 'review'], array_column($intervals, 'statusId'));
		self::assertSame(0.0, $intervals[0]['hours']);
		self::assertEqualsWithDelta(24.0, $intervals[1]['hours'], 0.01);

	}//end testIdenticalTimestampsYieldAZeroHourInterval()

	/**
	 * An unparseable endDate falls back to "now" rather than dropping the
	 * case.
	 *
	 * @return void
	 */
	public function testUnparseableEndDateFallsBackToNow(): void {
		$intervals = $this->intervals(
			['case-1' => [['statusType' => 'intake', 'createdAt' => '2026-06-29T00:00:00+00:00']]],
			['case-1' => ['endDate' => 'not-a-date']]
		);

		self::assertCount(1, $intervals);
		self::assertEqualsWithDelta(48.0, $intervals[0]['hours'], 0.01);

	}//end testUnparseableEndDateFallsBackToNow()

	/**
	 * Intervals group by status into median / p90 / mean, and the status id
	 * resolves to a human label.
	 *
	 * @return void
	 */
	public function testAggregateComputesMedianP90AndMean(): void {
		$stats = $this->analyzer->aggregateDwellStats(
			[
				['caseId' => 'c1', 'statusId' => 'review', 'hours' => 10.0],
				['caseId' => 'c2', 'statusId' => 'review', 'hours' => 20.0],
				['caseId' => 'c3', 'statusId' => 'review', 'hours' => 30.0],
				['caseId' => 'c4', 'statusId' => 'review', 'hours' => 40.0],
			],
			['review' => ['name' => 'Under Review']]
		);

		self::assertCount(1, $stats);
		self::assertSame('Under Review', $stats[0]['statusName']);
		self::assertSame(4, $stats[0]['visitCount']);
		// Nearest-rank: p50 of 4 items is rank 2 (20), p90 is rank 4 (40).
		self::assertSame(20.0, $stats[0]['medianHours']);
		self::assertSame(40.0, $stats[0]['p90Hours']);
		self::assertSame(25.0, $stats[0]['meanHours']);

	}//end testAggregateComputesMedianP90AndMean()

	/**
	 * A single observation is its own median and p90.
	 *
	 * @return void
	 */
	public function testAggregateHandlesASingleObservation(): void {
		$stats = $this->analyzer->aggregateDwellStats(
			[['caseId' => 'c1', 'statusId' => 'intake', 'hours' => 7.0]],
			[]
		);

		self::assertSame(7.0, $stats[0]['medianHours']);
		self::assertSame(7.0, $stats[0]['p90Hours']);
		self::assertSame(7.0, $stats[0]['meanHours']);
		// No index entry, so the label is the raw id.
		self::assertSame('intake', $stats[0]['statusName']);

	}//end testAggregateHandlesASingleObservation()

	/**
	 * Bottleneck score is median dwell x visit volume, ranked highest first.
	 *
	 * @return void
	 */
	public function testBottlenecksAreRankedByMedianTimesVolume(): void {
		$ranked = $this->analyzer->rankBottlenecks(
			[
				[
					'statusId' => 'slow-but-rare',
					'statusName' => 'Slow',
					'visitCount' => 1,
					'medianHours' => 100.0,
					'p90Hours' => 100.0,
					'meanHours' => 100.0,
				],
				[
					'statusId' => 'quick-but-common',
					'statusName' => 'Quick',
					'visitCount' => 50,
					'medianHours' => 10.0,
					'p90Hours' => 12.0,
					'meanHours' => 11.0,
				],
			]
		);

		self::assertCount(2, $ranked);
		self::assertSame('quick-but-common', $ranked[0]['statusId']);
		self::assertSame(500.0, $ranked[0]['score']);
		self::assertSame(100.0, $ranked[1]['score']);

	}//end testBottlenecksAreRankedByMedianTimesVolume()

	/**
	 * Ranking an empty stats list is an empty list, not an error.
	 *
	 * @return void
	 */
	public function testRankingEmptyStatsYieldsEmptyList(): void {
		self::assertSame([], $this->analyzer->rankBottlenecks([]));

	}//end testRankingEmptyStatsYieldsEmptyList()

	/**
	 * The page and the case answer the same question with the same number.
	 *
	 * The reconstruction below counts wall-clock hours off the record chain;
	 * the case holds working days, written as the status changes. Two
	 * measurements of one thing on two clocks is how a dashboard and a work
	 * list start disagreeing about the same case in front of the same person,
	 * so the report publishes what the case holds rather than a second set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function testHeldTotalsAreReadOffTheCasesRatherThanRecomputed(): void {
		$analyzer = new DwellTimeAnalyzer(
			dates: $this->caseDates(),
			held: new StatusDwellService(calendar: new WorkingDayCalculator(), dates: $this->caseDates()),
		);

		$totals = $analyzer->heldTotalsByStatus(
			casesById: [
				'case-1' => [
					'status' => 'review',
					'currentStatusEnteredAt' => '2026-06-01T09:00:00+02:00',
					'statusDwellTotals' => [['statusType' => 'intake', 'workingDays' => 4]],
				],
				'case-2' => [
					'status' => 'intake',
					'currentStatusEnteredAt' => '2026-06-01T09:00:00+02:00',
					'statusDwellTotals' => [],
				],
			],
			now: new DateTimeImmutable('2026-06-08T09:00:00+02:00'),
		);

		// Case-1 banked 4 in intake and has 5 running in review; case-2 has 5
		// in intake.
		self::assertSame(expected: ['intake' => 9, 'review' => 5], actual: $totals);

	}//end testHeldTotalsAreReadOffTheCasesRatherThanRecomputed()

	/**
	 * A case that holds no number contributes none, rather than a guess.
	 *
	 * Every case that predates the change is in this shape. Their history is
	 * still in the record chain and still reaches the aggregates; only the
	 * held total is silent about them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function testACaseHoldingNoDwellContributesNothing(): void {
		$analyzer = new DwellTimeAnalyzer(
			dates: $this->caseDates(),
			held: new StatusDwellService(calendar: new WorkingDayCalculator(), dates: $this->caseDates()),
		);

		self::assertSame(
			expected: [],
			actual: $analyzer->heldTotalsByStatus(
				casesById: ['case-1' => ['status' => 'review', 'startDate' => '2026-01-01']],
				now: $this->now,
			)
		);

	}//end testACaseHoldingNoDwellContributesNothing()

	/**
	 * An entry that is not a case is skipped, not read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function testAnEntryThatIsNoCaseIsSkipped(): void {
		$analyzer = new DwellTimeAnalyzer(
			dates: $this->caseDates(),
			held: new StatusDwellService(calendar: new WorkingDayCalculator(), dates: $this->caseDates()),
		);

		self::assertSame(
			expected: [],
			actual: $analyzer->heldTotalsByStatus(casesById: ['case-1' => 'not a case'], now: $this->now)
		);
	}//end testAnEntryThatIsNoCaseIsSkipped()

	/**
	 * An analyzer built without the held reader answers nothing, not something
	 * wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 */
	public function testWithoutTheHeldReaderTheTotalsAreEmpty(): void {
		self::assertSame(
			expected: [],
			actual: $this->analyzer->heldTotalsByStatus(
				casesById: ['case-1' => ['status' => 'review', 'currentStatusEnteredAt' => '2026-06-01T09:00:00+02:00']],
				now: $this->now
			)
		);

	}//end testWithoutTheHeldReaderTheTotalsAreEmpty()

	/**
	 * A status name is translatable, so a row read through searchObjects()
	 * carries it as a language map. The stats read it as text rather than
	 * falling back to the raw status id (DqProcessAnalysis, "fase 3c0f…b007").
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-14-process-mining-bottlenecks/tasks.md#T01
	 */
	public function testATranslatableStatusNameIsReadAsText(): void {
		$stats = $this->analyzer->aggregateDwellStats(
			[['caseId' => 'c1', 'statusId' => 'st-publish', 'hours' => 8.0]],
			['st-publish' => ['name' => ['nl' => 'Publicatie']]]
		);

		self::assertSame('Publicatie', $stats[0]['statusName']);
	}//end testATranslatableStatusNameIsReadAsText()

	/**
	 * A status carries the phase its type names (translated), or '' without one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/process-mining/spec.md#requirement-days-per-phase-groups-statuses-by-their-phase
	 */
	public function testAStatusCarriesItsPhase(): void {
		$stats = $this->analyzer->aggregateDwellStats(
			intervals: [
				['caseId' => 'c1', 'statusId' => 'st-search', 'hours' => 8.0],
				['caseId' => 'c1', 'statusId' => 'st-done', 'hours' => 1.0],
			],
			statusTypeIndex: [
				'st-search' => ['name' => 'Zoeken documenten', 'phase' => ['nl' => 'Beoordeling']],
				'st-done' => ['name' => 'Afgehandeld', 'isFinal' => true],
			]
		);

		self::assertSame(expected: ['Beoordeling', ''], actual: array_column(array: $stats, column_key: 'statusPhase'));
		self::assertSame(expected: [false, true], actual: array_column(array: $stats, column_key: 'statusFinal'));
	}//end testAStatusCarriesItsPhase()

	/**
	 * One mixed world, pinned whole: open, closed, unparseable-closed and
	 * empty cases; records without a status, without or with an unparseable
	 * timestamp, with the `@self` timestamps, out of order, equal, before and
	 * after the window, and with and without an actor.
	 *
	 * @return void
	 */
	public function testGoldenDwellIntervals(): void {
		$records = [
			'open' => [
				['statusType' => 'intake', 'createdAt' => '2025-12-31T23:00:00+00:00', 'actor' => 'early'],
				['statusType' => 'intake', 'createdAt' => '2026-01-01T00:00:00+00:00', 'actor' => ' ann '],
				['statusType' => '', 'createdAt' => '2026-01-02T00:00:00+00:00'],
				['statusType' => 'review', '@self' => ['created' => '2026-01-03T06:00:00+00:00']],
				['statusType' => 'review', 'createdAt' => 'not a date'],
				['statusType' => 'decide', '@self' => ['createdAt' => '2026-01-05T00:00:00+00:00'], 'actor' => 'bob'],
				['statusType' => 'decide', 'createdAt' => '2026-01-04T00:00:00+00:00'],
				['statusType' => 'wait', 'createdAt' => '2026-01-04T00:00:00+00:00'],
				['statusType' => 'last', 'createdAt' => '2026-06-30T12:00:00+00:00'],
			],
			'closed' => [
				['statusType' => 'intake', 'createdAt' => '2026-03-01T10:00:00+00:00'],
				['statusType' => 'done', 'createdAt' => '2026-03-02T10:00:00+00:00'],
			],
			'closed-garbled' => [
				['statusType' => 'intake', 'createdAt' => '2026-12-31T23:59:59+00:00'],
			],
			'closed-empty-end' => [
				['statusType' => 'intake', 'createdAt' => '2026-05-01T00:00:00+00:00'],
				['statusType' => 'next'],
			],
			'after' => [
				['statusType' => 'intake', 'createdAt' => '2027-01-01T00:00:00+00:00'],
			],
			'blank-end' => [
				['statusType' => 'intake', 'createdAt' => '2026-06-30T00:00:00+00:00'],
			],
			'none' => [],
			'no-row' => [
				['statusType' => 'intake', 'createdAt' => '2026-02-01T00:00:00+00:00'],
			],
		];
		$cases = [
			'open' => ['endDate' => null],
			'closed' => ['endDate' => '2026-03-05T10:00:00+00:00'],
			'closed-garbled' => ['endDate' => 'garbled'],
			'closed-empty-end' => ['endDate' => ''],
			'after' => [],
			'blank-end' => ['endDate' => ''],
			'none' => [],
		];

		$this->assertMatchesGolden('dwell-intervals', $this->intervals($records, $cases));
	}//end testGoldenDwellIntervals()

	/**
	 * A visit pairs its record with the next one and reads both timestamps;
	 * the last visit has no next moment.
	 *
	 * @return void
	 */
	public function testAVisitReadsItsOwnAndTheNextMoment(): void {
		$records = [
			['statusType' => 'intake', '@self' => ['created' => '2026-01-01T00:00:00+00:00']],
			['statusType' => 'review', 'createdAt' => '2026-01-02T00:00:00+00:00'],
		];
		$first = new StatusVisit(records: $records, index: 0);
		$last = new StatusVisit(records: $records, index: 1);

		self::assertSame(['2026-01-01T00:00:00+00:00', '2026-01-02T00:00:00+00:00'], [$first->enteredMoment(), $first->nextMoment()]);
		self::assertSame(['2026-01-02T00:00:00+00:00', null, null], [$last->enteredMoment(), $last->nextMoment(), $last->next]);
	}//end testAVisitReadsItsOwnAndTheNextMoment()

	/**
	 * Rows that are not case arrays are skipped by the held totals.
	 *
	 * @return void
	 */
	public function testHeldTotalsSkipRowsThatAreNotCases(): void {
		$analyzer = new DwellTimeAnalyzer(
			dates: $this->caseDates(),
			held: new StatusDwellService(calendar: new WorkingDayCalculator(), dates: $this->caseDates()),
		);

		self::assertSame(
			expected: ['intake' => 4, 'review' => 5],
			actual: $analyzer->heldTotalsByStatus(
				casesById: [
					'broken' => 'not-a-case',
					'case-1' => [
						'status' => 'review',
						'currentStatusEnteredAt' => '2026-06-01T09:00:00+02:00',
						'statusDwellTotals' => [['statusType' => 'intake', 'workingDays' => 4]],
					],
				],
				now: new DateTimeImmutable('2026-06-08T09:00:00+02:00'),
			)
		);
	}//end testHeldTotalsSkipRowsThatAreNotCases()
}//end class
