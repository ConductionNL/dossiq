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

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A task found by its key, and a task closed on its deadline.
 *
 * @covers \OCA\Dossiq\Service\Task\EngineTaskKeyedGateway
 * @uses   \OCA\Dossiq\Service\Task\EngineTaskGateway
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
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
	 * A late answer asks the engine's completeLate with a received answer; an engine without the verb, a refusal and a blank task answer false.
	 *
	 * @return void
	 */
	public function testALateAnswerUsesTheEnginesLateVerb(): void {
		$engine = new class {

			/**
			 * The late answers asked for.
			 *
			 * @var list<array<string, mixed>>
			 */
			public array $answered = [];

			/**
			 * Record a late answer; `refused` is refused.
			 *
			 * @param string      $uuid   The task.
			 * @param object      $answer The answer.
			 * @param string|null $actor  The actor.
			 *
			 * @return object The task.
			 */
			public function completeLate(string $uuid, object $answer, ?string $actor): object {
				if ($uuid === 'refused') {
					throw new RuntimeException('The task did not end expired.');
				}

				$this->answered[] = ['uuid' => $uuid, 'outcome' => $answer->outcome, 'resultText' => $answer->resultText, 'actor' => $actor];

				return $this;
			}
		};

		$gateway = $this->gatewayWith(service: $engine);
		$this->assertTrue(condition: $gateway->completeLateWithResult(taskId: ' task-1 ', resultText: 'Akkoord', actor: 'welstand'));
		$this->assertSame(
			expected: [['uuid' => 'task-1', 'outcome' => 'received', 'resultText' => 'Akkoord', 'actor' => 'welstand']],
			actual: $engine->answered
		);

		$this->assertFalse(condition: $gateway->completeLateWithResult(taskId: 'refused', resultText: null, actor: 'x'));
		$this->assertSame(expected: 'The task did not end expired.', actual: $gateway->lastError());
		$this->assertFalse(condition: $gateway->completeLateWithResult(taskId: ' ', resultText: null, actor: 'x'));
		$this->assertFalse(condition: $this->gatewayWith(service: null)->completeLateWithResult(taskId: 'task-1', resultText: null, actor: 'x'));
		$this->assertFalse(condition: $this->gatewayWith(service: new class {
		})->completeLateWithResult(taskId: 'task-1', resultText: null, actor: 'x'));
	}//end testALateAnswerUsesTheEnginesLateVerb()
}//end class
