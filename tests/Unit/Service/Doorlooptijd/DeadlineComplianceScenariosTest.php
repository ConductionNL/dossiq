<?php

/**
 * Deadline compliance scenarios of the lead time spec, with the spec's own numbers.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Doorlooptijd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Doorlooptijd;

use DateTimeImmutable;
use OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Scenario tests for the on-time percentage and the overdue rows.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator::class)]
class DeadlineComplianceScenariosTest extends TestCase {

	/**
	 * An enriched case that ended a day or so ago against a deadline.
	 *
	 * @param boolean $onTime Whether it ended on or before its deadline.
	 * @param boolean $noSla  Whether the case type has no deadline at all.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function closed(bool $onTime, bool $noSla=false): array {
		$end = (new DateTimeImmutable('-10 days'))->format('Y-m-d');
		$deadline = (new DateTimeImmutable('-11 days'))->format('Y-m-d');
		if ($onTime === true) {
			$deadline = (new DateTimeImmutable('-9 days'))->format('Y-m-d');
		}

		if ($noSla === true) {
			$deadline = null;
		}

		return [
			'_isOpen'        => false,
			'_startDate'     => null,
			'_endDate'       => $end,
			'_deadline'      => $deadline,
			'_daysRemaining' => null,
		];
	}//end closed()

	/**
	 * 82 of 100 completed cases within their deadline read as 82 percent.
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 *
	 * @return void
	 */
	public function testEightyTwoOfAHundredClosedCasesReadAsEightyTwoPercent(): void {
		$cases = [];
		for ($i = 0; $i < 82; $i++) {
			$cases[] = $this->closed(onTime: true);
		}

		for ($i = 0; $i < 18; $i++) {
			$cases[] = $this->closed(onTime: false);
		}

		$kpi = (new DeadlineComplianceCalculator())->computeKpi($cases, 5);

		self::assertSame(82, $kpi['onTimePercent']);
	}//end testEightyTwoOfAHundredClosedCasesReadAsEightyTwoPercent()

	/**
	 * A case whose type has no deadline is left out of the percentage.
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 *
	 * @return void
	 */
	public function testCasesWithoutASlaTargetDoNotCountTowardsTheRate(): void {
		$cases = [
			$this->closed(onTime: true),
			$this->closed(onTime: true),
			$this->closed(onTime: true),
			$this->closed(onTime: true),
			$this->closed(onTime: false),
		];
		for ($i = 0; $i < 5; $i++) {
			$cases[] = $this->closed(onTime: false, noSla: true);
		}

		$kpi = (new DeadlineComplianceCalculator())->computeKpi($cases, 5);

		self::assertSame(80, $kpi['onTimePercent']);
	}//end testCasesWithoutASlaTargetDoNotCountTowardsTheRate()

	/**
	 * An open case past its deadline is overdue, with the days remaining negative.
	 *
	 * @spec openspec/specs/doorlooptijd-dashboard/spec.md
	 *
	 * @return void
	 */
	public function testAnOpenCaseThreeDaysPastItsDeadlineIsOverdueWithNegativeDays(): void {
		$case = [
			'id'             => 7,
			'_isOpen'        => true,
			'_startDate'     => null,
			'_endDate'       => null,
			'_deadline'      => (new DateTimeImmutable('-3 days'))->format('Y-m-d'),
			'_daysRemaining' => -3,
		];

		$calculator = new DeadlineComplianceCalculator();
		$rows = $calculator->buildCaseList([$case], 5);

		self::assertSame(-3, $rows[0]['daysRemaining']);
		self::assertSame('overdue', $rows[0]['ragStatus']);
		self::assertSame(1, $calculator->computeKpi([$case], 5)['overdue']);
	}//end testAnOpenCaseThreeDaysPastItsDeadlineIsOverdueWithNegativeDays()
}//end class
