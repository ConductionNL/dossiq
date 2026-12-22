<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Filtering, sorting and paging of the advice inbox rows.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\AdviceInboxRows;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Consultation\AdviceInboxRows
 */
class AdviceInboxRowsTest extends TestCase {

	/**
	 * A row.
	 *
	 * @param string $number  The consultation number.
	 * @param string $subject The subject.
	 * @param string $status  The status.
	 *
	 * @return array<string, string> The row.
	 */
	private function row(string $number, string $subject, string $status): array {
		return [
			'id' => 'cons-' . $number,
			'parentCase' => 'case-' . $number,
			'deadline' => '2026-12-31',
			'consultationNumber' => $number,
			'subject' => $subject,
			'applicant' => 'Jansen',
			'adviceAuthority' => 'Brandweer',
			'status' => $status,
			'priority' => 'normal',
		];
	}//end row()

	/**
	 * The three rows used throughout.
	 *
	 * @return array<int, array<string, string>> The rows.
	 */
	private function rows(): array {
		return [
			$this->row('B2', 'Dakkapel', 'open'),
			$this->row('A1', 'Uitbouw', 'closed'),
			$this->row('C3', 'Schuur', 'open'),
		];
	}//end rows()

	/**
	 * The search is case-insensitive over the row's text and the status is exact.
	 *
	 * @return void
	 */
	public function testFilteredRows(): void {
		$subject = new AdviceInboxRows();

		$this->assertCount(3, $subject->filteredRows($this->rows(), []));
		$this->assertSame(['B2'], array_column($subject->filteredRows($this->rows(), ['search' => ' DAKKAP ']), 'consultationNumber'));
		$this->assertSame(['B2', 'C3'], array_column($subject->filteredRows($this->rows(), ['status' => 'open']), 'consultationNumber'));
		$this->assertSame([], $subject->filteredRows($this->rows(), ['status' => 'open', 'search' => 'uitbouw']));
	}//end testFilteredRows()

	/**
	 * Sorting follows a sortable field, ignores others and reverses on desc.
	 *
	 * @return void
	 */
	public function testSortedRows(): void {
		$subject = new AdviceInboxRows();
		$numbers = static fn (array $rows): array => array_column($rows, 'consultationNumber');

		$this->assertSame(['A1', 'B2', 'C3'], $numbers($subject->sortedRows($this->rows(), ['orderField' => 'consultationNumber'])));
		$this->assertSame(['C3', 'B2', 'A1'], $numbers($subject->sortedRows($this->rows(), ['orderField' => 'consultationNumber', 'orderDirection' => 'DESC'])));
		$this->assertSame(['B2', 'A1', 'C3'], $numbers($subject->sortedRows($this->rows(), ['orderField' => 'id'])));
		$this->assertSame(['C3', 'A1', 'B2'], $numbers($subject->sortedRows($this->rows(), ['orderField' => 'nope', 'orderDirection' => 'desc'])));
	}//end testSortedRows()

	/**
	 * Paging clamps the page and limit and maps the rows to results.
	 *
	 * @return void
	 */
	public function testPageOf(): void {
		$subject = new AdviceInboxRows();

		$page = $subject->pageOf($this->rows(), ['limit' => 2, 'page' => 2]);
		$this->assertSame(3, $page['total']);
		$this->assertSame(2, $page['pages']);
		$this->assertSame(2, $page['page']);
		$this->assertCount(1, $page['results']);
		$this->assertSame('case-C3', $page['results'][0]['id']);
		$this->assertSame('cons-C3', $page['results'][0]['consultationId']);
		$this->assertSame('2026-12-31', $page['results'][0]['latestResponseDate']);

		$clamped = $subject->pageOf($this->rows(), ['limit' => 0, 'page' => 99]);
		$this->assertSame(3, $clamped['pages']);
		$this->assertSame(3, $clamped['page']);
		$empty = $subject->pageOf([], []);
		$this->assertSame(1, $empty['pages']);
		$this->assertSame(0, $empty['total']);
	}//end testPageOf()
}//end class
