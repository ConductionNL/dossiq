<?php

/**
 * Unit tests for ExtensionEndDate.
 *
 * The end an extension lands on: a named date that must lie after the current
 * end, else the current end plus the case type's period, rolled by the
 * administered calendar when one is wired.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Lifecycle;

use DateTimeImmutable;
use OCA\Dossiq\Service\Lifecycle\ExtensionEndDate;
use OCA\Dossiq\Service\TermTimerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Service\Lifecycle\ExtensionEndDate::class)]
class ExtensionEndDateTest extends TestCase {

	/**
	 * A named date is taken as named once it lies after the current end, and refused otherwise.
	 *
	 * @return void
	 */
	public function testANamedDateMustLieAfterTheCurrentEnd(): void {
		$endDates = new ExtensionEndDate();

		$this->assertSame(
			expected: '2027-04-01',
			actual: $endDates->resolve(current: '2027-03-01', asked: ['named' => '2027-04-01T10:00:00', 'period' => 'P14D'])
		);
		$this->assertSame(
			expected: '2027-04-01',
			actual: $endDates->resolve(current: '', asked: ['named' => '2027-04-01', 'period' => ''])
		);

		foreach ([['2027-03-01', 'new_end_date_not_later'], ['not a date', 'new_end_date_unreadable']] as [$named, $code]) {
			try {
				$endDates->resolve(current: '2027-03-01', asked: ['named' => $named, 'period' => 'P14D']);
				$this->fail(message: 'Expected '.$code);
			} catch (RuntimeException $e) {
				$this->assertSame(expected: $code, actual: $e->getMessage());
			}
		}
	}//end testANamedDateMustLieAfterTheCurrentEnd()

	/**
	 * Without a named date the period is added, and a missing or unreadable period is refused.
	 *
	 * @return void
	 */
	public function testThePeriodIsAddedWhenNoDateIsNamed(): void {
		$endDates = new ExtensionEndDate();

		$this->assertSame(
			expected: '2027-03-15',
			actual: $endDates->resolve(current: '2027-03-01', asked: ['named' => '', 'period' => 'P14D'])
		);

		foreach ([['', 'extension_period_not_configured'], ['fortnight', 'extension_period_unreadable']] as [$period, $code]) {
			try {
				$endDates->resolve(current: '2027-03-01', asked: ['named' => '', 'period' => $period]);
				$this->fail(message: 'Expected '.$code);
			} catch (RuntimeException $e) {
				$this->assertSame(expected: $code, actual: $e->getMessage());
			}
		}
	}//end testThePeriodIsAddedWhenNoDateIsNamed()

	/**
	 * The calendar decides the day a period lands on; a named date is not rolled.
	 *
	 * @return void
	 */
	public function testTheCalendarRollsTheEndOfAPeriodOnly(): void {
		$timer = $this->createMock(originalClassName: TermTimerService::class);
		$timer->expects($this->once())
			->method('rollTermEndFor')
			->with($this->callback(callback: static fn (DateTimeImmutable $date): bool => $date->format('Y-m-d') === '2027-03-13'))
			->willReturn(new DateTimeImmutable('2027-03-15'));

		$endDates = new ExtensionEndDate(timer: $timer);

		$this->assertSame(
			expected: '2027-03-15',
			actual: $endDates->resolve(current: '2027-03-01', asked: ['named' => '', 'period' => 'P12D'])
		);
		$this->assertSame(
			expected: '2027-03-13',
			actual: $endDates->resolve(current: '2027-03-01', asked: ['named' => '2027-03-13', 'period' => 'P12D'])
		);
	}//end testTheCalendarRollsTheEndOfAPeriodOnly()
	/**
	 * The asked end is the period's end before the calendar moves it, and a
	 * named date as named.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	public function testTheAskedEndIsNotRolled(): void {
		$timer = $this->createMock(originalClassName: TermTimerService::class);
		$timer->expects($this->never())->method('rollTermEndFor');

		$endDates = new ExtensionEndDate(timer: $timer);

		$this->assertSame(
			expected: '2027-03-13',
			actual: $endDates->asked(current: '2027-03-01', asked: ['named' => '', 'period' => 'P12D'])
		);
		$this->assertSame(
			expected: '2027-03-20',
			actual: $endDates->asked(current: '2027-03-01', asked: ['named' => '2027-03-20', 'period' => 'P12D'])
		);
	}//end testTheAskedEndIsNotRolled()

	/**
	 * Without a named date and without a period, the asked end is refused as
	 * not configured, before the calendar is consulted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-pause-extension/spec.md
	 */
	public function testTheAskedEndWithoutAPeriodIsRefused(): void {
		$timer = $this->createMock(originalClassName: TermTimerService::class);
		$timer->expects($this->never())->method('rollTermEndFor');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'extension_period_not_configured');

		(new ExtensionEndDate(timer: $timer))->asked(current: '2027-03-01', asked: ['named' => '', 'period' => '']);
	}//end testTheAskedEndWithoutAPeriodIsRefused()
}//end class
