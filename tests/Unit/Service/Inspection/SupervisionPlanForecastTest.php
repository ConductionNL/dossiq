<?php

/**
 * The supervision plan forecast warns only when the year's pace falls short.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use DateTimeImmutable;
use OCA\Dossiq\Service\Inspection\SupervisionPlanForecast;
use PHPUnit\Framework\TestCase;

/**
 * The pace is per month gone (at least one), the projection is that pace over
 * twelve months, capped at the target, and the catch-up is spread over the
 * months left including the current one.
 */
class SupervisionPlanForecastTest extends TestCase {

	/**
	 * Mid July, six months gone.
	 *
	 * @var string
	 */
	private const JULY = '2026-07-15';

	/**
	 * Forecast for this year's plan.
	 *
	 * @param int    $target    The year's target.
	 * @param int    $completed Inspections done so far.
	 * @param string $today     The day it is.
	 * @param int    $year      The plan's year.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function project(int $target, int $completed, string $today=self::JULY, int $year=2026): array {
		return (new SupervisionPlanForecast())->project(target: $target, completed: $completed, year: $year, today: new DateTimeImmutable($today));
	}//end project()

	/**
	 * Behind pace: the projection and the monthly catch-up are given.
	 *
	 * @return void
	 */
	public function testAPlanBehindPaceIsOffTrackWithTheCatchUp(): void {
		$this->assertSame(
			[['pace' => 5.0, 'projected' => 60, 'target' => 100, 'offTrack' => true, 'neededPerMonth' => 12]],
			$this->project(target: 100, completed: 30)
		);
	}//end testAPlanBehindPaceIsOffTrackWithTheCatchUp()

	/**
	 * On pace, or past the target, there is nothing to say.
	 *
	 * @return void
	 */
	public function testAPlanOnPaceSaysNothing(): void {
		$this->assertSame([], $this->project(target: 100, completed: 50));
		$this->assertSame([], $this->project(target: 100, completed: 140));
	}//end testAPlanOnPaceSaysNothing()

	/**
	 * One short of pace still warns: the projection rounds, then compares.
	 *
	 * @return void
	 */
	public function testJustBelowPaceWarns(): void {
		$forecast = $this->project(target: 100, completed: 49);

		$this->assertSame(98, $forecast[0]['projected']);
		$this->assertSame(9, $forecast[0]['neededPerMonth']);
	}//end testJustBelowPaceWarns()

	/**
	 * No target, or a plan for another year, gives no forecast.
	 *
	 * @return void
	 */
	public function testNoTargetOrAnotherYearGivesNothing(): void {
		$this->assertSame([], $this->project(target: 0, completed: 0));
		$this->assertSame([], $this->project(target: 100, completed: 0, year: 2025));
	}//end testNoTargetOrAnotherYearGivesNothing()

	/**
	 * In January no month is gone yet; it counts as one, and twelve are left.
	 *
	 * @return void
	 */
	public function testJanuaryCountsAsOneMonthGone(): void {
		$this->assertSame(
			[['pace' => 2.0, 'projected' => 24, 'target' => 60, 'offTrack' => true, 'neededPerMonth' => 5]],
			$this->project(target: 60, completed: 2, today: '2026-01-20')
		);
	}//end testJanuaryCountsAsOneMonthGone()

	/**
	 * Without a day given, today is used.
	 *
	 * @return void
	 */
	public function testWithoutADayTodayIsUsed(): void {
		$year = (int)(new DateTimeImmutable())->format('Y');

		$this->assertSame([], (new SupervisionPlanForecast())->project(target: 10, completed: 0, year: ($year - 1), today: null));
		$this->assertTrue((new SupervisionPlanForecast())->project(target: 1000000, completed: 0, year: $year, today: null)[0]['offTrack']);
	}//end testWithoutADayTodayIsUsed()
}//end class
