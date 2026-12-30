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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the per-employee complaint counts.
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */
#[CoversClass(\OCA\Dossiq\Service\Complaint\EmployeeComplaintCounts::class)]
class EmployeeComplaintCountsTest extends TestCase {

	/**
	 * The instance secret the tests key with.
	 */
	private const SECRET = 'instance-secret-of-this-test';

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
		$signals = (new EmployeeComplaintCounts(secret: self::SECRET))->signals(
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
		$this->assertSame(expected: EmployeeComplaintCounts::pseudonymOf(employee: 'j.jansen', secret: self::SECRET), actual: $signals[0]['pseudonym']);
		$this->assertMatchesRegularExpression(pattern: '/^M-[0-9A-F]{6}$/', string: $signals[0]['pseudonym']);
		$this->assertStringNotContainsString(needle: 'jansen', haystack: strtolower((string)json_encode($signals)));
	}//end testThreeComplaintsInSixMonthsRaiseASignal()

	/**
	 * A complaint older than six months does not count, so two recent ones stay below the threshold.
	 *
	 * @return void
	 */
	public function testAComplaintBeforeTheWindowDoesNotCount(): void {
		$signals = (new EmployeeComplaintCounts(secret: self::SECRET))->signals(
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

		$signals = (new EmployeeComplaintCounts(secret: self::SECRET))->signals(cases: $cases, today: '2026-08-31');

		$this->assertSame(expected: [4, 3], actual: array_column($signals, 'count'));
		$this->assertSame(expected: EmployeeComplaintCounts::pseudonymOf(employee: 'b', secret: self::SECRET), actual: $signals[0]['pseudonym']);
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

		$signals = (new EmployeeComplaintCounts(secret: self::SECRET))->signals(cases: $cases, today: '2026-08-31');

		$this->assertSame(expected: 3, actual: $signals[0]['count']);
		$this->assertSame(expected: '2026-07-20', actual: $signals[0]['last']);
	}//end testAComplaintWithoutAStartDateCountsOnItsReceiptDay()

	/**
	 * The pseudonym is M- plus six hex characters of an HMAC of the lowercased reference keyed with the
	 * instance secret, not of a plain SHA-256 that anyone with the user list could recompute.
	 *
	 * @return void
	 */
	public function testThePseudonymIsKeyedWithTheInstanceSecret(): void {
		$hmac = hash_hmac('sha256', 'j.jansen', self::SECRET);
		$plain = hash('sha256', 'j.jansen');

		$pseudonym = EmployeeComplaintCounts::pseudonymOf(employee: 'J.Jansen', secret: self::SECRET);

		$this->assertSame(expected: 'M-'.strtoupper(substr($hmac, 0, 6)), actual: $pseudonym);
		$this->assertNotSame(expected: 'M-'.strtoupper(substr($plain, 0, 6)), actual: $pseudonym);
		$this->assertNotSame(
			expected: EmployeeComplaintCounts::pseudonymOf(employee: 'j.jansen', secret: self::SECRET),
			actual: EmployeeComplaintCounts::pseudonymOf(employee: 'j.jansen', secret: 'another-instance')
		);
		$this->assertSame(expected: $hmac, actual: EmployeeComplaintCounts::keyOf(employee: 'j.jansen', secret: self::SECRET));
		$this->assertSame(expected: $plain, actual: EmployeeComplaintCounts::legacyKeyOf(employee: 'J.JANSEN'));
	}//end testThePseudonymIsKeyedWithTheInstanceSecret()

	/**
	 * The same employee on two daily runs carries the same pseudonym and key; the signal keeps the old plain key to move stored counts.
	 *
	 * @return void
	 */
	public function testTheSameEmployeeKeepsItsPseudonymAcrossRuns(): void {
		$cases = [
			self::complaint(start: '2026-07-01', employee: 'j.jansen'),
			self::complaint(start: '2026-07-02', employee: 'j.jansen'),
			self::complaint(start: '2026-07-03', employee: 'j.jansen'),
		];
		$counts = (new EmployeeComplaintCounts())->keyedWith(secret: self::SECRET);

		$first = $counts->signals(cases: $cases, today: '2026-08-30');
		$second = $counts->signals(cases: $cases, today: '2026-08-31');

		$this->assertSame(expected: $first[0]['pseudonym'], actual: $second[0]['pseudonym']);
		$this->assertSame(expected: hash_hmac('sha256', 'j.jansen', self::SECRET), actual: $second[0]['key']);
		$this->assertSame(expected: hash('sha256', 'j.jansen'), actual: $second[0]['legacyKey']);
	}//end testTheSameEmployeeKeepsItsPseudonymAcrossRuns()
}//end class
