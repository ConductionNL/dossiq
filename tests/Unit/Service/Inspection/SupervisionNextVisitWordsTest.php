<?php

/**
 * The next-visit words turn a supervision row's coming visits into one readable line.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Inspection;

use OCA\Dossiq\Service\Inspection\SupervisionNextVisitWords;
use OCA\Dossiq\Service\Tenant\BillingWords;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

class SupervisionNextVisitWordsTest extends TestCase {

	private function words(): SupervisionNextVisitWords {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$billing = $this->createMock(BillingWords::class);
		$billing->method('monthName')->willReturnCallback(static fn (string $month): string => 'month ' . $month);
		$billing->method('listOf')->willReturnCallback(static fn (array $names): string => implode(' & ', $names));

		return new SupervisionNextVisitWords($l10n, $billing);
	}

	public function testAMonthVisitIsNamedByItsMonthAndCount(): void {
		$this->assertSame('2 in month 2027-03', $this->words()->line([['count' => 2, 'month' => '2027-03']]));
	}

	public function testAYearVisitListsItsYears(): void {
		$this->assertSame('1 in 2027 & 2028', $this->words()->line([['count' => 1, 'years' => [2027, 2028]]]));
	}

	public function testSeveralVisitsAreJoinedAndNonRowsAreSkipped(): void {
		$line = $this->words()->line([['count' => 2, 'month' => '2027-03'], 'junk', ['count' => 1, 'years' => [2028]]]);

		$this->assertSame('2 in month 2027-03, 1 in 2028', $line);
	}

	public function testNoVisitsGiveAnEmptyLine(): void {
		$this->assertSame('', $this->words()->line([]));
	}

	public function testEveryRowGetsItsLineWhileKeepingItsOwnFields(): void {
		$rows = $this->words()->addTo([
			['id' => 'a', 'nextVisits' => [['count' => 3, 'month' => '2027-01']]],
			['id' => 'b'],
		]);

		$this->assertSame('3 in month 2027-01', $rows[0]['nextInspections']);
		$this->assertSame('a', $rows[0]['id']);
		$this->assertSame('', $rows[1]['nextInspections']);
	}
}
