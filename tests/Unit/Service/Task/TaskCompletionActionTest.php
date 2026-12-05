<?php

/**
 * A task's completion action is read from its metadata and run on the case through OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/task-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use OCA\Dossiq\Service\Task\TaskCompletionAction;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRequest;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunnerInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\Task\TaskCompletionAction
 */
class TaskCompletionActionTest extends TestCase {

	/**
	 * The runner OpenRegister would answer with.
	 *
	 * @var ObjectActionRunnerInterface&MockObject
	 */
	private ObjectActionRunnerInterface $runner;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The case object find() answers, null for none.
	 *
	 * @var ObjectEntity|null
	 */
	private ?ObjectEntity $case = null;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runner = $this->createMock(ObjectActionRunnerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->case = $this->createMock(ObjectEntity::class);
		$this->case->method('getRegister')->willReturn('5');
		$this->case->method('getSchema')->willReturn('12');
	}//end setUp()

	/**
	 * The class under test, over a container answering the mocks.
	 *
	 * @return TaskCompletionAction The class.
	 */
	private function action(): TaskCompletionAction {
		$objects = new class ($this) {

			/**
			 * Constructor.
			 *
			 * @param TaskCompletionActionTest $test Holds the case.
			 */
			public function __construct(private TaskCompletionActionTest $test) {
			}

			/**
			 * Find one object.
			 *
			 * @param string $id      The id.
			 * @param mixed  $options The options.
			 *
			 * @return ObjectEntity|null The case.
			 */
			public function find(string $id, mixed $options = null): ?ObjectEntity {
				return $this->test->caseFor(id: $id);
			}
		};
		$schemas = new class {

			/**
			 * Find one schema.
			 *
			 * @param mixed $id The id.
			 *
			 * @return Schema The schema.
			 */
			public function find(mixed $id): Schema {
				return new Schema();
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => match ($id) {
			ObjectActionRunnerInterface::class => $this->runner,
			'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
			'OCA\\OpenRegister\\Db\\SchemaMapper' => $schemas,
		});

		return new TaskCompletionAction(container: $container, logger: $this->logger);
	}//end action()

	/**
	 * The case for an id, for the anonymous ObjectService.
	 *
	 * @param string $id The id.
	 *
	 * @return ObjectEntity|null The case.
	 */
	public function caseFor(string $id): ?ObjectEntity {
		if ($id === 'boom') {
			throw new RuntimeException('store down');
		}

		return $this->case;
	}//end caseFor()

	/**
	 * The key is read from the task's dossiq metadata, trimmed; anything else is none.
	 *
	 * @return void
	 */
	public function testReadsTheKeyFromTheTaskMetadata(): void {
		$action = $this->action();

		self::assertSame('send-decision', $action->declaredOn(task: ['metadata' => ['dossiq' => ['completionAction' => ' send-decision ']]]));
		self::assertSame('', $action->declaredOn(task: []));
		self::assertSame('', $action->declaredOn(task: ['metadata' => 'x']));
		self::assertSame('', $action->declaredOn(task: ['metadata' => ['dossiq' => 'x']]));
		self::assertSame('', $action->declaredOn(task: ['metadata' => ['dossiq' => ['completionAction' => ['x']]]]));
		self::assertSame('', $action->declaredOn(task: ['metadata' => ['completionAction' => 'top-level']]));
	}//end testReadsTheKeyFromTheTaskMetadata()

	/**
	 * The action runs on the case with no inputs, and a 2xx is a run.
	 *
	 * @return void
	 */
	public function testRunsTheActionOnTheCase(): void {
		$this->runner->expects(self::once())->method('run')->with(
			self::callback(fn (ObjectActionTarget $target): bool => $target->object === $this->case && $target->register === '5' && $target->schemaRef === '12'),
			self::callback(static fn (ObjectActionRequest $request): bool => $request->key === 'send-decision' && $request->given === [])
		)->willReturn(['status' => 200, 'body' => []]);
		$this->logger->expects(self::never())->method('error');

		self::assertTrue($this->action()->run(key: 'send-decision', caseId: 'case-1', context: ['taskId' => 't-1']));
	}//end testRunsTheActionOnTheCase()

	/**
	 * A refusal is logged with OpenRegister's answer and never thrown.
	 *
	 * @return void
	 */
	public function testARefusalIsLoggedNotThrown(): void {
		$this->runner->method('run')->willReturn(['status' => 409, 'body' => ['error' => 'not now']]);
		$this->logger->expects(self::once())->method('error')->with(
			self::stringContains('refused'),
			self::callback(static fn (array $where): bool => $where['status'] === 409 && $where['task'] === 't-1' && $where['action'] === 'x')
		);

		self::assertFalse($this->action()->run(key: 'x', caseId: 'case-1', context: ['taskId' => 't-1']));
	}//end testARefusalIsLoggedNotThrown()

	/**
	 * A missing case and a failing store are logged and answer false.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseIsLoggedNotThrown(): void {
		$this->runner->expects(self::never())->method('run');
		$this->logger->expects(self::exactly(2))->method('error');

		self::assertFalse($this->action()->run(key: 'x', caseId: 'boom'));
		$this->case = null;
		self::assertFalse($this->action()->run(key: 'x', caseId: 'gone'));
	}//end testAnUnreadableCaseIsLoggedNotThrown()
}//end class
