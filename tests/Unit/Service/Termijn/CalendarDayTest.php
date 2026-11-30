<?php

/**
 * Tests for CalendarDay.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/woo-case-type/spec.md#scenario-a-woo-term-ending-on-a-holiday-rolls
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Termijn;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Dossiq\Service\Termijn\CalendarDay;
use PHPUnit\Framework\TestCase;

/**
 * The day an engine answer names is read on the calendar's clock.
 */
class CalendarDayTest extends TestCase {

	/**
	 * Monday 00:00 in Amsterdam, answered as Sunday 23:00 UTC, is the Monday.
	 *
	 * @return void
	 */
	public function testAnAmsterdamMidnightAnsweredInUtcIsTheDayItNamed(): void {
		$calendar = new class {
			/**
			 * The calendar's zone.
			 *
			 * @return string
			 */
			public function getTimezone(): string {
				return 'Europe/Amsterdam';
			}//end getTimezone()
		};

		$day = (new CalendarDay())->dayNamed(
			answered: new DateTimeImmutable('2026-12-27T23:00:00+00:00'),
			calendar: $calendar,
			asked: new DateTimeZone('UTC')
		);

		self::assertSame(expected: '2026-12-28T00:00:00+00:00', actual: $day->format(DATE_ATOM));
	}//end testAnAmsterdamMidnightAnsweredInUtcIsTheDayItNamed()

	/**
	 * A calendar that names no zone, or an unknown one, is read in the asker's zone.
	 *
	 * @return void
	 */
	public function testACalendarWithoutAUsableZoneIsReadInTheAskersZone(): void {
		$unknown = new class {
			/**
			 * The calendar's zone.
			 *
			 * @return string
			 */
			public function getTimezone(): string {
				return 'Nowhere/Atlantis';
			}//end getTimezone()
		};
		$answered = new DateTimeImmutable('2026-12-27T23:00:00+00:00');
		$utc      = new DateTimeZone('UTC');

		$days     = new CalendarDay();

		$unknownDay = $days->dayNamed(answered: $answered, calendar: $unknown, asked: $utc);
		$zonelessDay = $days->dayNamed(answered: $answered, calendar: new \stdClass(), asked: $utc);
		self::assertSame(expected: '2026-12-27', actual: $unknownDay->format('Y-m-d'));
		self::assertSame(expected: '2026-12-27', actual: $zonelessDay->format('Y-m-d'));
	}//end testACalendarWithoutAUsableZoneIsReadInTheAskersZone()
}//end class
