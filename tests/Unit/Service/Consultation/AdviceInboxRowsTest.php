<?php

/**
 * Dossiq AdviceInboxRowsTest.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\AdviceInboxRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The inbox rows of an advisory body: searched, filtered, sorted and paged.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-consulted-departments-must-have-a-dedicated-inbox-view
 */
#[CoversClass(AdviceInboxRows::class)]
class AdviceInboxRowsTest extends TestCase {

	/**
	 * One inbox row.
	 *
	 * @param string $id      The consultation id.
	 * @param string $subject The subject.
	 * @param string $status  The status.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $id, string $subject, string $status): array {
		return [
			'id' => $id,
			'parentCase' => 'case-' . $id,
			'deadline' => '2026-01-0' . $id,
			'consultationNumber' => 'N' . $id,
			'subject' => $subject,
			'applicant' => 'Applicant',
			'adviceAuthority' => 'Authority',
			'status' => $status,
			'priority' => 'normal',
		];
	}//end row()

	/**
	 * The three rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		return [
			$this->row(id: '1', subject: 'Roof', status: 'open'),
			$this->row(id: '2', subject: 'Garden', status: 'done'),
			$this->row(id: '3', subject: 'Fence', status: 'open'),
		];
	}//end rows()

	/**
	 * Search is case-insensitive over the text fields, status is exact.
	 *
	 * @return void
	 */
	public function testFilteredRows(): void {
		$inbox = new AdviceInboxRows();
		$this->assertCount(expectedCount: 3, haystack: $inbox->filteredRows(rows: $this->rows(), query: []));
		$this->assertCount(expectedCount: 1, haystack: $inbox->filteredRows(rows: $this->rows(), query: ['search' => '  gARden ']));
		$this->assertCount(expectedCount: 2, haystack: $inbox->filteredRows(rows: $this->rows(), query: ['status' => 'open']));
		$this->assertCount(expectedCount: 0, haystack: $inbox->filteredRows(rows: $this->rows(), query: ['status' => 'open', 'search' => 'garden']));
	}//end testFilteredRows()

	/**
	 * A sortable field sorts, descending reverses, an unknown field keeps the order.
	 *
	 * @return void
	 */
	public function testSortedRows(): void {
		$inbox = new AdviceInboxRows();
		$ids   = static fn (array $rows): array => array_column($rows, 'id');

		$this->assertSame(expected: ['3', '2', '1'], actual: $ids($inbox->sortedRows(rows: $this->rows(), query: ['orderField' => 'subject'])));
		$desc = $inbox->sortedRows(rows: $this->rows(), query: ['orderField' => 'subject', 'orderDirection' => 'DESC']);
		$this->assertSame(expected: ['1', '2', '3'], actual: $ids($desc));
		$this->assertSame(expected: ['1', '2', '3'], actual: $ids($inbox->sortedRows(rows: $this->rows(), query: ['orderField' => 'password'])));
		$this->assertSame(expected: ['3', '2', '1'], actual: $ids($inbox->sortedRows(rows: $this->rows(), query: ['orderDirection' => 'desc'])));
	}//end testSortedRows()

	/**
	 * Paging clamps limit and page, and puts the ids on the results.
	 *
	 * @return void
	 */
	public function testPageOf(): void {
		$inbox = new AdviceInboxRows();

		$first = $inbox->pageOf(rows: $this->rows(), query: ['limit' => 2, 'page' => 1]);
		$this->assertSame(expected: 3, actual: $first['total']);
		$this->assertSame(expected: 2, actual: $first['pages']);
		$this->assertCount(expectedCount: 2, haystack: $first['results']);
		$this->assertSame(expected: 'case-1', actual: $first['results'][0]['id']);
		$this->assertSame(expected: '1', actual: $first['results'][0]['consultationId']);
		$this->assertSame(expected: '2026-01-01', actual: $first['results'][0]['latestResponseDate']);

		$last = $inbox->pageOf(rows: $this->rows(), query: ['limit' => 2, 'page' => 99]);
		$this->assertSame(expected: 2, actual: $last['page']);
		$this->assertCount(expectedCount: 1, haystack: $last['results']);

		$one = $inbox->pageOf(rows: $this->rows(), query: ['limit' => 0, 'page' => -4]);
		$this->assertSame(expected: 3, actual: $one['pages']);
		$this->assertSame(expected: 1, actual: $one['page']);

		$empty = $inbox->pageOf(rows: [], query: []);
		$this->assertSame(expected: ['results' => [], 'total' => 0, 'page' => 1, 'pages' => 1], actual: $empty);
	}//end testPageOf()
}//end class
