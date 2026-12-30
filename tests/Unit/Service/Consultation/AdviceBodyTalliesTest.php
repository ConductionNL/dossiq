<?php

/**
 * The response-time tally of the advisory bodies.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Consultation\AdviceBodyTallies;
use OCA\Dossiq\Service\Term\DayCount;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Consultation\AdviceBodyTallies::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
class AdviceBodyTalliesTest extends TestCase {

	/**
	 * Build one advice request.
	 *
	 * @param string $body     The advisory body.
	 * @param string $created  The creation day.
	 * @param string $closed   The closing day.
	 * @param string $deadline The latest response day.
	 *
	 * @return array<string, string> The request.
	 */
	private function request(string $body, string $created, string $closed, string $deadline = ''): array {
		return [
			'adviceAuthority' => $body,
			'createdAt' => ($created === '' ? '' : $created . 'T08:00:00+00:00'),
			'closedAt' => ($closed === '' ? '' : $closed . 'T09:00:00+00:00'),
			'latestResponseDate' => $deadline,
		];
	}//end request()

	/**
	 * Requests closed by today are tallied per body, on time or late.
	 *
	 * @return void
	 */
	public function testTalliesCountDaysAndOnTimePerBody(): void {
		$days = (new DayCount())->between(from: new \DateTimeImmutable('2026-12-01'), to: new \DateTimeImmutable('2026-12-05'));
		$tallies = (new AdviceBodyTallies())->tallies(
			recent: [
				$this->request(body: 'Brandweer', created: '2026-12-01', closed: '2026-12-05', deadline: '2026-12-10'),
				$this->request(body: 'Brandweer', created: '2026-12-01', closed: '2026-12-05', deadline: '2026-12-04'),
				$this->request(body: 'Gemeente', created: '2026-12-01', closed: '2026-12-05', deadline: '2026-12-05'),
				$this->request(body: ' Monumenten ', created: '2026-12-01', closed: '2026-12-05'),
			],
			today: '2026-12-20'
		);

		$this->assertSame(['days' => 2 * $days, 'count' => 2, 'onTime' => 1], $tallies['Brandweer']);
		$this->assertSame(['days' => $days, 'count' => 1, 'onTime' => 1], $tallies['Monumenten']);
		$this->assertSame(1, $tallies['Gemeente']['onTime']);
	}//end testTalliesCountDaysAndOnTimePerBody()

	/**
	 * A request without a body, a day, or closed after today is left out.
	 *
	 * @return void
	 */
	public function testUnfinishedOrFutureRequestsAreSkipped(): void {
		$tallies = (new AdviceBodyTallies())->tallies(
			recent: [
				$this->request(body: '', created: '2026-12-01', closed: '2026-12-05'),
				$this->request(body: 'A', created: '', closed: '2026-12-05'),
				$this->request(body: 'B', created: '2026-12-01', closed: ''),
				$this->request(body: 'C', created: '2026-12-01', closed: '2026-12-21'),
			],
			today: '2026-12-20'
		);

		$this->assertSame([], $tallies);
	}//end testUnfinishedOrFutureRequestsAreSkipped()

	/**
	 * A row gets the average response time and the on-time share.
	 *
	 * @return void
	 */
	public function testWithTallyAddsAverageAndOnTimeShare(): void {
		$row = (new AdviceBodyTallies())->withTally(row: ['lateShare' => 0.25], tally: ['days' => 7, 'count' => 2, 'onTime' => 1]);

		$this->assertSame(2, $row['answered']);
		$this->assertSame(3.5, $row['averageDays']);
		$this->assertSame(50, $row['onTimePercent']);
		$this->assertSame(25, $row['lateSharePercent']);
	}//end testWithTallyAddsAverageAndOnTimeShare()

	/**
	 * A body with nothing closed keeps empty figures.
	 *
	 * @return void
	 */
	public function testWithTallyWithoutClosedRequestsKeepsNulls(): void {
		$row = (new AdviceBodyTallies())->withTally(row: ['lateShare' => 0.0], tally: null);

		$this->assertSame(0, $row['answered']);
		$this->assertNull($row['averageDays']);
		$this->assertNull($row['onTimePercent']);
	}//end testWithTallyWithoutClosedRequestsKeepsNulls()
}//end class
