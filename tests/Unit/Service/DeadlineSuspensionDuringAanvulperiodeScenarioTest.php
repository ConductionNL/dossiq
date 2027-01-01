<?php

/**
 * The vth-module scenario "Deadline suspension during aanvulperiode".
 *
 * A case with an 8-week term from 2026-03-01 (end 2026-04-26) is paused for a
 * 28-day aanvulverzoek on 2026-03-10; the aanvulling arrives on 2026-03-25.
 * Fifteen days were used, so the term ends 2026-05-11.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\DeadlinePauseService;
use OCA\Dossiq\Service\TermService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Resuming a paused term gives back only the pause days not used.
 */
#[CoversClass(DeadlinePauseService::class)]
#[UsesClass(\OCA\Dossiq\Service\Term\DayCount::class)]
class DeadlineSuspensionDuringAanvulperiodeScenarioTest extends TestCase {

	/**
	 * What the store was told to write on the instance.
	 *
	 * @var array<string, mixed>
	 */
	private array $patch = [];

	/**
	 * The event the store was asked to record on the term's timeline.
	 *
	 * @var array<string, mixed>
	 */
	private array $event = [];

	/**
	 * The 15 days the case stood still are added to the deadline, the rest of the pause is given back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-deadline-suspension-during-aanvulperiode
	 */
	public function testTheDeadlineMovesByTheFifteenDaysTheCaseWasSuspended(): void {
		$this->resume(received: '2026-03-25');

		self::assertSame(expected: '2026-05-11', actual: $this->patch['endDateCurrent']);
		self::assertSame(expected: 'lopend', actual: $this->patch['status']);
		self::assertSame(expected: 'hervat', actual: $this->event['type']);
		self::assertSame(expected: -13, actual: $this->event['daysImpact']);
	}//end testTheDeadlineMovesByTheFifteenDaysTheCaseWasSuspended()

	/**
	 * An answer on the last pause day keeps the whole pause: nothing is given back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vth-module/spec.md#scenario-deadline-suspension-during-aanvulperiode
	 */
	public function testAnAnswerAfterTheWholePauseKeepsTheEndThePauseSet(): void {
		$this->resume(received: '2026-04-07');

		self::assertSame(expected: '2026-05-24', actual: $this->patch['endDateCurrent']);
	}//end testAnAnswerAfterTheWholePauseKeepsTheEndThePauseSet()

	/**
	 * Resume the paused case on a day and keep the patch it wrote.
	 *
	 * @param string $received The day the aanvulling arrived.
	 *
	 * @return void
	 */
	private function resume(string $received): void {
		$instance = [
			'id' => 't1',
			'status' => 'paused',
			'endDateCurrent' => '2026-05-24',
			'pauzeStartDatum' => '2026-03-10',
			'pauzeDuurDagen' => 28,
		];
		$store = $this->createMock(type: TermService::class);
		$store->method('getTermijnInstance')->willReturn($instance);
		$store->method('updateTermijnInstance')->willReturnCallback(
			function (string $id, array $patch): array {
				$this->patch = $patch;
				return ['id' => $id] + $patch;
			}
		);

		$store->method('recordEvent')->willReturnCallback(
			function (array $event): ?array {
				$this->event = $event;
				return null;
			}
		);

		(new DeadlinePauseService(termService: $store, timerService: null))->resumeAfterPauze(
			termInstanceId: 't1',
			aanvullingDatum: new DateTimeImmutable($received . 'T10:00:00')
		);
	}//end resume()
}//end class
