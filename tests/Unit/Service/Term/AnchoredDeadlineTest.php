<?php

/**
 * AnchoredDeadline unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\Term\AnchoredDeadline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Term\AnchoredDeadline::class)]
class AnchoredDeadlineTest extends TestCase {

	/**
	 * A window from one week before to one week after the start of business.
	 *
	 * @var array<string, mixed>
	 */
	private const WINDOW = [
		'opensAt' => ['anchor' => 'startdatumOnderneming', 'offset' => '-P7D', 'label' => 'Een week voor de start'],
		'terms' => [['anchor' => 'startdatumOnderneming', 'offset' => 'P7D', 'label' => 'Een week na de start']],
	];

	/**
	 * Eight days after adoption, at the latest twelve months after the end of the year.
	 *
	 * @var array<string, mixed>
	 */
	private const CHAIN = [
		'terms' => [
			['anchor' => 'vaststellingsdatum', 'offset' => 'P8D', 'label' => 'Binnen 8 dagen na vaststelling'],
			['anchor' => 'einddatumBoekjaar', 'offset' => 'P12M', 'label' => 'Uiterlijk 12 maanden na einde boekjaar'],
		],
	];

	/**
	 * The window's two edges, from an answered case property.
	 *
	 * @return void
	 */
	public function testAWindowAroundTheStartOfBusiness(): void {
		$case = ['properties' => [['name' => 'startdatumOnderneming', 'value' => '2026-12-01']]];

		$result = (new AnchoredDeadline())->compute(rule: self::WINDOW, case: $case);

		$this->assertSame(expected: '2026-12-08', actual: $result['deadline']);
		$this->assertSame(expected: '2026-11-24', actual: $result['opensAt']);
		$this->assertSame(expected: ['opens', 'term'], actual: array_column($result['basis'], 'edge'));
		$this->assertSame(expected: [false, true], actual: array_column($result['basis'], 'decides'));
		$this->assertSame(expected: '2026-12-01', actual: $result['basis'][1]['anchorDate']);
	}//end testAWindowAroundTheStartOfBusiness()

	/**
	 * Of two terms that end on the same day, the first declared one decides.
	 *
	 * @return void
	 */
	public function testTheFirstOfEqualDatesDecides(): void {
		$rule = [
			'terms' => [
				['anchor' => 'startdatumOnderneming', 'offset' => 'P7D', 'label' => 'Eerste'],
				['anchor' => 'startdatumOnderneming', 'offset' => 'P1W', 'label' => 'Tweede'],
			],
		];
		$case = ['properties' => [['name' => 'startdatumOnderneming', 'value' => '2026-12-01']]];

		$result = (new AnchoredDeadline())->compute(rule: $rule, case: $case);

		$this->assertSame(expected: '2026-12-08', actual: $result['deadline']);
		$this->assertSame(expected: [true, false], actual: array_column($result['basis'], 'decides'));
	}//end testTheFirstOfEqualDatesDecides()

	/**
	 * The earliest of two terms decides, and both are explained.
	 *
	 * @return void
	 */
	public function testTheEarliestTermDecides(): void {
		$case = [
			'properties' => [
				['name' => 'einddatumBoekjaar', 'value' => '2025-12-31'],
				['name' => 'vaststellingsdatum', 'value' => '2026-10-31T10:00:00+01:00'],
			],
		];

		$result = (new AnchoredDeadline())->compute(rule: self::CHAIN, case: $case);

		$this->assertSame(expected: '2026-11-08', actual: $result['deadline']);
		$this->assertSame(expected: '', actual: $result['opensAt']);
		$this->assertSame(expected: ['2026-11-08', '2026-12-31'], actual: array_column($result['basis'], 'date'));
		$this->assertSame(expected: [true, false], actual: array_column($result['basis'], 'decides'));
	}//end testTheEarliestTermDecides()

	/**
	 * The later term decides when it is the earlier date.
	 *
	 * @return void
	 */
	public function testTheCapDecidesWhenAdoptionIsLate(): void {
		$case = ['einddatumBoekjaar' => '2025-12-31', 'properties' => ['vaststellingsdatum' => '2026-12-28']];

		$result = (new AnchoredDeadline())->compute(rule: self::CHAIN, case: $case);

		$this->assertSame(expected: '2026-12-31', actual: $result['deadline']);
		$this->assertSame(expected: [false, true], actual: array_column($result['basis'], 'decides'));
	}//end testTheCapDecidesWhenAdoptionIsLate()

	/**
	 * A term whose anchor is empty waits; the others still decide.
	 *
	 * @return void
	 */
	public function testATermWithoutItsDateWaits(): void {
		$case = ['properties' => [['name' => 'einddatumBoekjaar', 'value' => '2025-12-31'], ['name' => 'vaststellingsdatum', 'value' => '']]];

		$result = (new AnchoredDeadline())->compute(rule: self::CHAIN, case: $case);

		$this->assertSame(expected: '2026-12-31', actual: $result['deadline']);
		$this->assertSame(expected: '', actual: $result['basis'][0]['date']);
		$this->assertSame(expected: '', actual: $result['basis'][0]['anchorDate']);
	}//end testATermWithoutItsDateWaits()

	/**
	 * No anchor holds a date: no deadline, and the basis says what is missing.
	 *
	 * @return void
	 */
	public function testNoDateNoDeadline(): void {
		$result = (new AnchoredDeadline())->compute(rule: self::WINDOW, case: ['startdatumOnderneming' => 'binnenkort']);

		$this->assertSame(expected: '', actual: $result['deadline']);
		$this->assertSame(expected: '', actual: $result['opensAt']);
		$this->assertCount(expectedCount: 2, haystack: $result['basis']);
	}//end testNoDateNoDeadline()

	/**
	 * A case field works as an anchor, and an unreadable offset leaves the term empty.
	 *
	 * @return void
	 */
	public function testACaseFieldAnchorAndABadOffset(): void {
		$rule = ['terms' => [['anchor' => 'startDate', 'offset' => 'P6W'], ['anchor' => 'startDate', 'offset' => 'zes weken']]];

		$result = (new AnchoredDeadline())->compute(rule: $rule, case: ['startDate' => '2026-01-01']);

		$this->assertSame(expected: '2026-02-12', actual: $result['deadline']);
		$this->assertSame(expected: '', actual: $result['basis'][1]['date']);
	}//end testACaseFieldAnchorAndABadOffset()

	/**
	 * Only a rule with a term that names an anchor counts as declared.
	 *
	 * @return void
	 */
	public function testWhatCountsAsDeclared(): void {
		$deadlines = new AnchoredDeadline();

		$this->assertTrue(condition: $deadlines->isDeclared(rule: self::CHAIN));
		$this->assertFalse(condition: $deadlines->isDeclared(rule: null));
		$this->assertFalse(condition: $deadlines->isDeclared(rule: []));
		$this->assertFalse(condition: $deadlines->isDeclared(rule: ['terms' => [['offset' => 'P8D']]]));
		$this->assertFalse(condition: $deadlines->isDeclared(rule: ['opensAt' => ['anchor' => 'x']]));
	}//end testWhatCountsAsDeclared()

	/**
	 * A term-end roll that moves a Saturday or a Sunday to the Monday after.
	 *
	 * @return TermTimerServiceInterface The stub.
	 */
	private function weekendRoll(): TermTimerServiceInterface {
		$calendar = $this->createMock(TermTimerServiceInterface::class);
		$calendar->method('rollTermEndFor')->willReturnCallback(
			static function (DateTimeImmutable $date, array $definitie = []): DateTimeImmutable {
				while ((int)$date->format('N') >= 6) {
					$date = $date->modify('+1 day');
				}

				return $date;
			}
		);

		return $calendar;
	}//end weekendRoll()

	/**
	 * With rollToWorkingDay a Saturday end moves to Monday, the counted date stays on the row
	 * and the window start does not move.
	 *
	 * @return void
	 */
	public function testARollingRuleMovesTheTermEndOffTheWeekend(): void {
		$rule = (self::WINDOW + ['rollToWorkingDay' => true]);
		$case = ['properties' => [['name' => 'startdatumOnderneming', 'value' => '2026-12-05']]];

		$result = (new AnchoredDeadline(calendar: $this->weekendRoll()))->compute(rule: $rule, case: $case);

		$this->assertSame(expected: '2026-12-14', actual: $result['deadline']);
		$this->assertSame(expected: '2026-11-28', actual: $result['opensAt']);
		$this->assertSame(expected: '2026-12-14', actual: $result['basis'][1]['date']);
		$this->assertSame(expected: '2026-12-12', actual: $result['basis'][1]['countedDate']);
		$this->assertArrayNotHasKey(key: 'countedDate', array: $result['basis'][0]);
	}//end testARollingRuleMovesTheTermEndOffTheWeekend()

	/**
	 * The roll decides the earliest term on the rolled dates, and a weekday end gets no countedDate.
	 *
	 * @return void
	 */
	public function testTheEarliestRolledTermDecides(): void {
		$rule = (self::CHAIN + ['rollToWorkingDay' => true]);
		$case = [
			'properties' => [
				['name' => 'einddatumBoekjaar', 'value' => '2025-12-31'],
				['name' => 'vaststellingsdatum', 'value' => '2026-10-31'],
			],
		];

		$result = (new AnchoredDeadline(calendar: $this->weekendRoll()))->compute(rule: $rule, case: $case);

		// 8 November 2026 is a Sunday; 31 December 2026 a Thursday.
		$this->assertSame(expected: '2026-11-09', actual: $result['deadline']);
		$this->assertSame(expected: ['2026-11-09', '2026-12-31'], actual: array_column($result['basis'], 'date'));
		$this->assertSame(expected: '2026-11-08', actual: $result['basis'][0]['countedDate']);
		$this->assertArrayNotHasKey(key: 'countedDate', array: $result['basis'][1]);
		$this->assertTrue(condition: $result['basis'][0]['decides']);
	}//end testTheEarliestRolledTermDecides()

	/**
	 * Without the flag the calendar is never asked, and without a calendar the flag keeps calendar days.
	 *
	 * @return void
	 */
	public function testTheRollIsOptInAndNeedsACalendar(): void {
		$case = ['properties' => [['name' => 'startdatumOnderneming', 'value' => '2026-12-05']]];

		$calendar = $this->createMock(TermTimerServiceInterface::class);
		$calendar->expects($this->never())->method('rollTermEndFor');
		$unrolled = (new AnchoredDeadline(calendar: $calendar))->compute(rule: self::WINDOW, case: $case);
		$this->assertSame(expected: '2026-12-12', actual: $unrolled['deadline']);
		$this->assertArrayNotHasKey(key: 'countedDate', array: $unrolled['basis'][1]);

		$noCalendar = (new AnchoredDeadline())->compute(rule: (self::WINDOW + ['rollToWorkingDay' => true]), case: $case);
		$this->assertSame(expected: '2026-12-12', actual: $noCalendar['deadline']);

		$deadlines = new AnchoredDeadline();
		$this->assertTrue(condition: $deadlines->rolls(rule: ['rollToWorkingDay' => true]));
		$this->assertFalse(condition: $deadlines->rolls(rule: ['rollToWorkingDay' => 'yes']));
		$this->assertFalse(condition: $deadlines->rolls(rule: self::WINDOW));
	}//end testTheRollIsOptInAndNeedsACalendar()
}//end class
