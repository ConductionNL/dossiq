<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use DateTimeImmutable;
use OCA\Dossiq\Service\Inspection\SupervisionNextVisitWords;
use OCA\Dossiq\Service\Inspection\SupervisionNextVisits;
use OCA\Dossiq\Service\Tenant\BillingWords;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * A risk profile's objects come up for their next inspection spread over one interval from next month on.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
class SupervisionNextVisitsTest extends TestCase {

	/**
	 * Visited twice a year: the coming two months, the profile's objects spread over six.
	 *
	 * @return void
	 */
	public function testAProfileVisitedMoreThanOnceAYearIsReadPerMonth(): void {
		$rows = (new SupervisionNextVisits())->forProfile(objects: 34, visitsPerYear: 2.0, today: new DateTimeImmutable('2026-10-15'));

		$this->assertSame(expected: [['count' => 6, 'month' => '2026-11'], ['count' => 5, 'month' => '2026-12']], actual: $rows);
	}//end testAProfileVisitedMoreThanOnceAYearIsReadPerMonth()

	/**
	 * Visited yearly: what is left of this year, then the rest next year, adding up to the objects.
	 *
	 * @return void
	 */
	public function testAYearlyProfileIsReadPerYear(): void {
		$rows = (new SupervisionNextVisits())->forProfile(objects: 118, visitsPerYear: 1.0, today: new DateTimeImmutable('2026-10-15'));

		$this->assertSame(expected: [['count' => 20, 'years' => [2026]], ['count' => 98, 'years' => [2027]]], actual: $rows);
	}//end testAYearlyProfileIsReadPerYear()

	/**
	 * Visited every two years: the rest falls over the two years after this one.
	 *
	 * @return void
	 */
	public function testAProfileVisitedEveryTwoYearsSpansTheYearsAfter(): void {
		$rows = (new SupervisionNextVisits())->forProfile(objects: 206, visitsPerYear: 0.5, today: new DateTimeImmutable('2026-10-15'));

		$this->assertSame(expected: [['count' => 17, 'years' => [2026]], ['count' => 189, 'years' => [2027, 2028]]], actual: $rows);
	}//end testAProfileVisitedEveryTwoYearsSpansTheYearsAfter()

	/**
	 * In December no month of this year is left, so every visit falls next year.
	 *
	 * @return void
	 */
	public function testInDecemberEveryVisitFallsNextYear(): void {
		$rows = (new SupervisionNextVisits())->forProfile(objects: 120, visitsPerYear: 1.0, today: new DateTimeImmutable('2026-12-10'));

		$this->assertSame(expected: [['count' => 120, 'years' => [2027]]], actual: $rows);
	}//end testInDecemberEveryVisitFallsNextYear()

	/**
	 * Without objects or visits nothing comes up.
	 *
	 * @return void
	 */
	public function testNothingComesUpWithoutObjectsOrVisits(): void {
		$next = new SupervisionNextVisits();

		$this->assertSame(expected: [], actual: $next->forProfile(objects: 0, visitsPerYear: 2.0, today: new DateTimeImmutable('2026-10-15')));
		$this->assertSame(expected: [], actual: $next->forProfile(objects: 10, visitsPerYear: 0.0, today: new DateTimeImmutable('2026-10-15')));
	}//end testNothingComesUpWithoutObjectsOrVisits()

	/**
	 * The rows read as the board's cell: months by name, years joined as a list.
	 *
	 * @return void
	 */
	public function testTheRowsReadAsTheBoardsCell(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $params=[]): string => vsprintf(str_replace('%1$s and %2$s', '%1$s en %2$s', $text), (array)$params)
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		$words = new SupervisionNextVisitWords(l10n: $l10n, words: new BillingWords(l10n: $l10n));

		$this->assertSame(
			expected: '6 in november, 5 in december',
			actual: $words->line(visits: [['count' => 6, 'month' => '2026-11'], ['count' => 5, 'month' => '2026-12']])
		);
		$this->assertSame(
			expected: '17 in 2026, 189 in 2027 en 2028',
			actual: $words->line(visits: [['count' => 17, 'years' => [2026]], ['count' => 189, 'years' => [2027, 2028]]])
		);
		$this->assertSame(
			expected: [['profile' => 'low', 'nextVisits' => [], 'nextInspections' => '']],
			actual: $words->addTo(rows: [['profile' => 'low', 'nextVisits' => []]])
		);
	}//end testTheRowsReadAsTheBoardsCell()

	/**
	 * A stored visit that is no row is left out of the cell; the others still read.
	 *
	 * @return void
	 */
	public function testAVisitThatIsNoRowIsLeftOut(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, $params=[]): string => vsprintf($text, (array)$params));
		$l10n->method('getLanguageCode')->willReturn('nl');
		$l10n->method('getLocaleCode')->willReturn('nl_NL');
		$words = new SupervisionNextVisitWords(l10n: $l10n, words: new BillingWords(l10n: $l10n));

		$this->assertSame(
			expected: '6 in november',
			actual: $words->line(visits: ['2026-10', ['count' => 6, 'month' => '2026-11'], null])
		);
	}//end testAVisitThatIsNoRowIsLeftOut()
}//end class
