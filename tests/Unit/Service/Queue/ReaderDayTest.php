<?php

/**
 * Tests for ReaderDay: every property reads back what was passed in.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeZone;
use OCA\Dossiq\Service\Queue\ReaderDay;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReaderDay.
 *
 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
 */
class ReaderDayTest extends TestCase {

	/**
	 * Every property reads back what the constructor got.
	 *
	 * @return void
	 */
	public function testPropertiesReadBack(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$subject = new ReaderDay(
			userId: 'userId-value',
			today: 'today-value',
			zone: $zone
		);

		self::assertSame(expected: 'userId-value', actual: $subject->userId);
		self::assertSame(expected: 'today-value', actual: $subject->today);
		self::assertSame(expected: $zone, actual: $subject->zone);
	}//end testPropertiesReadBack()

	/**
	 * A moment is on the reader's day in the reader's zone, not in UTC; a
	 * blank or unreadable moment is on no day.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/end-of-day-manifest/spec.md#requirement-the-day-lists-are-worked-out-on-the-server
	 */
	public function testIncludesReadsTheMomentInTheReadersZone(): void {
		$day = new ReaderDay(userId: 'pieter', today: '2026-10-20', zone: new DateTimeZone('Europe/Amsterdam'));

		self::assertTrue(condition: $day->includes(moment: '2026-10-20T09:30:00+00:00'));
		self::assertTrue(condition: $day->includes(moment: '2026-10-19T22:30:00+00:00'));
		self::assertFalse(condition: $day->includes(moment: '2026-10-20T22:30:00+00:00'));
		self::assertFalse(condition: $day->includes(moment: ''));
		self::assertFalse(condition: $day->includes(moment: 'not a moment'));
	}//end testIncludesReadsTheMomentInTheReadersZone()
}//end class
