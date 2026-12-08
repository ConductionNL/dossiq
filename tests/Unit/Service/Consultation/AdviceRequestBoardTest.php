<?php

/**
 * Dossiq AdviceRequestBoardTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\AdviceRequestBoard;
use PHPUnit\Framework\TestCase;

/**
 * The Dashboard's open advice requests (dossiq#5290).
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
 */
class AdviceRequestBoardTest extends TestCase {

	/**
	 * Only the reader's teams' requests count; overdue ones are counted and the three nearest deadlines listed, empty deadlines last.
	 *
	 * @return void
	 */
	public function testTheReadersTeamRequestsAreCountedAndTheNearestListed(): void {
		$waiting = [
			['id' => 'a', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => '2026-12-20', 'subject' => 'Brandveiligheid'],
			['id' => 'b', 'advisoryBodyId' => 'brandweer-group', 'adviceAuthority' => 'Anders genoemd', 'latestResponseDate' => '2026-12-01'],
			['id' => 'c', 'adviceAuthority' => 'brandweer ', 'latestResponseDate' => ''],
			['id' => 'd', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => '2026-12-09'],
			['id' => 'e', 'adviceAuthority' => 'Welstandscommissie', 'latestResponseDate' => '2026-11-01'],
		];
		$teams   = [['groupId' => 'brandweer-group', 'name' => 'Brandweer']];

		$figures = AdviceRequestBoard::teamFigures(waiting: $waiting, teams: $teams, today: '2026-12-08');

		self::assertSame(['Brandweer'], $figures['teams']);
		self::assertSame(4, $figures['open'], 'Welstandscommissie is not the reader\'s team');
		self::assertSame(1, $figures['overdue']);
		self::assertSame(['b', 'd', 'a'], array_column($figures['nearest'], 'id'));
		self::assertSame(['late', 'onTime', 'onTime'], array_column($figures['nearest'], 'state'));
		self::assertSame('Brandveiligheid', $figures['nearest'][2]['subject']);
	}//end testTheReadersTeamRequestsAreCountedAndTheNearestListed()

	/**
	 * A reader in no team sees no requests, not an error.
	 *
	 * @return void
	 */
	public function testAReaderInNoTeamGetsAnEmptyBoard(): void {
		$figures = AdviceRequestBoard::teamFigures(
			waiting: [['id' => 'a', 'adviceAuthority' => 'Brandweer', 'latestResponseDate' => '2026-12-01']],
			teams: [],
			today: '2026-12-08'
		);

		self::assertSame(0, $figures['open']);
		self::assertSame(0, $figures['overdue']);
		self::assertSame([], $figures['nearest']);
	}//end testAReaderInNoTeamGetsAnEmptyBoard()

	/**
	 * Per body: average response days and on-time share of the answered ones, flagged bodies first.
	 *
	 * @return void
	 */
	public function testBodyFiguresAddResponseTimeAndOnTimeShare(): void {
		$report = [
			'threshold'  => 0.2,
			'windowDays' => 30,
			'bodies'     => [
				['adviceAuthority' => 'Brandweer', 'total' => 2, 'late' => 0, 'lateShare' => 0.0, 'flagged' => false],
				['adviceAuthority' => 'Welstandscommissie', 'total' => 2, 'late' => 1, 'lateShare' => 0.5, 'flagged' => true],
			],
		];
		$recent = [
			['adviceAuthority' => 'Brandweer', 'createdAt' => '2026-11-20T09:00:00+00:00', 'closedAt' => '2026-11-30', 'latestResponseDate' => '2026-12-01'],
			['adviceAuthority' => 'Brandweer', 'createdAt' => '2026-11-25', 'closedAt' => '', 'latestResponseDate' => '2026-12-10'],
			['adviceAuthority' => 'Welstandscommissie', 'createdAt' => '2026-11-10', 'closedAt' => '2026-12-05', 'latestResponseDate' => '2026-11-30'],
			['adviceAuthority' => 'Welstandscommissie', 'createdAt' => '2026-11-15', 'closedAt' => '2026-11-20', 'latestResponseDate' => '2026-11-30'],
		];

		$rows = AdviceRequestBoard::bodyFigures(report: $report, recent: $recent, today: '2026-12-08');

		self::assertSame(['Welstandscommissie', 'Brandweer'], array_column($rows, 'adviceAuthority'));
		self::assertSame(15.0, $rows[0]['averageDays']);
		self::assertSame(50, $rows[0]['onTimePercent']);
		self::assertSame(50, $rows[0]['lateSharePercent']);
		self::assertSame(10.0, $rows[1]['averageDays']);
		self::assertSame(100, $rows[1]['onTimePercent']);
		self::assertSame(1, $rows[1]['answered']);
	}//end testBodyFiguresAddResponseTimeAndOnTimeShare()

	/**
	 * A flagged body signals its overdue requests and its response time against the window before; an unflagged one does not.
	 *
	 * @return void
	 */
	public function testAFlaggedBodySignalsOverdueAndTheResponseTimeChange(): void {
		$bodies   = [
			['adviceAuthority' => 'Welstandscommissie', 'flagged' => true, 'averageDays' => 25.0],
			['adviceAuthority' => 'Brandweer', 'flagged' => false, 'averageDays' => 3.0],
		];
		$waiting  = [
			['adviceAuthority' => 'Welstandscommissie', 'latestResponseDate' => '2026-12-01'],
			['adviceAuthority' => 'Welstandscommissie', 'latestResponseDate' => '2026-12-02'],
			['adviceAuthority' => 'Welstandscommissie', 'latestResponseDate' => '2026-12-20'],
			['adviceAuthority' => 'Brandweer', 'latestResponseDate' => '2026-12-01'],
		];
		$requests = [
			['adviceAuthority' => 'Welstandscommissie', 'createdAt' => '2026-10-01', 'closedAt' => '2026-10-11'],
			['adviceAuthority' => 'Welstandscommissie', 'createdAt' => '2026-10-20', 'closedAt' => '2026-10-30'],
			['adviceAuthority' => 'Welstandscommissie', 'createdAt' => '2026-11-20', 'closedAt' => '2026-12-05'],
		];

		$signals = AdviceRequestBoard::bottleneckSignals(
			bodies: $bodies,
			waiting: $waiting,
			requests: $requests,
			window: ['today' => '2026-12-08', 'since' => '2026-11-08']
		);

		self::assertCount(1, $signals);
		self::assertSame('Welstandscommissie', $signals[0]['adviceAuthority']);
		self::assertSame(2, $signals[0]['overdue']);
		self::assertSame(25.0, $signals[0]['averageDays']);
		self::assertSame(10.0, $signals[0]['previousAverageDays']);
		self::assertTrue($signals[0]['rising']);
	}//end testAFlaggedBodySignalsOverdueAndTheResponseTimeChange()
}//end class
