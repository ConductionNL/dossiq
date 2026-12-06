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
use OCA\Dossiq\Service\Inspection\SupervisionPlanWords;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The plan page's header line names the chosen year's plan and how current it is.
 *
 * @spec openspec/changes/archive/2026-12-06-supervision-plan-page/tasks.md#task-4
 */
class SupervisionPlanWordsTest extends TestCase {

	/**
	 * The line writer, in Dutch.
	 *
	 * @return SupervisionPlanWords The writer.
	 */
	private function line(): SupervisionPlanWords {
		$dutch = [
			'%1$s and %2$s' => '%1$s en %2$s',
			'as of %s'      => 'stand van %s',
		];
		$l10n  = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $params=[]): string => vsprintf(($dutch[$text] ?? $text), (array)$params)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count, array $params=[]): string {
				$text = 'Jaarplan voor toezicht: %n inspecties over %s';
				if ($count === 1) {
					$text = 'Jaarplan voor toezicht: %n inspectie over %s';
				}

				return vsprintf(str_replace('%n', (string)$count, $text), $params);
			}
		);
		$l10n->method('getLanguageCode')->willReturn('nl');
		$l10n->method('getLocaleCode')->willReturn('nl_NL');

		return new SupervisionPlanWords(l10n: $l10n);
	}//end line()

	/**
	 * The figures of a plan with three categories.
	 *
	 * @param int $year The plan's year.
	 *
	 * @return array<string, mixed> The figures.
	 */
	private static function figures(int $year): array {
		return [
			'year'       => $year,
			'scheduled'  => 150,
			'categories' => [['name' => 'Horeca'], ['name' => 'Bouw'], ['name' => 'Milieu']],
		];
	}//end figures()

	/**
	 * The running year's plan is read as of this month, as the board writes it.
	 *
	 * @return void
	 */
	public function testTheRunningYearIsReadAsOfThisMonth(): void {
		$this->assertSame(
			expected: 'Jaarplan voor toezicht: 150 inspecties over horeca, bouw en milieu · stand van oktober 2026',
			actual: $this->line()->lineOf(figures: self::figures(year: 2026), today: new DateTimeImmutable('2026-10-14'))
		);
	}//end testTheRunningYearIsReadAsOfThisMonth()

	/**
	 * A past year stands at its December, a coming year has no "as of".
	 *
	 * @return void
	 */
	public function testAPastYearStandsAtItsDecemberAndAComingOneHasNone(): void {
		$today = new DateTimeImmutable('2026-10-14');

		$this->assertStringEndsWith(suffix: ' · stand van december 2025', string: $this->line()->lineOf(figures: self::figures(year: 2025), today: $today));
		$this->assertSame(
			expected: 'Jaarplan voor toezicht: 150 inspecties over horeca, bouw en milieu',
			actual: $this->line()->lineOf(figures: self::figures(year: 2027), today: $today)
		);
	}//end testAPastYearStandsAtItsDecemberAndAComingOneHasNone()

	/**
	 * The answer gains the line and each risk profile's next inspections.
	 *
	 * @return void
	 */
	public function testTheFiguresGainTheLineAndTheNextInspections(): void {
		$figures = self::figures(year: 2026) + ['riskProfiles' => [['profile' => 'high', 'nextVisits' => [['count' => 6, 'month' => '2026-11']]]]];

		$worded = $this->line()->wordFigures(figures: $figures, today: new DateTimeImmutable('2026-10-14'));

		$this->assertStringEndsWith(suffix: 'stand van oktober 2026', string: $worded['description']);
		$this->assertSame(expected: '6 in november', actual: $worded['riskProfiles'][0]['nextInspections']);
	}//end testTheFiguresGainTheLineAndTheNextInspections()

	/**
	 * A plan without categories has no line, so the page keeps its own description.
	 *
	 * @return void
	 */
	public function testAPlanWithoutCategoriesHasNoLine(): void {
		$empty = ['year' => 2026, 'scheduled' => 0, 'categories' => []];

		$this->assertSame(expected: '', actual: $this->line()->lineOf(figures: $empty, today: new DateTimeImmutable('2026-10-14')));
	}//end testAPlanWithoutCategoriesHasNoLine()
}//end class
