<?php

/**
 * EmployeeComplaintCounts tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Complaint
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Complaint;

use OCA\Dossiq\Service\Complaint\EmployeeComplaintCounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the per-employee complaint counts.
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */
#[CoversClass(\OCA\Dossiq\Service\Complaint\EmployeeComplaintCounts::class)]
class EmployeeComplaintCountsTest extends TestCase {

	/**
	 * A complaint case.
	 *
	 * @param string $start    The start date.
	 * @param string $employee The employee concerned; '' for none.
	 * @param string $category The category.
	 *
	 * @return array<string, mixed> The case.
	 */
	private static function complaint(string $start, string $employee, string $category = 'Bejegening'): array {
		$properties = [['name' => 'klachtCategorie', 'value' => $category]];
		if ($employee !== '') {
			$properties[] = ['name' => 'betrokkenMedewerker', 'value' => $employee];
		}

		return ['startDate' => $start, 'properties' => $properties];
	}//end complaint()

	/**
	 * Three complaints in six months about one employee raise one signal, with its count, categories and period.
	 *
	 * @return void
	 */
	public function testThreeComplaintsInSixMonthsRaiseASignal(): void {
		$signals = (new EmployeeComplaintCounts())->signals(
			cases: [
				self::complaint(start: '2026-03-01', employee: 'j.jansen', category: 'Doorlooptijd'),
				self::complaint(start: '2026-05-10', employee: 'J.Jansen'),
				self::complaint(start: '2026-08-31T09:00:00+02:00', employee: 'j.jansen'),
				self::complaint(start: '2026-06-01', employee: 'p.pietersen'),
				self::complaint(start: '2026-06-02', employee: ''),
			],
			today: '2026-08-31'
		);

		$this->assertCount(expectedCount: 1, haystack: $signals);
		$this->assertSame(expected: 3, actual: $signals[0]['count']);
		$this->assertSame(expected: ['Bejegening', 'Doorlooptijd'], actual: $signals[0]['categories']);
		$this->assertSame(expected: '2026-03-01', actual: $signals[0]['first']);
		$this->assertSame(expected: '2026-08-31', actual: $signals[0]['last']);
		$this->assertSame(expected: EmployeeComplaintCounts::pseudonymOf(employee: 'j.jansen'), actual: $signals[0]['pseudonym']);
		$this->assertMatchesRegularExpression(pattern: '/^M-[0-9A-F]{6}$/', string: $signals[0]['pseudonym']);
		$this->assertStringNotContainsString(needle: 'jansen', haystack: strtolower((string)json_encode($signals)));
	}//end testThreeComplaintsInSixMonthsRaiseASignal()

	/**
	 * A complaint older than six months does not count, so two recent ones stay below the threshold.
	 *
	 * @return void
	 */
	public function testAComplaintBeforeTheWindowDoesNotCount(): void {
		$signals = (new EmployeeComplaintCounts())->signals(
			cases: [
				self::complaint(start: '2026-02-27', employee: 'j.jansen'),
				self::complaint(start: '2026-05-10', employee: 'j.jansen'),
				self::complaint(start: '2026-08-01', employee: 'j.jansen'),
				self::complaint(start: '2026-09-01', employee: 'j.jansen'),
			],
			today: '2026-08-31'
		);

		$this->assertSame(expected: [], actual: $signals);
		$this->assertSame(expected: '2026-02-28', actual: (new EmployeeComplaintCounts())->windowStart(today: '2026-08-28'));
		$this->assertSame(expected: '2026-02-28', actual: (new EmployeeComplaintCounts())->windowStart(today: '2026-08-31'));
		$this->assertSame(expected: '2025-12-15', actual: (new EmployeeComplaintCounts())->windowStart(today: '2026-06-15'));
	}//end testAComplaintBeforeTheWindowDoesNotCount()

	/**
	 * The employee with the most complaints comes first.
	 *
	 * @return void
	 */
	public function testTheHighestCountComesFirst(): void {
		$cases = [];
		foreach (['a', 'b', 'b', 'a', 'b', 'a', 'b'] as $i => $employee) {
			$cases[] = self::complaint(start: '2026-08-0'.($i + 1), employee: $employee);
		}

		$signals = (new EmployeeComplaintCounts())->signals(cases: $cases, today: '2026-08-31');

		$this->assertSame(expected: [4, 3], actual: array_column($signals, 'count'));
		$this->assertSame(expected: EmployeeComplaintCounts::pseudonymOf(employee: 'b'), actual: $signals[0]['pseudonym']);
	}//end testTheHighestCountComesFirst()

	/**
	 * A complaint without a start date counts on the day it was received.
	 *
	 * @return void
	 */
	public function testAComplaintWithoutAStartDateCountsOnItsReceiptDay(): void {
		$cases = [
			self::complaint(start: '2026-07-01', employee: 'j.jansen'),
			self::complaint(start: '2026-07-02', employee: 'j.jansen'),
			['receivedAt' => '2026-07-20T10:00:00+02:00', 'properties' => [['name' => 'betrokkenMedewerker', 'value' => 'j.jansen']]],
		];

		$signals = (new EmployeeComplaintCounts())->signals(cases: $cases, today: '2026-08-31');

		$this->assertSame(expected: 3, actual: $signals[0]['count']);
		$this->assertSame(expected: '2026-07-20', actual: $signals[0]['last']);
	}//end testAComplaintWithoutAStartDateCountsOnItsReceiptDay()
}//end class
