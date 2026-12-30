<?php

/**
 * The dashboard KPI counters over term instances: counted, met, missed, over
 * their term, and each one's duration in days.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\TermCaseTypeResolver;
use OCA\Dossiq\Service\Term\TermDashboardFigures;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Term\TermDashboardFigures::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermOutcome::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\TermCaseTypeResolver::class)]
class TermDashboardFiguresTallyTest extends TestCase {

	/**
	 * The figures, with no store behind them: the tally reads nothing.
	 *
	 * @return TermDashboardFigures
	 */
	private function figures(): TermDashboardFigures {
		$settings = $this->createMock(SettingsService::class);
		$settings->expects($this->never())->method('getObjectService');

		return new TermDashboardFigures(settingsService: $settings, caseTypes: new TermCaseTypeResolver(settingsService: $settings));
	}//end figures()

	/**
	 * Every row is counted; completed in time is met, completed late and exceeded are missed, exceeded is an overrun.
	 *
	 * @return void
	 */
	public function testTheCountersFollowEachRowsOutcome(): void {
		$rows = [
			['status' => 'completed', 'voltooiDatum' => '2026-04-10', 'startDate' => '2026-04-01T09:00:00', 'endDateCurrent' => '2026-04-15'],
			['status' => 'completed', 'voltooiDatum' => '2026-04-20', 'startDate' => '2026-04-01', 'endDateCurrent' => '2026-04-15'],
			['status' => 'exceeded', 'startDate' => '2026-04-01', 'endDateCurrent' => '2026-04-11'],
			['status' => 'lopend', 'startDate' => '2026-04-01'],
			['status' => 'paused', 'endDateCurrent' => '2026-05-01'],
		];

		$this->assertSame(
			['total' => 5, 'within' => 1, 'missed' => 2, 'overrun' => 1, 'durations' => [14, 14, 10]],
			$this->figures()->tally(rows: $rows, filters: [])
		);
	}//end testTheCountersFollowEachRowsOutcome()

	/**
	 * A case-type filter counts only that type's rows.
	 *
	 * @return void
	 */
	public function testACaseTypeFilterCountsOnlyThatType(): void {
		$rows = [
			['caseType' => 'woo', 'status' => 'completed', 'startDate' => '2026-04-01', 'endDateCurrent' => '2026-04-03'],
			['caseType' => 'melding', 'status' => 'exceeded'],
			['status' => 'exceeded'],
		];

		$this->assertSame(
			['total' => 1, 'within' => 1, 'missed' => 0, 'overrun' => 0, 'durations' => [2]],
			$this->figures()->tally(rows: $rows, filters: ['caseType' => 'woo'])
		);
		$this->assertSame(
			['total' => 0, 'within' => 0, 'missed' => 0, 'overrun' => 0, 'durations' => []],
			$this->figures()->tally(rows: [], filters: [])
		);
	}//end testACaseTypeFilterCountsOnlyThatType()
	/**
	 * The penalty sums each counted term's accrued cents, honouring the case-type filter.
	 *
	 * @return void
	 */
	public function testThePenaltySumsTheCountedTermsAccruals(): void {
		$rows     = [
			['id' => 't-1', 'caseType' => 'woo'],
			['id' => 't-2', 'caseType' => 'melding'],
			['id' => 't-3', 'caseType' => 'woo'],
			['caseType' => 'woo'],
		];
		$accruals = ['t-1' => ['cents' => 1250], 't-2' => ['cents' => 700], '' => ['cents' => 5]];

		$this->assertSame(1955, $this->figures()->penaltyCents(rows: $rows, filters: [], accruals: $accruals));
		$this->assertSame(1255, $this->figures()->penaltyCents(rows: $rows, filters: ['caseType' => 'woo'], accruals: $accruals));
		$this->assertSame(0, $this->figures()->penaltyCents(rows: [], filters: [], accruals: $accruals));
	}//end testThePenaltySumsTheCountedTermsAccruals()
}//end class
