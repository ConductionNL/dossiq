<?php

/**
 * Locks what the processing-time report reads and how it answers each block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Reporting;

use OCA\Dossiq\Service\Reporting\ProcessingTimeSteps;
use OCA\Dossiq\Service\ProcessMining\ProcessMiningDataLoader;
use OCA\Dossiq\Service\Reporting\ProcessingTimeCalculator;
use OCA\Dossiq\Service\Reporting\ProcessingTimeReportService;
use OCA\Dossiq\Service\Reporting\ProcessingTimeRows;
use OCA\Dossiq\Service\Reporting\ProcessingTimeSeriesPublisher;
use OCA\Dossiq\Service\Reporting\ReportPeriod;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The report is shaped on the server from one load of records, types and
 * statuses.
 *
 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
 */
class ProcessingTimeReportServiceTest extends TestCase {
	use MakesCaseDateNormaliser;

	/**
	 * The loader double.
	 *
	 * @var ProcessMiningDataLoader&MockObject
	 */
	private ProcessMiningDataLoader $loader;

	/**
	 * The publisher double.
	 *
	 * @var ProcessingTimeSeriesPublisher&MockObject
	 */
	private ProcessingTimeSeriesPublisher $publisher;

	/**
	 * Doubles for the loader and the publisher; a translator that echoes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->loader    = $this->createMock(ProcessMiningDataLoader::class);
		$this->publisher = $this->createMock(ProcessingTimeSeriesPublisher::class);

		$this->loader->method('loadCaseTypes')->willReturn(
			[
				['id' => 'type-permit', 'slug' => 'permit', 'title' => ['en' => 'Permit'], 'processingDeadline' => 'P10D'],
				['id' => 'type-other', 'slug' => 'other', 'title' => 'Other', 'processingDeadline' => 'P30D'],
			]
		);
		$this->loader->method('loadStatusTypes')->willReturn(
			[
				['id' => 'st-open', 'isFinal' => false],
				['id' => 'st-done', 'isFinal' => true],
			]
		);
	}//end setUp()

	/**
	 * The service on a clock frozen at 15 June 2026, 10:00 UTC.
	 *
	 * @param array<int, array<string, mixed>> $records The records the loader answers.
	 *
	 * @return ProcessingTimeReportService
	 */
	private function service(array $records): ProcessingTimeReportService {
		$this->loader->method('loadCases')->willReturn($records);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return str_replace(search: '%n', replace: (string)$count, subject: $text);
			}
		);

		return new ProcessingTimeReportService(
			loader: $this->loader,
			steps: new ProcessingTimeSteps(
				calculator: new ProcessingTimeCalculator(),
				rows: new ProcessingTimeRows(),
				publisher: $this->publisher,
			),
			dates: $this->caseDatesFrozenAt(instant: '2026-06-15T10:00:00+00:00'),
			periods: new ReportPeriod(),
			l10n: $l10n,
		);
	}//end service()

	/**
	 * Records across both types, statuses and periods.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function records(): array {
		return [
			['id' => 'done-in', 'caseType' => 'type-permit', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-05T16:00:00+02:00'],
			['id' => 'done-slug', 'caseType' => 'permit', 'status' => 'st-done', 'startDate' => '2026-05-01', 'endDate' => '2026-05-25'],
			['id' => 'done-old', 'caseType' => 'type-permit', 'status' => 'st-done', 'startDate' => '2024-01-01', 'endDate' => '2024-01-05'],
			['id' => 'done-no-end', 'caseType' => 'type-permit', 'status' => 'st-done', 'startDate' => '2026-06-01'],
			['id' => 'ended-not-final', 'caseType' => 'type-other', 'status' => 'st-open', 'startDate' => '2026-01-01', 'endDate' => '2026-02-01', 'title' => 'Still open'],
			['id' => 'late', 'caseType' => 'type-permit', 'status' => 'st-open', 'startDate' => '2026-06-01', 'identifier' => 'P-1', 'title' => 'Late'],
		];
	}//end records()

	/**
	 * Completion needs a final status AND an end date; the period bounds the
	 * compliance figures; a type named by slug counts under its id.
	 *
	 * @return void
	 */
	public function testComplianceReadsFinalRecordsInsideThePeriod(): void {
		$report = $this->service(records: $this->records())->getReport(period: '12m', caseType: null, view: null, threshold: 0.25);

		self::assertSame(['overallRate' => 50, 'withinSla' => 1, 'total' => 2, 'excluded' => 0], $report['slaSummary']);
		self::assertSame('Permit', $report['sla'][0]['name']);
		self::assertSame(['preset' => '12m', 'from' => '2025-06-01', 'to' => '2026-06-15'], $report['period']);
		self::assertFalse($report['truncated']);
	}//end testComplianceReadsFinalRecordsInsideThePeriod()

	/**
	 * Every block is present without a view, labelled for text beside colour.
	 *
	 * @return void
	 */
	public function testEveryBlockIsAnswered(): void {
		$report = $this->service(records: $this->records())->getReport(period: '12m', caseType: null, view: null, threshold: 0.25);

		foreach (ProcessingTimeReportService::VIEWS as $block) {
			self::assertArrayHasKey($block, $report);
		}

		self::assertSame(['ended-not-final', 'late'], array_column($report['atRisk'], 'id'));
		self::assertSame('Overdue', $report['atRisk'][1]['severityLabel']);
		self::assertSame(expected: '4 days late', actual: $report['atRisk'][1]['remainingLabel']);
		self::assertSame('P-1', $report['atRisk'][1]['identifier']);
		self::assertSame(['Permit', 'Other'], array_column($report['breakdown'], 'name'));
		self::assertSame('critical', $report['breakdown'][0]['status']);
		self::assertSame('Critical', $report['breakdown'][0]['statusLabel']);
		self::assertSame('No target', $report['breakdown'][1]['statusLabel']);
	}//end testEveryBlockIsAnswered()

	/**
	 * Days are counted in the tenant's calendar: a start on 1 June is 14 days
	 * before 15 June even though the reference day began at 22:00 UTC.
	 *
	 * @return void
	 */
	public function testElapsedDaysAreCalendarDays(): void {
		$report = $this->service(records: $this->records())->getReport(period: '12m', caseType: null, view: 'atRisk', threshold: 0.25);

		$late = array_column($report['atRisk'], null, 'id')['late'];

		self::assertSame(14, $late['elapsedDays']);
		self::assertSame(-4, $late['remainingDays']);
	}//end testElapsedDaysAreCalendarDays()

	/**
	 * A view answers only its block, plus the period and truncation notice.
	 *
	 * @return void
	 */
	public function testViewNarrowsTheAnswer(): void {
		$report = $this->service(records: $this->records())->getReport(period: '12m', caseType: null, view: 'distribution', threshold: 0.25);

		self::assertSame(['period', 'caseType', 'truncated', 'distribution', 'distributionTarget'], array_keys($report));
		self::assertSame(2, array_sum(array_column($report['distribution'], 'count')));
		self::assertSame(['days' => 10, 'bin' => '8-14', 'label' => 'SLA Target: 10d'], $report['distributionTarget']);
	}//end testViewNarrowsTheAnswer()

	/**
	 * An empty histogram is an empty list, so the chart shows its empty state.
	 *
	 * @return void
	 */
	public function testEmptyHistogramIsEmpty(): void {
		$report = $this->service(records: [])->getReport(period: '12m', caseType: null, view: 'distribution', threshold: 0.25);

		self::assertSame([], $report['distribution']);
		self::assertNull($report['distributionTarget']);
	}//end testEmptyHistogramIsEmpty()

	/**
	 * A type filter given as a slug narrows to that type's records, and the
	 * narrowed figures are not published as the organisation's series.
	 *
	 * @return void
	 */
	public function testCaseTypeFilterBySlug(): void {
		$this->publisher->expects(self::never())->method('publish');

		$report = $this->service(records: $this->records())->getReport(period: 'all', caseType: 'other', view: null, threshold: 1.0);

		self::assertSame('type-other', $report['caseType']);
		self::assertSame(['ended-not-final'], array_column($report['atRisk'], 'id'));
		self::assertSame([], $report['sla']);
	}//end testCaseTypeFilterBySlug()

	/**
	 * A case whose type declares no processing deadline, and which carries no deadline of its own,
	 * is left out of the at-risk panel, while the same case on a type with a deadline is on it.
	 *
	 * @return void
	 */
	public function testACaseWithoutAnyDeadlineIsNotAtRisk(): void {
		$this->loader = $this->createMock(originalClassName: ProcessMiningDataLoader::class);
		$this->loader->method('loadCaseTypes')->willReturn(
			[
				['id' => 'type-permit', 'slug' => 'permit', 'title' => 'Permit', 'processingDeadline' => 'P10D'],
				['id' => 'type-free', 'slug' => 'free', 'title' => 'Free'],
			]
		);
		$this->loader->method('loadStatusTypes')->willReturn([['id' => 'st-open', 'isFinal' => false]]);

		$report = $this->service(
			records: [
				['id' => 'with-deadline', 'caseType' => 'type-permit', 'status' => 'st-open', 'startDate' => '2026-06-01', 'title' => 'Late'],
				['id' => 'no-deadline', 'caseType' => 'type-free', 'status' => 'st-open', 'startDate' => '2026-06-01', 'title' => 'Free'],
			]
		)->getReport(period: 'all', caseType: null, view: null, threshold: 1.0);

		self::assertSame(['with-deadline'], array_column($report['atRisk'], 'id'));
	}//end testACaseWithoutAnyDeadlineIsNotAtRisk()

	/**
	 * An open case that has used five sixths of its type's 30 days is at risk, with what the panel shows
	 * for it; a case that has used a sixth is not.
	 *
	 * @return void
	 */
	public function testAnOpenCaseNearItsDeadlineIsAtRiskWithItsFacts(): void {
		$this->loader = $this->createMock(originalClassName: ProcessMiningDataLoader::class);
		$this->loader->method('loadCaseTypes')->willReturn([['id' => 'type-p', 'slug' => 'p', 'title' => 'Permit', 'processingDeadline' => 'P30D']]);
		$this->loader->method('loadStatusTypes')->willReturn([['id' => 'st-open', 'isFinal' => false], ['id' => 'st-done', 'isFinal' => true]]);

		$report = $this->service(
			records: [
				['id' => 'c1', 'caseType' => 'type-p', 'status' => 'st-open', 'startDate' => '2026-05-21', 'identifier' => 'P-7', 'title' => 'Dakkapel'],
				['id' => 'c2', 'caseType' => 'type-p', 'status' => 'st-open', 'startDate' => '2026-06-10', 'identifier' => 'P-8', 'title' => 'Schuur'],
				['id' => 'c3', 'caseType' => 'type-p', 'status' => 'st-done', 'startDate' => '2026-05-21', 'endDate' => '2026-06-01', 'identifier' => 'P-9'],
			]
		)->getReport(period: 'all', caseType: null, view: null, threshold: 0.25);

		self::assertSame(['c1'], array_column($report['atRisk'], 'id'));
		$row = $report['atRisk'][0];
		self::assertSame(['Dakkapel', 'P-7', 'Permit'], [$row['title'], $row['identifier'], $row['caseTypeName']]);
		self::assertSame([5, '5 days remaining', 83], [$row['remainingDays'], $row['remainingLabel'], $row['percentUsedDisplay']]);
	}//end testAnOpenCaseNearItsDeadlineIsAtRiskWithItsFacts()

	/**
	 * Choosing a case type narrows the trend and the compliance rows to that type, and the row carries
	 * the type's own target in days (the SLA line).
	 *
	 * @return void
	 */
	public function testACaseTypeFilterNarrowsTheTrendAndCarriesItsTargetLine(): void {
		$this->loader = $this->createMock(originalClassName: ProcessMiningDataLoader::class);
		$this->loader->method('loadCaseTypes')->willReturn(
			[
				['id' => 'type-p', 'slug' => 'p', 'title' => 'Permit', 'processingDeadline' => 'P30D'],
				['id' => 'type-q', 'slug' => 'q', 'title' => 'Other', 'processingDeadline' => 'P10D'],
			]
		);
		$this->loader->method('loadStatusTypes')->willReturn([['id' => 'st-done', 'isFinal' => true]]);

		$service = $this->service(
			records: [
				['id' => 'p1', 'caseType' => 'type-p', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-05'],
				['id' => 'q1', 'caseType' => 'type-q', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-08'],
			]
		);
		$june = static fn (array $report): array => array_values(array_filter($report['trend'], static fn (array $m): bool => $m['month'] === '2026-06'))[0];

		$all = $service->getReport(period: '12m', caseType: null, view: null, threshold: 0.25);
		$only = $service->getReport(period: '12m', caseType: 'type-p', view: null, threshold: 0.25);

		self::assertSame(2, $june($all)['total']);
		self::assertSame(1, $june($only)['total'], 'the trend counts only the chosen type');
		self::assertSame(['type-p'], array_column($only['sla'], 'id'));
		self::assertSame(30, $only['sla'][0]['targetDays'], 'the SLA line sits at the type\'s processing deadline in days');
		self::assertSame('SLA Target: 30d', $only['distributionTarget']['label'], 'the histogram line sits at the chosen type\'s deadline');
		self::assertSame(1, array_sum(array_column($only['distribution'], 'count')), 'the histogram counts only the chosen type');
		self::assertSame(2, array_sum(array_column($all['distribution'], 'count')));
	}//end testACaseTypeFilterNarrowsTheTrendAndCarriesItsTargetLine()

	/**
	 * A month with no completed case has no rate (a gap in the line, never 0%), and the month that has
	 * one carries its rate.
	 *
	 * @return void
	 */
	public function testAMonthWithNoCompletedCasesHasNoRateAndNotZero(): void {
		$records = [['id' => 'done-in', 'caseType' => 'type-permit', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-05']];
		$report  = $this->service(records: $records)->getReport(period: '12m', caseType: null, view: null, threshold: 0.25);

		$months = array_column($report['trend'], null, 'month');
		self::assertNull($months['2026-05']['rate'], 'no completed case, so no data point');
		self::assertSame(0, $months['2026-05']['total']);
		self::assertSame(100, $months['2026-06']['rate']);
	}//end testAMonthWithNoCompletedCasesHasNoRateAndNotZero()

	/**
	 * A case type with no completed case in the range is a row with no figures in the breakdown, and is
	 * not in the compliance list.
	 *
	 * @return void
	 */
	public function testACaseTypeWithNoCompletedCasesHasNoFiguresAndNoComplianceRow(): void {
		$records = [['id' => 'done-in', 'caseType' => 'type-permit', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-05']];
		$report  = $this->service(records: $records)->getReport(period: '12m', caseType: null, view: null, threshold: 0.25);

		self::assertSame(['type-permit'], array_column($report['sla'], 'id'), 'the other type is not in the compliance list');
		$row = array_column($report['breakdown'], null, 'id')['type-other'];
		self::assertNull($row['complianceRate']);
		self::assertNull($row['avgActualDays']);
		self::assertSame(0, $row['total']);
	}//end testACaseTypeWithNoCompletedCasesHasNoFiguresAndNoComplianceRow()

	/**
	 * Without a completed case in the range the overall rate is not a number, and no list or chart row
	 * is invented.
	 *
	 * @return void
	 */
	public function testNoCompletedCasesInTheRangeHasNoOverallRate(): void {
		$report = $this->service(records: [])->getReport(period: '12m', caseType: null, view: null, threshold: 0.25);

		self::assertNull($report['slaSummary']['overallRate']);
		self::assertSame(0, $report['slaSummary']['total']);
		self::assertSame([], $report['sla']);
		self::assertSame([], $report['atRisk']);
	}//end testNoCompletedCasesInTheRangeHasNoOverallRate()

	/**
	 * A filter by identifier covers every version of the type: the Woo terms
	 * table asks for "woo-verzoek" and the open cases sit on version 2, whose
	 * OpenRegister slug is "woo-verzoek-v2".
	 *
	 * @return void
	 */
	public function testCaseTypeFilterByIdentifierCoversEveryVersion(): void {
		$this->loader = $this->createMock(originalClassName: ProcessMiningDataLoader::class);
		$this->loader->method('loadCaseTypes')->willReturn(
			[
				['id' => 'woo-1', 'identifier' => 'woo-verzoek', '@self' => ['slug' => 'woo-verzoek'], 'title' => 'Woo-verzoek', 'processingDeadline' => 'P28D'],
				[
					'id'                 => 'woo-2',
					'identifier'         => 'woo-verzoek',
					'@self'              => ['slug' => 'woo-verzoek-v2'],
					'title'              => 'Woo-verzoek',
					'processingDeadline' => 'P28D',
				],
				['id' => 'type-other', 'identifier' => 'other', 'title' => 'Other', 'processingDeadline' => 'P30D'],
			]
		);
		$this->loader->method('loadStatusTypes')->willReturn([['id' => 'st-open', 'isFinal' => false]]);

		$report = $this->service(
			records: [
				['id' => 'woo-open', 'caseType' => 'woo-2', 'status' => 'st-open', 'startDate' => '2026-06-01', 'title' => 'Woo v2'],
				['id' => 'woo-old', 'caseType' => 'woo-1', 'status' => 'st-open', 'startDate' => '2026-06-01', 'title' => 'Woo v1'],
				['id' => 'other-open', 'caseType' => 'type-other', 'status' => 'st-open', 'startDate' => '2026-06-01'],
			]
		)->getReport(period: 'all', caseType: 'woo-verzoek', view: 'atRisk', threshold: 1.0);

		$ids = array_column(array: $report['atRisk'], column_key: 'id');
		sort(array: $ids);
		self::assertSame(expected: ['woo-old', 'woo-open'], actual: $ids);
	}//end testCaseTypeFilterByIdentifierCoversEveryVersion()

	/**
	 * One day is singular: "1 day late", not "1 days late" (DqLeadTime
	 * Wettelijke Woo-termijnen read "1 dagen te laat").
	 *
	 * @return void
	 */
	public function testOneDayIsSingular(): void {
		$report = $this->service(
			records: [['id' => 'one-late', 'caseType' => 'type-permit', 'status' => 'st-open', 'startDate' => '2026-06-04']]
		)->getReport(period: '12m', caseType: null, view: 'atRisk', threshold: 1.0);

		self::assertSame(expected: '1 day late', actual: $report['atRisk'][0]['remainingLabel']);
	}//end testOneDayIsSingular()

	/**
	 * The breakdown has one row per case type, not per version: Woo-verzoek
	 * v1 and v2 share an identifier and read as one row with their records
	 * together.
	 *
	 * @return void
	 */
	public function testBreakdownHasOneRowPerCaseTypeNotPerVersion(): void {
		$this->loader = $this->createMock(originalClassName: ProcessMiningDataLoader::class);
		$this->loader->method('loadCaseTypes')->willReturn(
			[
				['id' => 'woo-1', 'identifier' => 'woo-verzoek', 'title' => 'Woo-verzoek', 'processingDeadline' => 'P28D'],
				['id' => 'woo-2', 'identifier' => 'woo-verzoek', 'title' => 'Woo-verzoek', 'processingDeadline' => 'P28D'],
				['id' => 'type-other', 'identifier' => 'other', 'title' => 'Other', 'processingDeadline' => 'P30D'],
			]
		);
		$this->loader->method('loadStatusTypes')->willReturn([['id' => 'st-done', 'isFinal' => true]]);

		$report = $this->service(
			records: [
				['id' => 'w1', 'caseType' => 'woo-1', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-05'],
				['id' => 'w2', 'caseType' => 'woo-2', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-11'],
				['id' => 'w3', 'caseType' => 'woo-2', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-09'],
			]
		)->getReport(period: '12m', caseType: null, view: 'breakdown', threshold: 1.0);

		$rows = $report['breakdown'];
		self::assertSame(expected: ['Woo-verzoek', 'Other'], actual: array_column(array: $rows, column_key: 'name'));
		self::assertSame(expected: 3, actual: $rows[0]['total']);
		self::assertSame(expected: 'woo-2', actual: $rows[0]['id']);
	}//end testBreakdownHasOneRowPerCaseTypeNotPerVersion()

	/**
	 * The compliance per case type ("Naleving per zaaktype") is one row per
	 * case type too: Woo-verzoek v1 and v2 together.
	 *
	 * @return void
	 */
	public function testComplianceHasOneRowPerCaseTypeNotPerVersion(): void {
		$this->loader = $this->createMock(originalClassName: ProcessMiningDataLoader::class);
		$this->loader->method('loadCaseTypes')->willReturn(
			[
				['id' => 'woo-1', 'identifier' => 'woo-verzoek', 'title' => 'Woo-verzoek', 'processingDeadline' => 'P28D'],
				['id' => 'woo-2', 'identifier' => 'woo-verzoek', 'title' => 'Woo-verzoek', 'processingDeadline' => 'P28D'],
			]
		);
		$this->loader->method('loadStatusTypes')->willReturn([['id' => 'st-done', 'isFinal' => true]]);

		$report = $this->service(
			records: [
				['id' => 'w1', 'caseType' => 'woo-1', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-05'],
				['id' => 'w2', 'caseType' => 'woo-2', 'status' => 'st-done', 'startDate' => '2026-06-01', 'endDate' => '2026-06-11'],
			]
		)->getReport(period: '12m', caseType: null, view: 'sla', threshold: 1.0);

		self::assertCount(expectedCount: 1, haystack: $report['sla']);
		self::assertSame(expected: 2, actual: $report['sla'][0]['total']);
	}//end testComplianceHasOneRowPerCaseTypeNotPerVersion()

	/**
	 * The unfiltered report is handed to the publisher.
	 *
	 * @return void
	 */
	public function testUnfilteredReportIsPublished(): void {
		$this->publisher->expects(self::once())->method('publish')->with(self::callback(static fn (array $report): bool => isset($report['trend'])));

		$this->service(records: $this->records())->getReport(period: '3m', caseType: null, view: 'trend', threshold: 0.25);
	}//end testUnfilteredReportIsPublished()

	/**
	 * A load that reaches the limit says the figures are short.
	 *
	 * @return void
	 */
	public function testTruncatedAtTheLoadLimit(): void {
		$records = array_fill(0, ProcessMiningDataLoader::CASE_LIMIT, ['id' => 'x', 'caseType' => 'type-permit', 'status' => 'st-open']);

		$report = $this->service(records: $records)->getReport(period: '12m', caseType: null, view: 'breakdown', threshold: 0.25);

		self::assertTrue($report['truncated']);
	}//end testTruncatedAtTheLoadLimit()
}//end class
