<?php

/**
 * Dossiq calendar day of an engine answer.
 *
 * OpenRegister's SLA calculator answers a business-day addition with an
 * INSTANT: the start of the working day on the calendar's own clock
 * (Europe/Amsterdam for the Dutch calendars). Monday 28 December 00:00 in
 * Amsterdam is Sunday 27 December 23:00 UTC, so a date read off that instant
 * in UTC is the Sunday before the day the calendar named, and every rolled or
 * counted term end landed one day early. A term end is a DAY, so it is read
 * on the calendar's clock and handed back as midnight of that day in the
 * timezone the question was asked in.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Termijn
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
 *
 * @spec openspec/specs/woo-case-type/spec.md#scenario-a-woo-term-ending-on-a-holiday-rolls
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Termijn;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * The calendar day an engine answer names.
 *
 * @spec openspec/specs/woo-case-type/spec.md#scenario-a-woo-term-ending-on-a-holiday-rolls
 */
final class CalendarDay {

	/**
	 * The day the calendar named, as midnight in the asker's timezone.
	 *
	 * @param DateTimeImmutable $answered The engine's answer (an instant).
	 * @param object            $calendar The calendar it was asked on; its getTimezone() is read when it has one.
	 * @param DateTimeZone      $asked    The timezone the question was asked in.
	 *
	 * @return DateTimeImmutable Midnight of the named day, in $asked.
	 *
	 * @spec openspec/specs/woo-case-type/spec.md#scenario-a-woo-term-ending-on-a-holiday-rolls
	 */
	public function dayNamed(DateTimeImmutable $answered, object $calendar, DateTimeZone $asked): DateTimeImmutable {
		$onCalendarClock = $answered->setTimezone($this->zoneOf(calendar: $calendar, fallback: $asked));

		return new DateTimeImmutable($onCalendarClock->format('Y-m-d'), $asked);
	}//end dayNamed()

	/**
	 * The calendar's own timezone, or the fallback when it names none or an unknown one.
	 *
	 * @param object       $calendar The calendar.
	 * @param DateTimeZone $fallback The timezone to use otherwise.
	 *
	 * @return DateTimeZone The zone.
	 */
	private function zoneOf(object $calendar, DateTimeZone $fallback): DateTimeZone {
		if (method_exists($calendar, 'getTimezone') === false) {
			return $fallback;
		}

		try {
			$name = (string)$calendar->getTimezone();
			if ($name === '') {
				return $fallback;
			}

			return new DateTimeZone($name);
		} catch (Throwable) {
			return $fallback;
		}
	}//end zoneOf()
}//end class
