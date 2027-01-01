<?php

/**
 * Tests for EngineTaskKeyedGateway.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A task found by its key, and a task closed on its deadline.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Task\EngineTaskKeyedGateway::class)]
#[UsesClass(\OCA\Dossiq\Service\Task\EngineTaskGateway::class)]
class EngineTaskKeyedGatewayTest extends TestCase {

	/**
	 * A gateway whose engine service is the given double (null: unreachable).
	 *
	 * @param object|null $service The engine double.
	 *
	 * @return EngineTaskKeyedGateway The gateway.
	 */
	private function gatewayWith(?object $service): EngineTaskKeyedGateway {
		$settings = $this->getMockBuilder(className: SettingsService::class)->disableOriginalConstructor()->getMock();
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$container = $this->createMock(ContainerInterface::class);

		return new class ($settings, $container, new NullLogger(), $service) extends EngineTaskKeyedGateway {

			/**
			 * Constructor.
			 *
			 * @param SettingsService    $settings  The settings.
			 * @param ContainerInterface $container The container.
			 * @param NullLogger         $logger    The logger.
			 * @param object|null        $service   The engine double.
			 */
			public function __construct(
				SettingsService $settings,
				ContainerInterface $container,
				NullLogger $logger,
				private readonly ?object $service,
			) {
				parent::__construct(settings: $settings, container: $container, logger: $logger);
			}

			/**
			 * The engine double.
			 *
			 * @return object|null The engine double.
			 */
			protected function resolveService(): ?object {
				return $this->service;
			}
		};
	}//end gatewayWith()

	/**
	 * An engine that answers keys from a map and records timer outcomes, or refuses both.
	 *
	 * @param array<string, list<string>> $keys    Key => task uuids.
	 * @param boolean                     $refuses Whether every call throws.
	 *
	 * @return object The engine double.
	 */
	private static function engine(array $keys, bool $refuses = false): object {
		return new class ($keys, $refuses) {

			/**
			 * The timer outcomes applied.
			 *
			 * @var list<array<string, string|null>>
			 */
			public array $closed = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, list<string>> $keys    Key => task uuids.
			 * @param boolean                     $refuses Whether every call throws.
			 */
			public function __construct(private readonly array $keys, private readonly bool $refuses) {
			}

			/**
			 * The tasks under a key.
			 *
			 * @param string $key The key.
			 *
			 * @return list<object> Objects answering getUuid().
			 */
			public function findByKey(string $key): array {
				if ($this->refuses === true) {
					throw new RuntimeException('engine down');
				}

				return array_map(
					static fn (string $uuid): object => new class ($uuid) {
						/**
						 * Constructor.
						 *
						 * @param string $uuid The uuid.
						 */
						public function __construct(private readonly string $uuid) {
						}

						/**
						 * The uuid.
						 *
						 * @return string
						 */
						public function getUuid(): string {
							return $this->uuid;
						}
					},
					($this->keys[$key] ?? [])
				);
			}

			/**
			 * Record a timer outcome.
			 *
			 * @param string      $uuid    The task.
			 * @param string      $outcome The outcome.
			 * @param string|null $source  The timer identity.
			 * @param string|null $reason  Why.
			 *
			 * @return object The task.
			 */
			public function applyTimerOutcome(string $uuid, string $outcome, ?string $source = null, ?string $reason = null): object {
				if ($this->refuses === true) {
					throw new RuntimeException('already closed by someone else');
				}

				$this->closed[] = ['uuid' => $uuid, 'outcome' => $outcome, 'source' => $source, 'reason' => $reason];

				return $this;
			}
		};
	}//end engine()

	/**
	 * The first task under a key is answered; an unknown or blank key answers ''.
	 *
	 * @return void
	 */
	public function testAKeyAnswersItsFirstTask(): void {
		$gateway = $this->gatewayWith(service: self::engine(keys: ['dossiq:adviesAanvraag/row-1' => ['task-1', 'task-2']]));

		$this->assertSame(expected: 'task-1', actual: $gateway->keyedTaskId(key: ' dossiq:adviesAanvraag/row-1 '));
		$this->assertSame(expected: '', actual: $gateway->keyedTaskId(key: 'dossiq:adviesAanvraag/row-9'));
		$this->assertSame(expected: '', actual: $gateway->keyedTaskId(key: '  '));
	}//end testAKeyAnswersItsFirstTask()

	/**
	 * An unreachable or failing engine answers '' and keeps its reason.
	 *
	 * @return void
	 */
	public function testAnEngineThatCannotAnswerFindsNothing(): void {
		$this->assertSame(expected: '', actual: $this->gatewayWith(service: null)->keyedTaskId(key: 'k'));

		$failing = $this->gatewayWith(service: self::engine(keys: [], refuses: true));
		$this->assertSame(expected: '', actual: $failing->keyedTaskId(key: 'k'));
		$this->assertSame(expected: 'engine down', actual: $failing->lastError());
	}//end testAnEngineThatCannotAnswerFindsNothing()

	/**
	 * Closing on the deadline is the engine's timer outcome transition:expired, by dossiq.
	 *
	 * @return void
	 */
	public function testAnExpiredTaskIsClosedThroughTheTimerPath(): void {
		$engine = self::engine(keys: []);

		$this->assertTrue(condition: $this->gatewayWith(service: $engine)->closeAsExpired(taskId: ' task-1 ', reason: 'The advice deadline passed.'));
		$this->assertSame(
			expected: [['uuid' => 'task-1', 'outcome' => 'transition:expired', 'source' => 'dossiq', 'reason' => 'The advice deadline passed.']],
			actual: $engine->closed
		);
	}//end testAnExpiredTaskIsClosedThroughTheTimerPath()

	/**
	 * An answer given outside is closed as dossiq through the engine's transition path (advice-onto-task 4.5).
	 *
	 * @return void
	 */
	public function testATaskAnsweredOutsideIsClosedByDossiq(): void {
		$engine = self::engine(keys: []);

		$this->assertTrue(condition: $this->gatewayWith(service: $engine)->closeBySystem(taskId: ' task-7 ', outcome: 'received', reason: 'Collected from the case link.'));
		$this->assertSame(
			expected: [['uuid' => 'task-7', 'outcome' => 'transition:received', 'source' => 'dossiq', 'reason' => 'Collected from the case link.']],
			actual: $engine->closed
		);

		$this->assertFalse(condition: $this->gatewayWith(service: $engine)->closeBySystem(taskId: '', outcome: 'received', reason: 'r'));
		$this->assertCount(expectedCount: 1, haystack: $engine->closed);
		$refusing = $this->gatewayWith(service: self::engine(keys: [], refuses: true));
		$this->assertFalse(condition: $refusing->closeBySystem(taskId: 'task-7', outcome: 'received', reason: 'r'));
		$this->assertSame(expected: 'already closed by someone else', actual: $refusing->lastError());
	}//end testATaskAnsweredOutsideIsClosedByDossiq()

	/**
	 * A due date moves through the engine's edit verb under the field `dueAt`, the only date field an edit accepts.
	 *
	 * @return void
	 */
	public function testADueDateIsEditedUnderTheEnginesOwnFieldName(): void {
		if (class_exists(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class) === false) {
			$this->markTestSkipped('The OpenRegister task contracts are not installed.');
		}

		$engine = new class {

			/**
			 * The edits asked for: the changes of each.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $edits = [];

			/**
			 * Record an edit.
			 *
			 * @param object               $ref     The task and the actor.
			 * @param array<string, mixed> $changes The new values by field.
			 *
			 * @return object The task.
			 */
			public function edit(object $ref, array $changes): object {
				$this->edits[] = $changes;

				return $this;
			}
		};

		$this->assertTrue(condition: $this->gatewayWith(service: $engine)->editDueDate(task: new TaskActorRef(uuid: ' task-1 ', actor: 'welstand'), dueDate: '2027-02-01'));
		$this->assertSame(expected: [['dueAt' => '2027-02-01']], actual: $engine->edits);
		$this->assertFalse(condition: $this->gatewayWith(service: $engine)->editDueDate(task: new TaskActorRef(uuid: ' ', actor: 'welstand'), dueDate: '2027-02-01'));
		$this->assertCount(expectedCount: 1, haystack: $engine->edits);
	}//end testADueDateIsEditedUnderTheEnginesOwnFieldName()

	/**
	 * Metadata keys go to the engine's edit verb under `metadata`; an empty set edits nothing.
	 *
	 * @return void
	 */
	public function testMetadataKeysAreEditedUnderTheEnginesMetadataField(): void {
		if (class_exists(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class) === false) {
			$this->markTestSkipped(message: 'The OpenRegister task contracts are not installed.');
		}

		$engine   = $this->editingEngine();
		$gateway  = $this->gatewayWith(service: $engine);
		$metadata = ['extensionRequestedAt' => '2026-12-29T10:00:00+00:00', 'processedAt' => null];

		$this->assertTrue(condition: $gateway->editMetadata(task: new TaskActorRef(uuid: ' task-1 ', actor: 'welstand'), metadata: $metadata));
		$this->assertTrue(condition: $gateway->editMetadata(task: new TaskActorRef(uuid: 'task-1', actor: 'welstand'), metadata: []));
		$this->assertFalse(condition: $gateway->editMetadata(task: new TaskActorRef(uuid: ' ', actor: 'welstand'), metadata: $metadata));
		$this->assertSame(expected: [['task' => 'task-1', 'actor' => 'welstand', 'changes' => ['metadata' => $metadata]]], actual: $engine->edits);
	}//end testMetadataKeysAreEditedUnderTheEnginesMetadataField()

	/**
	 * An engine that records every edit it is asked for: the task, the actor and the changes.
	 *
	 * @return object
	 */
	private function editingEngine(): object {
		return new class {

			/**
			 * The edits asked for.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $edits = [];

			/**
			 * Record an edit.
			 *
			 * @param object               $ref     The task and the actor.
			 * @param array<string, mixed> $changes The new values by field.
			 *
			 * @return object The engine.
			 */
			public function edit(object $ref, array $changes): object {
				$this->edits[] = ['task' => $ref->uuid, 'actor' => $ref->actor, 'changes' => $changes];

				return $this;
			}
		};
	}//end editingEngine()

	/**
	 * A metadata edit the engine refuses is false, with the engine's reason kept.
	 *
	 * @return void
	 */
	public function testARefusedMetadataEditIsFalseWithItsReason(): void {
		if (class_exists(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class) === false) {
			$this->markTestSkipped(message: 'The OpenRegister task contracts are not installed.');
		}

		$engine = new class {

			/**
			 * Refuse every edit.
			 *
			 * @param object               $ref     The task and the actor.
			 * @param array<string, mixed> $changes The new values by field.
			 *
			 * @return object Never returns.
			 */
			public function edit(object $ref, array $changes): object {
				throw new \RuntimeException('metadata key outcomes is set by the engine');
			}
		};
		$gateway = $this->gatewayWith(service: $engine);

		$this->assertFalse(condition: $gateway->editMetadata(task: new TaskActorRef(uuid: 'task-1', actor: null), metadata: ['outcomes' => []]));
		$this->assertSame(expected: 'metadata key outcomes is set by the engine', actual: $gateway->lastError());
	}//end testARefusedMetadataEditIsFalseWithItsReason()

	/**
	 * No task, no engine, or a refusal: false, with the reason kept.
	 *
	 * @return void
	 */
	public function testAClosingTheEngineCannotMakeAnswersFalse(): void {
		$engine = self::engine(keys: []);
		$this->assertFalse(condition: $this->gatewayWith(service: $engine)->closeAsExpired(taskId: ' ', reason: 'r'));
		$this->assertSame(expected: [], actual: $engine->closed);
		$this->assertFalse(condition: $this->gatewayWith(service: null)->closeAsExpired(taskId: 'task-1', reason: 'r'));

		$refusing = $this->gatewayWith(service: self::engine(keys: [], refuses: true));
		$this->assertFalse(condition: $refusing->closeAsExpired(taskId: 'task-1', reason: 'r'));
		$this->assertSame(expected: 'already closed by someone else', actual: $refusing->lastError());
	}//end testAClosingTheEngineCannotMakeAnswersFalse()

	/**
	 * Completing with a result asks the engine's completeWithAnswer; a missing engine or a refusal answers false.
	 *
	 * @return void
	 */
	public function testCompletingWithAResultUsesTheEnginesAnswerVerb(): void {
		$engine = new class {

			/**
			 * The completions asked for.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $completed = [];

			/**
			 * Record a completion; `refused` is refused.
			 *
			 * @param string      $uuid   The task.
			 * @param object      $answer The answer.
			 * @param string|null $actor  The actor.
			 *
			 * @return object The task.
			 */
			public function completeWithAnswer(string $uuid, object $answer, ?string $actor): object {
				if ($uuid === 'refused') {
					throw new RuntimeException('Only the assignee may complete this task.');
				}

				$this->completed[] = ['uuid' => $uuid, 'outcome' => $answer->outcome, 'resultText' => $answer->resultText, 'actor' => $actor];

				return $this;
			}
		};

		$gateway = $this->gatewayWith(service: $engine);
		$this->assertTrue(condition: $gateway->completeWithResult(taskId: ' task-1 ', outcome: 'received', resultText: 'Akkoord', actor: 'welstand'));
		$this->assertSame(
			expected: [['uuid' => 'task-1', 'outcome' => 'received', 'resultText' => 'Akkoord', 'actor' => 'welstand']],
			actual: $engine->completed
		);

		$this->assertFalse(condition: $gateway->completeWithResult(taskId: 'refused', outcome: 'received', resultText: null, actor: 'x'));
		$this->assertSame(expected: 'Only the assignee may complete this task.', actual: $gateway->lastError());
		$this->assertFalse(condition: $gateway->completeWithResult(taskId: ' ', outcome: 'received', resultText: null, actor: 'x'));
		$unreachable = $this->gatewayWith(service: null);
		$this->assertFalse(condition: $unreachable->completeWithResult(taskId: 'task-1', outcome: 'received', resultText: null, actor: 'x'));
	}//end testCompletingWithAResultUsesTheEnginesAnswerVerb()

	/**
	 * An engine answering one finished consultation task under one key, or refusing.
	 *
	 * @param boolean $refuses Whether the lookup throws.
	 *
	 * @return object The engine double.
	 */
	private static function rowEngine(bool $refuses = false): object {
		return new class ($refuses) {

			/**
			 * Constructor.
			 *
			 * @param boolean $refuses Whether the lookup throws.
			 */
			public function __construct(private readonly bool $refuses) {
			}

			/**
			 * The tasks under a key.
			 *
			 * @param string $key The key.
			 *
			 * @return list<object> The task entities.
			 */
			public function findByKey(string $key): array {
				if ($this->refuses === true) {
					throw new RuntimeException('engine down');
				}

				if ($key !== 'dossiq:consultation/row-1') {
					return [];
				}

				return [new class () {
					/**
					 * The task's getUuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return 'task-1';
					}

					/**
					 * The task's getTitle.
					 *
					 * @return string
					 */
					public function getTitle(): string {
						return 'Brandveiligheid';
					}

					/**
					 * The task's getKind.
					 *
					 * @return string
					 */
					public function getKind(): string {
						return 'advice';
					}

					/**
					 * The task's getState.
					 *
					 * @return string
					 */
					public function getState(): string {
						return 'completed';
					}

					/**
					 * The task's isInTerminalState.
					 *
					 * @return bool
					 */
					public function isInTerminalState(): bool {
						return true;
					}

					/**
					 * The task's getOutcome.
					 *
					 * @return string
					 */
					public function getOutcome(): string {
						return 'received';
					}

					/**
					 * The task's getDueAt.
					 *
					 * @return DateTimeImmutable
					 */
					public function getDueAt(): DateTimeImmutable {
						return new DateTimeImmutable('2026-11-20');
					}

					/**
					 * The task's getAssignee.
					 *
					 * @return ?string
					 */
					public function getAssignee(): ?string {
						return null;
					}

					/**
					 * The task's getCreated.
					 *
					 * @return DateTimeImmutable
					 */
					public function getCreated(): DateTimeImmutable {
						return new DateTimeImmutable('2026-11-01T09:00:00+00:00');
					}

					/**
					 * The task's getCompletedAt.
					 *
					 * @return ?DateTimeImmutable
					 */
					public function getCompletedAt(): ?DateTimeImmutable {
						return null;
					}

					/**
					 * The task's getMetadata.
					 *
					 * @return array
					 */
					public function getMetadata(): array {
						return ['legacyRef' => 'consultation/row-1'];
					}

					/**
					 * The task's getObjectUuid.
					 *
					 * @return string
					 */
					public function getObjectUuid(): string {
						return 'case-9';
					}
				}];
			}
		};
	}//end rowEngine()

	/**
	 * The task under the key reads in the shape `tasksOnObject` answers, plus its case.
	 *
	 * @return void
	 */
	public function testAKeyedTaskReadsAsARow(): void {
		$row = $this->gatewayWith(service: self::rowEngine())->keyedTaskRow(key: ' dossiq:consultation/row-1 ');

		$this->assertSame(
			expected: [
				'uuid'       => 'task-1',
				'title'      => 'Brandveiligheid',
				'kind'       => 'advice',
				'state'      => 'completed',
				'isTerminal' => true,
				'outcome'    => 'received',
				'dueAt'      => '2026-11-20',
				'assignee'   => null,
				'metadata'   => ['legacyRef' => 'consultation/row-1'],
				'objectUuid' => 'case-9',
				'createdAt'  => '2026-11-01T09:00:00+00:00',
				'decidedAt'  => '',
			],
			actual: $row
		);
	}//end testAKeyedTaskReadsAsARow()

	/**
	 * A key nobody carries, a blank key, an unreachable engine and a refusing engine all read as no row.
	 *
	 * @return void
	 */
	public function testNoTaskReadsAsNull(): void {
		$this->assertNull(actual: $this->gatewayWith(service: self::rowEngine())->keyedTaskRow(key: 'dossiq:consultation/row-9'));
		$this->assertNull(actual: $this->gatewayWith(service: self::rowEngine())->keyedTaskRow(key: '  '));
		$this->assertNull(actual: $this->gatewayWith(service: null)->keyedTaskRow(key: 'dossiq:consultation/row-1'));

		$failing = $this->gatewayWith(service: self::rowEngine(refuses: true));
		$this->assertNull(actual: $failing->keyedTaskRow(key: 'dossiq:consultation/row-1'));
		$this->assertSame(expected: 'engine down', actual: $failing->lastError());
	}//end testNoTaskReadsAsNull()

	/**
	 * Metadata on a terminal task goes through the engine's annotate verb; an empty set or a blank task asks nothing.
	 *
	 * @return void
	 */
	public function testMetadataIsAnnotatedThroughTheEnginesAnnotateVerb(): void {
		if (class_exists(\OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef::class) === false) {
			$this->markTestSkipped(message: 'The OpenRegister task contracts are not installed.');
		}

		$engine = new class {

			/**
			 * The annotations asked for.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $notes = [];

			/**
			 * Record an annotation.
			 *
			 * @param object               $ref      The task and the actor.
			 * @param array<string, mixed> $metadata The keys to set.
			 *
			 * @return object The task.
			 */
			public function annotate(object $ref, array $metadata): object {
				$this->notes[] = ['task' => $ref->uuid, 'actor' => $ref->actor, 'metadata' => $metadata];

				return $this;
			}
		};
		$gateway = $this->gatewayWith(service: $engine);

		$this->assertTrue(condition: $gateway->annotateMetadata(task: new TaskActorRef(uuid: ' task-1 ', actor: 'welstand'), metadata: ['processedAt' => '2026-12-31']));
		$this->assertSame(expected: [['task' => 'task-1', 'actor' => 'welstand', 'metadata' => ['processedAt' => '2026-12-31']]], actual: $engine->notes);
		$this->assertTrue(condition: $gateway->annotateMetadata(task: new TaskActorRef(uuid: 'task-1', actor: 'welstand'), metadata: []));
		$this->assertFalse(condition: $gateway->annotateMetadata(task: new TaskActorRef(uuid: ' ', actor: 'welstand'), metadata: ['processedAt' => '2026-12-31']));
		$this->assertCount(expectedCount: 1, haystack: $engine->notes);
	}//end testMetadataIsAnnotatedThroughTheEnginesAnnotateVerb()
}//end class
