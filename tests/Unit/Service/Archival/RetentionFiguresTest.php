<?php

/**
 * Retention figures count the cases nominated for destruction or transfer per year and the ones overdue.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Archival;

use OCA\Dossiq\Service\Archival\RetentionFigures;
use PHPUnit\Framework\TestCase;

class RetentionFiguresTest extends TestCase {

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function cases(): array {
		return [
			['id' => 'c1', 'identifier' => 'Z-1', 'title' => ' One ', 'archiveNomination' => 'vernietigen', 'archiveActionDate' => '2026-09-01', 'archiveStatus' => 'nog_te_archiveren'],
			['id' => 'c2', 'identifier' => 'Z-2', 'title' => 'Two', 'archiveNomination' => 'blijvend_bewaren', 'archiveActionDate' => '2026-03-01T08:00:00Z', 'archiveStatus' => 'nog_te_archiveren'],
			['id' => 'c3', 'identifier' => 'Z-3', 'title' => 'Three', 'archiveNomination' => 'vernietigen', 'archiveActionDate' => '2027-01-15', 'archiveStatus' => 'gearchiveerd'],
			['@self' => ['id' => 'c4'], 'archiveNomination' => 'vernietigen', 'archiveActionDate' => '2026-01-10', 'archiveStatus' => 'gearchiveerd'],
			['id' => 'c5', 'archiveNomination' => 'onbekend', 'archiveActionDate' => '2026-05-01'],
			['id' => 'c6', 'archiveNomination' => 'vernietigen', 'archiveActionDate' => 'not a date'],
			['id' => 'c7', 'archiveNomination' => 'vernietigen'],
		];
	}

	public function testTheFiguresOfTheChosenYearCountNominationsAndOverdueCases(): void {
		$figures = (new RetentionFigures())->compute($this->cases(), 2026, '2026-06-01');

		$this->assertSame(2026, $figures['year']);
		$this->assertSame(2, $figures['toDestroy']);
		$this->assertSame(1, $figures['toTransfer']);
		$this->assertSame(1, $figures['overdue']);
	}

	public function testTheYearRowsAreSortedAndCountEveryUsableCase(): void {
		$figures = (new RetentionFigures())->compute($this->cases(), 2026, '2026-06-01');

		$this->assertSame(
			[
				['year' => 2026, 'toDestroy' => 2, 'toTransfer' => 1, 'total' => 3],
				['year' => 2027, 'toDestroy' => 1, 'toTransfer' => 0, 'total' => 1],
			],
			$figures['byYear']
		);
	}

	public function testTheCasesOfTheYearAreListedByActionDateWithTheirIdAndTrimmedTitle(): void {
		$figures = (new RetentionFigures())->compute($this->cases(), 2026, '2026-06-01');

		$this->assertSame(['c4', 'c2', 'c1'], array_column($figures['cases'], 'id'));
		$this->assertSame('One', $figures['cases'][2]['title']);
		$this->assertSame('2026-03-01', $figures['cases'][1]['archiveActionDate']);
		$this->assertSame('CaseDetail', $figures['cases'][0]['routeName']);
		$this->assertSame('c4', $figures['cases'][0]['routeId']);
	}

	public function testACaseActedOnTodayIsNotOverdue(): void {
		$figures = (new RetentionFigures())->compute($this->cases(), 2026, '2026-09-01');

		$this->assertSame(1, $figures['overdue']);
		$this->assertSame(0, (new RetentionFigures())->compute($this->cases(), 2026, '2026-03-01')['overdue']);
	}

	public function testNoCasesGiveEmptyFigures(): void {
		$this->assertSame(
			['year' => 2026, 'toDestroy' => 0, 'toTransfer' => 0, 'overdue' => 0, 'byYear' => [], 'cases' => []],
			(new RetentionFigures())->compute([], 2026, '2026-06-01')
		);
	}
}
