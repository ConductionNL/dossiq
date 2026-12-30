<?php

/**
 * QueueOrdering Unit Tests
 *
 * The personal queue's order: every item is scored without a reference date
 * and under the admin profile, the most pressing comes first, and two items
 * of equal pressure keep a fixed order by their id.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/werkvoorraad-intelligent-queue/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Queue;

use DateTimeImmutable;
use OCA\Dossiq\Service\Queue\QueueItem;
use OCA\Dossiq\Service\Queue\QueueOrdering;
use OCA\Dossiq\Service\Queue\UrgencyProfile;
use OCA\Dossiq\Service\WorkQueueService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for QueueOrdering.
 */
#[CoversClass(\OCA\Dossiq\Service\Queue\QueueOrdering::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\QueueItem::class)]
#[UsesClass(\OCA\Dossiq\Service\Queue\UrgencyProfile::class)]
final class QueueOrderingTest extends TestCase {

	/**
	 * The scorer the ordering asks.
	 *
	 * @var WorkQueueService&MockObject
	 */
	private $scorer;

	/**
	 * The admin profile the scorer answers.
	 *
	 * @var UrgencyProfile
	 */
	private UrgencyProfile $profile;

	/**
	 * The moment the queue is read.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $now;

	/**
	 * Build the subject's collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->scorer = $this->createMock(originalClassName: WorkQueueService::class);
		$this->profile = new UrgencyProfile();
		$this->now = new DateTimeImmutable('2026-12-30T12:00:00+00:00');
		$this->scorer->method('adminProfile')->willReturn($this->profile);
	}//end setUp()

	/**
	 * A queue item for one subject, with the given priority.
	 *
	 * @param string $subjectId The case id.
	 * @param string $priority The priority.
	 * @param string|null $dueAt The deadline.
	 *
	 * @return QueueItem
	 */
	private function item(string $subjectId, string $priority = 'normal', ?string $dueAt = null): QueueItem {
		return new QueueItem(
			fields: [
				'source' => 'case',
				'subjectType' => 'case',
				'subjectId' => $subjectId,
				'title' => 'Case ' . $subjectId,
				'priority' => $priority,
				'dueAt' => $dueAt,
			]
		);
	}//end item()

	/**
	 * One item is scored on its deadline and priority, without a reference date, under the admin profile.
	 *
	 * @return void
	 */
	public function testAnItemIsScoredWithoutAReferenceDateUnderTheAdminProfile(): void {
		$this->scorer->expects($this->once())
			->method('scoreItem')
			->with('2026-12-31', 'high', null, $this->now, $this->profile)
			->willReturn(['score' => 7.5, 'level' => 'warning']);

		$verdict = (new QueueOrdering(scorer: $this->scorer))->score(
			item: $this->item(subjectId: 'a', priority: 'high', dueAt: '2026-12-31'),
			now: $this->now
		);

		$this->assertSame(expected: ['score' => 7.5, 'level' => 'warning'], actual: $verdict);
	}//end testAnItemIsScoredWithoutAReferenceDateUnderTheAdminProfile()

	/**
	 * A profile handed in is used instead of asking for the admin profile.
	 *
	 * @return void
	 */
	public function testAProfileHandedInIsUsed(): void {
		$own = new UrgencyProfile(criticalDays: 1, warningDays: 2);

		$scorer = $this->createMock(originalClassName: WorkQueueService::class);
		$scorer->expects($this->never())->method('adminProfile');
		$scorer->expects($this->once())
			->method('scoreItem')
			->with(null, 'normal', null, $this->now, $own)
			->willReturn(['score' => 1.0]);

		$verdict = (new QueueOrdering(scorer: $scorer))->score(item: $this->item(subjectId: 'a'), now: $this->now, profile: $own);

		$this->assertSame(expected: ['score' => 1.0], actual: $verdict);
	}//end testAProfileHandedInIsUsed()

	/**
	 * The most pressing item comes first and carries its verdict beside its own fields.
	 *
	 * @return void
	 */
	public function testTheMostPressingItemComesFirst(): void {
		$scores = ['case:case:low' => 1.0, 'case:case:high' => 9.0, 'case:case:mid' => 5.0];
		$this->scorer->method('scoreItem')->willReturnCallback(
			fn (?string $deadline, string $priority): array => ['score' => $scores[$priority]]
		);

		$items = [
			$this->item(subjectId: 'low', priority: 'case:case:low'),
			$this->item(subjectId: 'high', priority: 'case:case:high'),
			$this->item(subjectId: 'mid', priority: 'case:case:mid'),
		];

		$ordered = (new QueueOrdering(scorer: $this->scorer))->order(items: $items, now: $this->now);

		$this->assertSame(
			expected: ['case:case:high', 'case:case:mid', 'case:case:low'],
			actual: array_column(array: $ordered, column_key: 'id')
		);
		$this->assertSame(expected: [9.0, 5.0, 1.0], actual: array_column(array: $ordered, column_key: 'score'));
		$this->assertSame(expected: 'Case high', actual: $ordered[0]['title']);
	}//end testTheMostPressingItemComesFirst()

	/**
	 * Items of equal pressure keep a fixed order by id, whatever order they arrive in.
	 *
	 * @return void
	 */
	public function testEqualPressureFallsBackToTheIdSoTheOrderIsStable(): void {
		$this->scorer->method('scoreItem')->willReturn(['score' => 3.0]);
		$ordering = new QueueOrdering(scorer: $this->scorer);

		$forward = $ordering->order(
			items: [$this->item(subjectId: 'b'), $this->item(subjectId: 'a'), $this->item(subjectId: 'c')],
			now: $this->now
		);
		$backward = $ordering->order(
			items: [$this->item(subjectId: 'c'), $this->item(subjectId: 'a'), $this->item(subjectId: 'b')],
			now: $this->now
		);

		$expected = ['case:case:a', 'case:case:b', 'case:case:c'];
		$this->assertSame(expected: $expected, actual: array_column(array: $forward, column_key: 'id'));
		$this->assertSame(expected: $expected, actual: array_column(array: $backward, column_key: 'id'));
	}//end testEqualPressureFallsBackToTheIdSoTheOrderIsStable()

	/**
	 * An empty queue stays empty.
	 *
	 * @return void
	 */
	public function testAnEmptyQueueStaysEmpty(): void {
		$this->assertSame(
			expected: [],
			actual: (new QueueOrdering(scorer: $this->scorer))->order(items: [], now: $this->now)
		);
	}//end testAnEmptyQueueStaysEmpty()
}//end class
