<?php

/**
 * The counting mode words, and the aliases WorkingDayRoll keeps of them.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\Term\CountingMode;
use OCA\Dossiq\Service\Term\WorkingDayRoll;
use PHPUnit\Framework\TestCase;

/**
 * The stored words stay what they were, whichever class a caller names them through.
 *
 * @covers \OCA\Dossiq\Service\Term\CountingMode
 */
final class CountingModeTest extends TestCase {

	/**
	 * The two words are the ones already stored on term definitions.
	 *
	 * @return void
	 */
	public function testTheStoredWordsAreUnchanged(): void {
		self::assertSame('calendarDays', CountingMode::CALENDAR_DAYS);
		self::assertSame('workingDays', CountingMode::WORKING_DAYS);
	}//end testTheStoredWordsAreUnchanged()

	/**
	 * WorkingDayRoll's constants are the same words.
	 *
	 * @return void
	 */
	public function testWorkingDayRollKeepsTheSameWords(): void {
		self::assertSame(CountingMode::CALENDAR_DAYS, WorkingDayRoll::MODE_CALENDAR_DAYS);
		self::assertSame(CountingMode::WORKING_DAYS, WorkingDayRoll::MODE_WORKING_DAYS);
	}//end testWorkingDayRollKeepsTheSameWords()
}//end class
