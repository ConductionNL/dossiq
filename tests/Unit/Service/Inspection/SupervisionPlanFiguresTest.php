<?php

/**
 * Unit tests for SupervisionPlanFigures: the board's period totals and hours.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Inspection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionPlanFigures;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;


/**
 * The period totals, the hours and the percentage.
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionPlanFigures::class)]
class SupervisionPlanFiguresTest extends TestCase {

	/**
	 * The totals sum the rows, never count below zero remaining, and read the breakdown per category.
	 *
	 * @return void
	 */
	public function testPeriodTotalsSumTheRows(): void {
		$rows = [
			['name' => 'Horeca', 'planned' => 4, 'completed' => 3, 'cancelled' => 2],
			['name' => 'Bouw', 'planned' => 0, 'completed' => 1, 'cancelled' => 0],
		];

		self::assertSame(
			[
				'scheduled'  => 4,
				'breakdown'  => '4 horeca · 0 bouw',
				'completed'  => 4,
				'cancelled'  => 2,
				'remaining'  => 0,
				'completion' => 100,
			],
			(new SupervisionPlanFigures())->periodTotals(shown: $rows)
		);
	}//end testPeriodTotalsSumTheRows()

	/**
	 * Short hours are the demand over capacity, never negative.
	 *
	 * @return void
	 */
	public function testHoursAreShortOnlyOverCapacity(): void {
		$figures = new SupervisionPlanFigures();
		$rows    = [['demandHours' => 30.0], ['demandHours' => 12.5]];

		self::assertSame(['capacityHours' => 40.0, 'demandHours' => 42.5, 'shortHours' => 2.5], $figures->hours(plan: ['capacityHours' => 40], rows: $rows));
		self::assertSame(0.0, $figures->hours(plan: ['capacityHours' => 50], rows: $rows)['shortHours']);
	}//end testHoursAreShortOnlyOverCapacity()

	/**
	 * A percentage rounds, and is 0 with nothing to divide by.
	 *
	 * @return void
	 */
	public function testPercentRoundsAndGuardsZero(): void {
		$figures = new SupervisionPlanFigures();

		self::assertSame(67, $figures->percent(part: 2, whole: 3));
		self::assertSame(0, $figures->percent(part: 5, whole: 0));
	}//end testPercentRoundsAndGuardsZero()
}//end class
