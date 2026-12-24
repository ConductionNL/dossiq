<?php

/**
 * Unit tests for MandateDecisions: an escalated decision is approved or
 * rejected on the mandate-decision user task CaseMandates::escalate() opened.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\MandateDecisions;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Mandate\MandateDecisions
 *
 * @uses \OCA\Dossiq\Exception\RefusedException
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
 */
class MandateDecisionsTest extends TestCase {

	private EngineTaskGateway&MockObject $tasks;

	private DecidiqMandates&MockObject $mandates;

	private MandateDecisions $decisions;

	protected function setUp(): void {
		$this->tasks    = $this->createMock(EngineTaskGateway::class);
		$this->mandates = $this->createMock(DecidiqMandates::class);
		$this->decisions = new MandateDecisions($this->tasks, $this->mandates);
	}//end setUp()

	/**
	 * The task as CaseMandates::escalate() opened it.
	 *
	 * @return array<string, mixed>
	 */
	private function mandateTask(): array {
		return [
			'id'         => 'task-1',
			'objectUuid' => 'case-1',
			'metadata'   => ['dossiq' => ['mandate' => ['act' => 'M.3.1.3', 'decisionType' => 'vergunning', 'amountCents' => 25000000]]],
		];
	}//end mandateTask()

	/**
	 * Scenario: an approval by a holder completes the task and records the use.
	 *
	 * @return void
	 */
	public function testApprovalByAHolderCompletesTheTaskAndRecordsTheUse(): void {
		$this->tasks->method('find')->with(taskId: 'task-1')->willReturn($this->mandateTask());
		$this->mandates->method('heldBy')->with(actor: 'carol')->willReturn([['acts' => ['M.3.1.3']]]);
		$this->tasks->expects($this->once())->method('complete')
			->with('task-1', [], MandateDecisions::OUTCOME_APPROVED, 'carol', null)
			->willReturn(true);
		$this->mandates->expects($this->once())->method('recordUse')
			->with(actor: 'carol', act: 'M.3.1.3', caseId: 'case-1', amountCents: 25000000)
			->willReturn(true);

		$result = $this->decisions->approve(taskId: 'task-1', actor: 'carol');

		self::assertSame(
			['taskId' => 'task-1', 'outcome' => 'approved', 'caseId' => 'case-1', 'act' => 'M.3.1.3', 'useRecorded' => true],
			$result
		);
	}//end testApprovalByAHolderCompletesTheTaskAndRecordsTheUse()

	/**
	 * Scenario: an approver who does not hold the act changes nothing.
	 *
	 * @return void
	 */
	public function testAnApproverWithoutTheMandateChangesNothing(): void {
		$this->tasks->method('find')->willReturn($this->mandateTask());
		$this->mandates->method('heldBy')->willReturn([['acts' => ['M.3.1.1']]]);
		$this->tasks->expects($this->never())->method('complete');
		$this->mandates->expects($this->never())->method('recordUse');

		try {
			$this->decisions->approve(taskId: 'task-1', actor: 'mallory');
			self::fail('An approver without the mandate must be refused.');
		} catch (RefusedException $e) {
			self::assertSame('mandate-not-held', $e->getRule());
			self::assertSame(RefusedException::STATUS_FORBIDDEN, $e->getStatus());
		}
	}//end testAnApproverWithoutTheMandateChangesNothing()

	/**
	 * An unreadable mandate register is indeterminate, never an approval.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsIndeterminate(): void {
		$this->tasks->method('find')->willReturn($this->mandateTask());
		$this->mandates->method('heldBy')->willReturn(null);
		$this->tasks->expects($this->never())->method('complete');

		$this->expectExceptionObject(new RefusedException(rule: 'mandate-register-unreadable', sentence: '', status: RefusedException::STATUS_INDETERMINATE));

		$this->decisions->approve(taskId: 'task-1', actor: 'carol');
	}//end testAnUnreadableRegisterIsIndeterminate()

	/**
	 * A task that is gone, or decides no mandate, is a 404 and nothing is completed.
	 *
	 * @return void
	 */
	public function testATaskThatDecidesNoMandateIsNotFound(): void {
		$this->tasks->method('find')->willReturnOnConsecutiveCalls(null, ['id' => 'task-2', 'metadata' => []]);
		$this->tasks->expects($this->never())->method('complete');

		foreach (['task-1', 'task-2'] as $id) {
			try {
				$this->decisions->reject(taskId: $id, actor: 'carol', reason: 'no');
				self::fail('A task without a mandate must be refused.');
			} catch (RefusedException $e) {
				self::assertSame('mandate-decision-not-found', $e->getRule());
				self::assertSame(404, $e->getStatus());
			}
		}
	}//end testATaskThatDecidesNoMandateIsNotFound()

	/**
	 * Scenario: a rejection completes the task with its reason and records no use.
	 *
	 * @return void
	 */
	public function testRejectionCompletesWithTheReasonAndRecordsNoUse(): void {
		$this->tasks->method('find')->willReturn($this->mandateTask());
		$this->tasks->expects($this->once())->method('complete')
			->with('task-1', [], MandateDecisions::OUTCOME_REJECTED, 'carol', 'Onvoldoende onderbouwing')
			->willReturn(true);
		$this->mandates->expects($this->never())->method('recordUse');

		$result = $this->decisions->reject(taskId: 'task-1', actor: 'carol', reason: 'Onvoldoende onderbouwing');

		self::assertSame('rejected', $result['outcome']);
		self::assertFalse($result['useRecorded']);
	}//end testRejectionCompletesWithTheReasonAndRecordsNoUse()

	/**
	 * A completion the engine refuses records no use.
	 *
	 * @return void
	 */
	public function testAnEngineRefusalRecordsNoUse(): void {
		$this->tasks->method('find')->willReturn($this->mandateTask());
		$this->mandates->method('heldBy')->willReturn([['acts' => ['M.3.1.3']]]);
		$this->tasks->method('complete')->willReturn(false);
		$this->mandates->expects($this->never())->method('recordUse');

		$this->expectException(RefusedException::class);

		$this->decisions->approve(taskId: 'task-1', actor: 'carol');
	}//end testAnEngineRefusalRecordsNoUse()
}//end class
