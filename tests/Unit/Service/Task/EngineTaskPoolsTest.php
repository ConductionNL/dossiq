<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskPools;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The open engine tasks of one kind, and a task offered to a new pool.
 *
 * @covers \OCA\Dossiq\Service\Task\EngineTaskPools
 * @uses   \OCA\Dossiq\Service\Task\EngineTaskGateway
 * @uses   \OCA\Dossiq\Service\Task\EngineTaskRow
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */
class EngineTaskPoolsTest extends TestCase {

	/**
	 * A gateway whose engine service is the given double (null: unreachable).
	 *
	 * @param object|null $service The engine double.
	 *
	 * @return EngineTaskPools The gateway.
	 */
	private function poolsWith(?object $service): EngineTaskPools {
		$settings = $this->getMockBuilder(className: SettingsService::class)->disableOriginalConstructor()->getMock();
		$settings->method('isOpenRegisterAvailable')->willReturn(true);

		$container = $this->createMock(originalClassName: ContainerInterface::class);

		return new class ($settings, $container, new NullLogger(), $service) extends EngineTaskPools {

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
	}//end poolsWith()

	/**
	 * An engine that lists open tasks by kind and records offers, optionally refusing them.
	 *
	 * @param bool $refuses Whether offer() throws.
	 *
	 * @return object The engine double.
	 */
	private function engine(bool $refuses=false): object {
		return new class ($refuses) {

			/**
			 * Every lookup and offer: [verb, ...arguments].
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param bool $refuses Whether offer() throws.
			 */
			public function __construct(private readonly bool $refuses) {
			}

			/**
			 * One open task of the kind.
			 *
			 * @param string $kind  The kind.
			 * @param int    $limit The limit.
			 *
			 * @return array<int, object>
			 */
			public function findOpenByKind(string $kind, int $limit): array {
				$this->calls[] = ['find', $kind, $limit];
				return [
					new class {
						public function getUuid(): string {
							return 'task-1';
						}

						public function getTitle(): string {
							return 'Decide under mandate: vergunning';
						}

						public function getState(): string {
							return 'available';
						}

						public function getRunUuid(): ?string {
							return null;
						}

						public function getNodeId(): ?string {
							return null;
						}

						public function getAssignee(): ?string {
							return null;
						}

						public function getChecklist(): ?array {
							return null;
						}

						public function getCandidateUsers(): array {
							return ['jan'];
						}
					},
				];
			}

			/**
			 * Record or refuse an offer.
			 *
			 * @param object               $ref  The task and actor.
			 * @param array<string, mixed> $pool The pool.
			 *
			 * @return void
			 */
			public function offer(object $ref, array $pool): void {
				if ($this->refuses === true) {
					throw new RuntimeException('already assigned');
				}

				$this->calls[] = ['offer', $ref->uuid, $pool];
			}
		};
	}//end engine()

	/**
	 * The open tasks of a kind come back in the register's vocabulary.
	 *
	 * @return void
	 */
	public function testTheOpenTasksOfAKindAreRead(): void {
		$engine = $this->engine();
		$open   = $this->poolsWith(service: $engine)->openOfKind(kind: 'mandate-decision');

		self::assertSame([['find', 'mandate-decision', 500]], $engine->calls);
		self::assertCount(1, $open);
		self::assertSame('task-1', $open[0]['id']);
		self::assertSame(['jan'], $open[0]['candidateUsers']);
	}//end testTheOpenTasksOfAKindAreRead()

	/**
	 * An engine that cannot be reached, or lacks the lookup, answers null rather than "nothing open".
	 *
	 * @return void
	 */
	public function testAnEngineWithoutTheLookupCannotBeAsked(): void {
		self::assertNull($this->poolsWith(service: null)->openOfKind(kind: 'mandate-decision'));
		self::assertNull($this->poolsWith(service: new class {
		})->openOfKind(kind: 'mandate-decision'));
	}//end testAnEngineWithoutTheLookupCannotBeAsked()

	/**
	 * A task is offered to the new pool; a refusal is reported, not thrown.
	 *
	 * @return void
	 */
	public function testATaskIsOfferedToANewPool(): void {
		$engine = $this->engine();
		self::assertTrue($this->poolsWith(service: $engine)->offerTo(taskId: 'task-1', users: ['karin'], groups: ['mt']));
		self::assertSame([['offer', 'task-1', ['candidateUsers' => ['karin'], 'candidateGroups' => ['mt']]]], $engine->calls);

		$refusing = $this->poolsWith(service: $this->engine(refuses: true));
		self::assertFalse($refusing->offerTo(taskId: 'task-1', users: ['karin'], groups: []));
		self::assertSame('already assigned', $refusing->lastError());
		self::assertFalse($this->poolsWith(service: null)->offerTo(taskId: 'task-1', users: [], groups: []));
	}//end testATaskIsOfferedToANewPool()
}//end class
