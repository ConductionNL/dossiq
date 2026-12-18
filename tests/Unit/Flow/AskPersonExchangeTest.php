<?php

/**
 * Unit tests for AskPersonExchange: create the task once, then read the answer off it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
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
 * @uses \OCA\Dossiq\Service\AssigneeResolver
 */
class AskPersonExchangeTest extends TestCase {

	/**
	 * The task rows the engine holds, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $stored = [];

	/**
	 * Build the fixtures each test starts from.
	 *
	 * @return void
	 */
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

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new AskPersonExchange(
			tasks: new AskPersonTaskStore(engineTasks: $engine, userSession: $session),
			assignees: new AssigneeResolver(logger: new NullLogger()),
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

	/**
	 * The first pass creates the task stamped with its run and node.
	 *
	 * @return void
	 */
	public function testTheFirstPassCreatesTheTaskStampedWithItsRunAndNode(): void {
		$resume = self::slot();

		try {
			$this->exchange()->run(call: self::call(resume: $resume, config: ['question' => 'Akkoord?', 'assignee' => 'alice', 'dueInDays' => '3']));
			self::fail(message: 'The first pass must suspend.');
		} catch (FlowSuspension $suspension) {
			self::assertStringContainsString(needle: 'Akkoord?', haystack: $suspension->getMessage());
		}

		self::assertCount(expectedCount: 1, haystack: $this->stored);
		$task = $this->stored['task-1'];
		self::assertSame(expected: 'run-abc', actual: $task['flowRun']);
		self::assertSame(expected: 'ask', actual: $task['flowNode']);
		self::assertSame(expected: 'alice', actual: $task['assignee']);
		self::assertArrayHasKey(key: 'dueDate', array: $task);
		self::assertSame(expected: 'task-1', actual: $resume->get('taskId'));
		self::assertSame(expected: 'alice', actual: $resume->get('assignee'));
	}//end testTheFirstPassCreatesTheTaskStampedWithItsRunAndNode()

	/**
	 * An outstanding task suspends again and creates nothing.
	 *
	 * @return void
	 */
	public function testAnOutstandingTaskSuspendsAgainAndCreatesNothing(): void {
		$this->stored['task-1'] = ['status' => 'available'];

		$this->expectException(exception: FlowSuspension::class);

		try {
			$this->exchange()->run(call: self::call(resume: self::slot(values: ['taskId' => 'task-1']), config: ['question' => 'Akkoord?']));
		} finally {
			self::assertCount(expectedCount: 1, haystack: $this->stored, message: 'A heartbeat must not create a second task.');
		}
	}//end testAnOutstandingTaskSuspendsAgainAndCreatesNothing()

	/**
	 * A step without a question still explains its pause: it waits for "a task".
	 *
	 * @return void
	 */
	public function testAPauseWithoutAQuestionSaysItWaitsForATask(): void {
		$this->stored['task-1'] = ['status' => 'available'];

		try {
			$this->exchange()->run(call: self::call(resume: self::slot(values: ['taskId' => 'task-1']), config: ['question' => '   ']));
			self::fail('An outstanding task must suspend the run.');
		} catch (FlowSuspension $suspension) {
			self::assertSame('waiting for a person: a task', $suspension->getMessage());
		}
	}//end testAPauseWithoutAQuestionSaysItWaitsForATask()

	/**
	 * A completed task is the answer even without a signal.
	 *
	 * @return void
	 */
	public function testACompletedTaskIsTheAnswerEvenWithoutASignal(): void {
		$this->stored['task-1'] = ['status' => 'completed', 'completedDate' => '2026-11-30'];

		$items = $this->exchange()->run(
			call: self::call(resume: self::slot(values: ['taskId' => 'task-1']), config: ['question' => 'Akkoord?', 'signalKey' => 'reply'])
		);

		$answer = $items[0]['json']['reply'];
		self::assertSame(expected: 'completed', actual: $answer['decision']);
		self::assertSame(expected: 'task-1', actual: $answer['taskId']);
		self::assertSame(expected: '2026-11-30', actual: $answer['completedDate']);
		self::assertTrue(condition: $answer['recovered']);
	}//end testACompletedTaskIsTheAnswerEvenWithoutASignal()

	/**
	 * A withdrawn task fails the step.
	 *
	 * @return void
	 */
	public function testAWithdrawnTaskFailsTheStep(): void {
		$this->stored['task-1'] = ['status' => 'terminated'];

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'was terminated');

		$this->exchange()->run(call: self::call(resume: self::slot(values: ['taskId' => 'task-1']), config: ['question' => 'Akkoord?']));
	}//end testAWithdrawnTaskFailsTheStep()

	/**
	 * A gone task fails the step.
	 *
	 * @return void
	 */
	public function testAGoneTaskFailsTheStep(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'no longer exists');

		$this->exchange()->run(call: self::call(resume: self::slot(values: ['taskId' => 'task-9']), config: ['question' => 'Akkoord?']));
	}//end testAGoneTaskFailsTheStep()

	/**
	 * A run without a resume slot is refused.
	 *
	 * @return void
	 */
	public function testARunWithoutAResumeSlotIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'requires a node resume slot');

		$this->exchange()->run(call: new FlowNodeCall(items: [['json' => ['id' => 'case-1']]], config: [], context: []));
	}//end testARunWithoutAResumeSlotIsRefused()
}//end class
