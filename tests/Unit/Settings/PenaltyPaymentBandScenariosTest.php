<?php

/**
 * The four penalty-payment scenarios, asserted on the shipped calculation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Walks the day counts of the dwangsom-calculation scenarios over the rate
 * bands and ceiling that `penaltyPaymentCalculation` ships. The accrual is a
 * stored OpenRegister calculation, so these tests read its bands and ceiling
 * from the register fragment and apply them day by day, the way the
 * `graduated` operator does.
 *
 * @spec openspec/specs/dwangsom-calculation/spec.md
 */
final class PenaltyPaymentBandScenariosTest extends TestCase {

	/**
	 * The shipped penalty schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/register.d/60-termijnbewaking.json';
		$data = json_decode((string)file_get_contents($file), true);
		return $data['components']['schemas']['penaltyPaymentCalculation'];
	}//end schema()

	/**
	 * The default bands and the ceiling, in euro cents.
	 *
	 * @return array{0: array<int, array<string, int>>, 1: int}
	 */
	private static function bandsAndCeiling(): array {
		$graduated = self::schema()['configuration']['x-openregister-calculations']['cumulativeAmount']['expression']['graduated'];
		return [$graduated[1]['coalesce'][1]['lit'], $graduated[2]['coalesce'][1]];
	}//end bandsAndCeiling()

	/**
	 * Cents accrued after a number of whole days, capped at the ceiling.
	 *
	 * @param int $days Whole days accrued since the grace period ended.
	 *
	 * @return int
	 */
	private static function accrued(int $days): int {
		[$bands, $ceiling] = self::bandsAndCeiling();
		$amount = 0;
		$from   = 0;
		foreach ($bands as $band) {
			$upTo    = ($band['upTo'] ?? PHP_INT_MAX);
			$amount += (max(0, (min($days, $upTo) - $from)) * $band['rate']);
			$from    = $upTo;
		}

		return min($amount, $ceiling);
	}//end accrued()

	/**
	 * The rate of the band the given day falls in, in euro cents.
	 *
	 * @param int $day One-based day of accrual.
	 *
	 * @return int
	 */
	private static function rateOn(int $day): int {
		[$bands] = self::bandsAndCeiling();
		foreach ($bands as $band) {
			if ($day <= ($band['upTo'] ?? PHP_INT_MAX)) {
				return $band['rate'];
			}
		}

		return 0;
	}//end rateOn()

	/**
	 * Ten days after the grace period is 10 x 23 euro = 230 euro at 23 euro a day.
	 *
	 * @spec openspec/specs/dwangsom-calculation/spec.md#requirement-dwangsom-staffel-berekening-volgens-awb-417-req-term-006
	 *
	 * @return void
	 */
	public function testTheFirstTierAccruesTwentyThreeEuroADay(): void {
		self::assertSame(expected: 0, actual: self::accrued(days: 0));
		self::assertSame(expected: 23000, actual: self::accrued(days: 10));
		self::assertSame(expected: 2300, actual: self::rateOn(day: 10));
	}//end testTheFirstTierAccruesTwentyThreeEuroADay()

	/**
	 * Day 15 and day 29 switch the rate and never change what was accrued before.
	 *
	 * @spec openspec/specs/dwangsom-calculation/spec.md#requirement-dwangsom-staffel-berekening-volgens-awb-417-req-term-006
	 *
	 * @return void
	 */
	public function testTierTransitionsAreNotRetroactive(): void {
		self::assertSame(expected: 32200, actual: self::accrued(days: 14));
		self::assertSame(expected: 2300, actual: self::rateOn(day: 14));
		self::assertSame(expected: 3500, actual: self::rateOn(day: 15));
		self::assertSame(expected: (32200 + 3500), actual: self::accrued(days: 15));
		self::assertSame(expected: 4500, actual: self::rateOn(day: 29));
		self::assertSame(expected: 4500, actual: self::rateOn(day: 60));
		self::assertSame(expected: (32200 + (14 * 3500) + 4500), actual: self::accrued(days: 29));
	}//end testTierTransitionsAreNotRetroactive()

	/**
	 * The ceiling is 1.442 euro, reached on day 42 and never passed.
	 *
	 * @spec openspec/specs/dwangsom-calculation/spec.md#requirement-dwangsom-staffel-berekening-volgens-awb-417-req-term-006
	 *
	 * @return void
	 */
	public function testThePlafondIsEnforced(): void {
		[, $ceiling] = self::bandsAndCeiling();
		self::assertSame(expected: 144200, actual: $ceiling);
		self::assertSame(expected: 144200, actual: self::accrued(days: 42));
		self::assertSame(expected: 144200, actual: self::accrued(days: 500));
		self::assertLessThan(expected: 144200, actual: self::accrued(days: 41));
	}//end testThePlafondIsEnforced()

	/**
	 * A decision stops the accrual and locks the final amount on the row.
	 *
	 * @spec openspec/specs/dwangsom-calculation/spec.md#requirement-dwangsom-staffel-berekening-volgens-awb-417-req-term-006
	 *
	 * @return void
	 */
	public function testADecisionStopsAccrualAndLocksTheAmount(): void {
		$schema      = self::schema();
		$calculation = $schema['configuration']['x-openregister-calculations'];

		self::assertContains(needle: 'gestopt-wegens-decision', haystack: $schema['properties']['status']['enum']);
		self::assertSame(expected: 'integer', actual: $schema['properties']['definitiveAmount']['type']);
		self::assertSame(expected: 'date', actual: $schema['properties']['stoppedOn']['format']);
		self::assertStringContainsString(needle: '"stoppedOn"', haystack: (string)json_encode($calculation['currentDag']['expression']));
		self::assertStringContainsString(needle: '"stoppedOn"', haystack: (string)json_encode($calculation['cumulativeAmount']['expression']));
	}//end testADecisionStopsAccrualAndLocksTheAmount()
}//end class
