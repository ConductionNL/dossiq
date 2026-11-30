<?php

/**
 * Unit tests for AskPersonExchange: create the task once, then read the answer off it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 * @spec openspec/specs/case-flow-human-steps/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Flow;

use OCA\Dossiq\Flow\AskPersonExchange;
use OCA\Dossiq\Flow\AskPersonTaskStore;
use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Flow\AskPersonExchange
 * @uses   \OCA\Dossiq\Flow\AskPersonTaskStore
 * @uses   \OCA\Dossiq\Flow\AskPersonRun
 */
class AskPersonExchangeTest extends TestCase {

	/**
	 * The task rows the engine holds, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $stored = [];

	protected function setUp(): void {
		$this->stored = [];
	}//end setUp()

	/**
	 * The exchange over an in-memory engine.
	 *
	 * @return AskPersonExchange The exchange.
	 */
	private function exchange(): AskPersonExchange {
		$engine = new class($this->stored) extends EngineTaskGateway {
			/**
			 * @param array $store The readable rows.
			 */
			public function __construct(private array &$store) {
			}

			/**
			 * @param array       $task   The task.
			 * @param string      $caseId The case.
			 * @param string|null $actor  The actor.
			 *
			 * @return string The new task id.
			 */
			public function mirrorImport(array $task, string $caseId, ?string $actor): string {
				$uuid = 'task-' . (count($this->store) + 1);
				$this->store[$uuid] = $task;

				return $uuid;
			}

			/**
			 * @param string $taskId The task id.
			 *
			 * @return array|null The task.
			 */
			public function find(string $taskId): ?array {
				return ($this->store[$taskId] ?? null);
			}
		};

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new AskPersonExchange(
			tasks: new AskPersonTaskStore(engineTasks: $engine, userSession: $session),
			assignees: new AssigneeResolver(new NullLogger()),
			logger: new NullLogger()
		);
	}//end exchange()

	/**
	 * A call for one case with this node's resume slot.
	 *
	 * @param FlowNodeResumeState  $resume The slot.
	 * @param array<string, mixed> $config The step config.
	 * @param array<string, mixed> $extra  More run context.
	 *
	 * @return FlowNodeCall The call.
	 */
	private static function call(FlowNodeResumeState $resume, array $config, array $extra = []): FlowNodeCall {
		return new FlowNodeCall(
			items: [['json' => ['id' => 'case-1']]],
			config: $config,
			context: array_merge(
				[FlowNodeResumeState::CONTEXT_KEY => $resume, FlowRunContext::CONTEXT_RUN => 'run-abc'],
				$extra
			)
		);
	}//end call()

	/**
	 * A slot built the way the engine builds it.
	 *
	 * @param array<string, mixed> $values What the slot holds.
	 *
	 * @return FlowNodeResumeState The slot.
	 */
	private static function slot(array $values = []): FlowNodeResumeState {
		$slots = [];
		if ($values !== []) {
			$slots['ask'] = $values;
		}

		return (new FlowResumeState($slots))->forNode('ask');
	}//end slot()

	public function testTheFirstPassCreatesTheTaskStampedWithItsRunAndNode(): void {
		$resume = self::slot();

		try {
			$this->exchange()->run(call: self::call($resume, ['question' => 'Akkoord?', 'assignee' => 'alice', 'dueInDays' => '3']));
			self::fail('The first pass must suspend.');
		} catch (FlowSuspension $suspension) {
			self::assertStringContainsString('Akkoord?', $suspension->getMessage());
		}

		self::assertCount(1, $this->stored);
		$task = $this->stored['task-1'];
		self::assertSame('run-abc', $task['flowRun']);
		self::assertSame('ask', $task['flowNode']);
		self::assertSame('alice', $task['assignee']);
		self::assertArrayHasKey('dueDate', $task);
		self::assertSame('task-1', $resume->get('taskId'));
		self::assertSame('alice', $resume->get('assignee'));
	}//end testTheFirstPassCreatesTheTaskStampedWithItsRunAndNode()

	public function testAnOutstandingTaskSuspendsAgainAndCreatesNothing(): void {
		$this->stored['task-1'] = ['status' => 'available'];

		$this->expectException(FlowSuspension::class);

		try {
			$this->exchange()->run(call: self::call(self::slot(['taskId' => 'task-1']), ['question' => 'Akkoord?']));
		} finally {
			self::assertCount(1, $this->stored, 'A heartbeat must not create a second task.');
		}
	}//end testAnOutstandingTaskSuspendsAgainAndCreatesNothing()

	public function testACompletedTaskIsTheAnswerEvenWithoutASignal(): void {
		$this->stored['task-1'] = ['status' => 'completed', 'completedDate' => '2026-11-30'];

		$items = $this->exchange()->run(
			call: self::call(self::slot(['taskId' => 'task-1']), ['question' => 'Akkoord?', 'signalKey' => 'reply'])
		);

		$answer = $items[0]['json']['reply'];
		self::assertSame('completed', $answer['decision']);
		self::assertSame('task-1', $answer['taskId']);
		self::assertSame('2026-11-30', $answer['completedDate']);
		self::assertTrue($answer['recovered']);
	}//end testACompletedTaskIsTheAnswerEvenWithoutASignal()

	public function testAWithdrawnTaskFailsTheStep(): void {
		$this->stored['task-1'] = ['status' => 'terminated'];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('was terminated');

		$this->exchange()->run(call: self::call(self::slot(['taskId' => 'task-1']), ['question' => 'Akkoord?']));
	}//end testAWithdrawnTaskFailsTheStep()

	public function testAGoneTaskFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no longer exists');

		$this->exchange()->run(call: self::call(self::slot(['taskId' => 'task-9']), ['question' => 'Akkoord?']));
	}//end testAGoneTaskFailsTheStep()

	public function testARunWithoutAResumeSlotIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('requires a node resume slot');

		$this->exchange()->run(call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: [], context: []));
	}//end testARunWithoutAResumeSlotIsRefused()
}//end class
