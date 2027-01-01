<?php

/**
 * Unit tests for AdviceRequestTaskFollower: an advice request's task follows the request.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Advice;

use OCA\Dossiq\Service\Advice\AdviceRequestTaskFollower;
use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Received advice completes the task, an external one is closed by the system, an expired one is closed as expired.
 */
#[CoversClass(AdviceRequestTaskFollower::class)]
class AdviceRequestTaskFollowerTest extends TestCase {

	private EngineTaskKeyedGateway&MockObject $tasks;

	private AdviceTaskStore&Stub $store;

	/**
	 * Create the collaborators; the store writes tasks and the key finds task t-1.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tasks = $this->createMock(EngineTaskKeyedGateway::class);
		$this->store = $this->createStub(AdviceTaskStore::class);
		$this->store->method('writesTasks')->willReturn(true);
	}//end setUp()

	/**
	 * The follower under test, acting as `clerk`.
	 *
	 * @return AdviceRequestTaskFollower
	 */
	private function follower(): AdviceRequestTaskFollower {
		return new AdviceRequestTaskFollower($this->tasks, $this->store, 'clerk');
	}//end follower()

	/**
	 * A status other than received or expired touches no task.
	 *
	 * @return void
	 */
	public function testOtherStatusesAreNotFollowed(): void {
		$this->tasks->expects($this->never())->method('keyedTaskId');

		$this->assertFalse($this->follower()->follow('row-1', ['update' => ['status' => 'requested']]));
		$this->assertFalse($this->follower()->follow('row-1', []));
	}//end testOtherStatusesAreNotFollowed()

	/**
	 * Nothing is followed when the store does not write tasks.
	 *
	 * @return void
	 */
	public function testNothingIsFollowedWhenTheStoreWritesNoTasks(): void {
		$store = $this->createStub(AdviceTaskStore::class);
		$store->method('writesTasks')->willReturn(false);
		$this->tasks->expects($this->never())->method('keyedTaskId');

		$this->assertFalse((new AdviceRequestTaskFollower($this->tasks, $store))->follow('row-1', ['update' => ['status' => 'received']]));
	}//end testNothingIsFollowedWhenTheStoreWritesNoTasks()

	/**
	 * A request with no task under its key is left alone.
	 *
	 * @return void
	 */
	public function testNoTaskUnderTheKeyMeansNothingToDo(): void {
		$this->tasks->method('keyedTaskId')->willReturn('');
		$this->tasks->expects($this->never())->method('completeWithResult');
		$this->tasks->expects($this->never())->method('closeAsExpired');

		$this->assertFalse($this->follower()->follow('row-1', ['update' => ['status' => 'received']]));
	}//end testNoTaskUnderTheKeyMeansNothingToDo()

	/**
	 * Received advice completes the task with the advice text as its result, acting as the handler.
	 *
	 * @return void
	 */
	public function testReceivedAdviceCompletesTheTaskWithItsText(): void {
		$this->tasks->expects($this->once())->method('keyedTaskId')->with('dossiq:adviesAanvraag/row-1')->willReturn('t-1');
		$this->tasks->expects($this->once())->method('completeWithResult')
			->with('t-1', 'received', 'Approve with conditions', 'clerk')->willReturn(true);

		$this->assertTrue($this->follower()->follow(' row-1 ', ['update' => ['status' => 'received', 'adviceText' => 'Approve with conditions']]));
	}//end testReceivedAdviceCompletesTheTaskWithItsText()

	/**
	 * Blank advice text completes the task without a result text.
	 *
	 * @return void
	 */
	public function testBlankAdviceTextCompletesWithoutResult(): void {
		$this->tasks->method('keyedTaskId')->willReturn('t-1');
		$this->tasks->expects($this->once())->method('completeWithResult')->with('t-1', 'received', null, 'clerk')->willReturn(true);

		$this->assertTrue($this->follower()->follow('row-1', ['update' => ['status' => 'received', 'adviceText' => '  ']]));
	}//end testBlankAdviceTextCompletesWithoutResult()

	/**
	 * External advice is closed by the system, not completed with a result.
	 *
	 * @return void
	 */
	public function testExternalAdviceIsClosedBySystem(): void {
		$this->tasks->method('keyedTaskId')->willReturn('t-1');
		$this->tasks->expects($this->never())->method('completeWithResult');
		$this->tasks->expects($this->once())->method('closeBySystem')
			->with('t-1', 'received', $this->stringContains('external advice'))->willReturn(true);

		$this->assertTrue($this->follower()->follow('row-1', ['row' => ['type' => 'extern'], 'update' => ['status' => 'received']]));
	}//end testExternalAdviceIsClosedBySystem()

	/**
	 * An expired request closes its task as expired, with the deadline as the reason.
	 *
	 * @return void
	 */
	public function testExpiredRequestClosesTheTaskAsExpired(): void {
		$this->tasks->method('keyedTaskId')->willReturn('t-1');
		$this->tasks->expects($this->once())->method('closeAsExpired')->with('t-1', 'The advice deadline passed.')->willReturn(true);

		$this->assertTrue($this->follower()->follow('row-1', ['update' => ['status' => 'expired']]));
	}//end testExpiredRequestClosesTheTaskAsExpired()
}//end class
