<?php

/**
 * Unit tests for MandateDecisionPools: an open, unclaimed mandate decision is
 * offered to whoever holds its act today.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\MandateDecisionPools;
use OCA\Dossiq\Service\Task\EngineTaskPools;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Mandate\MandateDecisionPools
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */
class MandateDecisionPoolsTest extends TestCase {

	private EngineTaskPools&MockObject $pools;

	private DecidiqMandates&MockObject $mandates;

	/**
	 * Every offer made: [taskId, users, groups].
	 *
	 * @var array<int, array{0: string, 1: array<int, string>, 2: array<int, string>}>
	 */
	private array $offers = [];

	protected function setUp(): void {
		$this->pools    = $this->createMock(EngineTaskPools::class);
		$this->mandates = $this->createMock(DecidiqMandates::class);
		$this->pools->method('offerTo')->willReturnCallback(
			function (string $taskId, array $users, array $groups): bool {
				$this->offers[] = [$taskId, $users, $groups];
				return true;
			}
		);
	}//end setUp()

	/**
	 * An open decision as CaseMandates::escalate() opened it.
	 *
	 * @param string             $id       The task id.
	 * @param array<int, string> $users    Its candidate users.
	 * @param string             $assignee Who claimed it, or ''.
	 *
	 * @return array<string, mixed>
	 */
	private function decision(string $id, array $users, string $assignee=''): array {
		return [
			'id'              => $id,
			'assignee'        => $assignee,
			'candidateUsers'  => $users,
			'candidateGroups' => [],
			'metadata'        => ['dossiq' => ['mandate' => ['act' => 'M.3.1.3', 'amountCents' => 25000000]]],
		];
	}//end decision()

	/**
	 * Scenario: the head of department changes and the open decision follows.
	 *
	 * @return void
	 */
	public function testAnOpenDecisionIsOfferedToTodaysHolders(): void {
		$this->pools->method('openOfKind')->with('mandate-decision')->willReturn(
			[$this->decision(id: 'task-1', users: ['jan']), $this->decision(id: 'task-2', users: ['karin'])]
		);
		$this->mandates->expects($this->exactly(2))->method('holdersOf')->with('M.3.1.3', 25000000)
			->willReturn(['users' => ['karin'], 'groups' => []]);

		$moved = (new MandateDecisionPools($this->pools, $this->mandates))->refresh();

		self::assertSame(1, $moved, 'only the decision whose pool changed moves');
		self::assertSame([['task-1', ['karin'], []]], $this->offers);
	}//end testAnOpenDecisionIsOfferedToTodaysHolders()

	/**
	 * Scenario: a claimed decision stays with whoever claimed it, and a decision without an act is left alone.
	 *
	 * @return void
	 */
	public function testAClaimedDecisionStaysWithItsClaimer(): void {
		$bare = ['id' => 'task-3', 'assignee' => '', 'metadata' => []];
		$this->pools->method('openOfKind')->willReturn([$this->decision(id: 'task-1', users: ['jan'], assignee: 'jan'), $bare]);
		$this->mandates->expects($this->never())->method('holdersOf');

		self::assertSame(0, (new MandateDecisionPools($this->pools, $this->mandates))->refresh());
		self::assertSame([], $this->offers);
	}//end testAClaimedDecisionStaysWithItsClaimer()

	/**
	 * Scenario: decidiq cannot answer, so the decision keeps its pool; an engine that cannot list answers null.
	 *
	 * @return void
	 */
	public function testNotKnowingTheHoldersKeepsThePool(): void {
		$this->pools->method('openOfKind')->willReturnOnConsecutiveCalls([$this->decision(id: 'task-1', users: ['jan'])], null);
		$this->mandates->method('holdersOf')->willReturn(null);

		$pools = new MandateDecisionPools($this->pools, $this->mandates);

		self::assertSame(0, $pools->refresh());
		self::assertSame([], $this->offers);
		self::assertNull($pools->refresh(), 'an engine without the lookup is "cannot ask", not "nothing open"');
	}//end testNotKnowingTheHoldersKeepsThePool()
}//end class
