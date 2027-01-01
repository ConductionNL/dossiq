<?php

/**
 * Unit tests for SupervisionPlanQuarter: a supervision plan narrowed to one quarter.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionPlanProgress;
use OCA\Dossiq\Service\Inspection\SupervisionPlanQuarter;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The year unchanged, or one quarter's inspections with each category's planned count.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionPlanQuarter::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\SupervisionPlanProgress::class)]
class SupervisionPlanQuarterTest extends TestCase {

	/**
	 * A quarter keeps the inspections dated in it; an unparseable or out-of-range month is in none.
	 *
	 * @return void
	 */
	public function testAQuarterKeepsOnlyItsDatedInspections(): void {
		$categories  = [['id' => 'hos', 'planned' => 9], ['id' => 'con', 'planned' => 9]];
		$inspections = [
			['planCategory' => 'hos', 'scheduledAt' => '2026-04-02'],
			['planCategory' => 'hos', 'scheduledAt' => '2026-06-30'],
			['planCategory' => 'con', 'scheduledAt' => '2026-01-15'],
			['planCategory' => 'con', 'scheduledAt' => '2026-13-01'],
			['planCategory' => 'con', 'scheduledAt' => '2026-00-01'],
			['planCategory' => 'con', 'scheduledAt' => 'soon'],
		];

		$narrowed = (new SupervisionPlanQuarter())->narrow($categories, $inspections, SupervisionPlanProgress::QUARTER, 2);

		self::assertSame(SupervisionPlanProgress::QUARTER, $narrowed['period']);
		self::assertSame([$inspections[0], $inspections[1]], $narrowed['inspections']);
		self::assertSame([2, 0], array_column($narrowed['categories'], 'planned'));

		// Month 00 would compute as the first quarter; it is no month, so it is not there.
		$first = (new SupervisionPlanQuarter())->narrow($categories, $inspections, SupervisionPlanProgress::QUARTER, 1);
		self::assertSame([$inspections[2]], $first['inspections']);
		self::assertSame([0, 1], array_column($first['categories'], 'planned'));
	}//end testAQuarterKeepsOnlyItsDatedInspections()

	/**
	 * Any other period reads the year, with both lists unchanged.
	 *
	 * @return void
	 */
	public function testAnyOtherPeriodIsTheYearUnchanged(): void {
		$categories  = [['id' => 'hos', 'planned' => 9]];
		$inspections = [['planCategory' => 'hos', 'scheduledAt' => '2026-13-01']];

		self::assertSame(
			['period' => SupervisionPlanProgress::YEAR, 'categories' => $categories, 'inspections' => $inspections],
			(new SupervisionPlanQuarter())->narrow($categories, $inspections, 'whatever', 2)
		);
	}//end testAnyOtherPeriodIsTheYearUnchanged()
}//end class
