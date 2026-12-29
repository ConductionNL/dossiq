<?php

/**
 * Unit tests for SupervisionVisitRate: a visit rate in the parts its words are made of.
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

use OCA\Dossiq\Service\Inspection\SupervisionVisitRate;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every N months, every N years, yearly, or nothing.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Inspection\SupervisionVisitRate::class)]
class SupervisionVisitRateTest extends TestCase {

	/**
	 * No visits, or a negative rate, has no words at all.
	 *
	 * @return void
	 */
	public function testNoVisitsHaveNoWords(): void {
		$rate = new SupervisionVisitRate();

		self::assertSame([], $rate->inWords(0.0));
		self::assertSame([], $rate->inWords(-2.0));
	}//end testNoVisitsHaveNoWords()

	/**
	 * Once a year is yearly; more often is every N months; less often every N years, at least two.
	 *
	 * @return void
	 */
	public function testTheRateFallsIntoItsBand(): void {
		$rate = new SupervisionVisitRate();

		self::assertSame(['yearly' => true], $rate->inWords(1.0));
		self::assertSame(['everyMonths' => 3], $rate->inWords(4.0));
		self::assertSame(['everyMonths' => 1], $rate->inWords(52.0));
		self::assertSame(['everyYears' => 4], $rate->inWords(0.25));
		self::assertSame(['everyYears' => 2], $rate->inWords(0.9));
	}//end testTheRateFallsIntoItsBand()
}//end class
