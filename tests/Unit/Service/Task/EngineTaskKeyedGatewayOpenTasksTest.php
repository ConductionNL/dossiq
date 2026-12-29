<?php

/**
 * EngineTaskKeyedGatewayOpenTasksTest: the open tasks of one kind across the system.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Task;

use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The open tasks of a kind come back as plain rows with the object each is on.
 *
 * @covers \OCA\Dossiq\Service\Task\EngineTaskKeyedGateway
 * @uses   \OCA\Dossiq\Service\Task\EngineTaskGateway
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class EngineTaskKeyedGatewayOpenTasksTest extends TestCase {

	/**
	 * A gateway whose engine is the given service object (null: the engine is absent).
	 *
	 * @param object|null $service The stand-in for the engine's task service.
	 *
	 * @return EngineTaskKeyedGateway
	 */
	private function gateway(?object $service): EngineTaskKeyedGateway {
		$settings  = $this->getMockBuilder(className: SettingsService::class)->disableOriginalConstructor()->getMock();
		$container = $this->createMock(ContainerInterface::class);

		return new class (settings: $settings, container: $container, logger: new NullLogger(), service: $service) extends EngineTaskKeyedGateway {

			public function __construct(SettingsService $settings, ContainerInterface $container, NullLogger $logger, private readonly ?object $service) {
				parent::__construct(settings: $settings, container: $container, logger: $logger);
			}

			protected function resolveService(): ?object {
				return $this->service;
			}

			protected function engineRefused(string $sentence, array $context): bool {
				return false;
			}
		};
	}//end gateway()

	/**
	 * An engine task entity with the getters the gateway reads.
	 *
	 * @param array<string, mixed> $meta The task's metadata.
	 *
	 * @return object
	 */
	private static function task(string $uuid, string $object, array $meta): object {
		return new class ($uuid, $object, $meta) {

			public function __construct(private readonly string $uuid, private readonly string $object, private readonly array $meta) {
			}

			public function getUuid(): string {
				return $this->uuid;
			}

			public function getTitle(): string {
				return 'Fire safety';
			}

			public function getKind(): string {
				return 'advice';
			}

			public function getState(): string {
				return 'available';
			}

			public function getDueAt(): DateTimeImmutable {
				return new DateTimeImmutable(datetime: '2027-01-31T00:00:00+00:00');
			}

			public function getAssignee(): string {
				return 'adviseur';
			}

			public function getCreatedAt(): DateTimeImmutable {
				return new DateTimeImmutable(datetime: '2026-12-28T10:00:00+00:00');
			}

			public function getMetadata(): array {
				return $this->meta;
			}

			public function getObjectUuid(): string {
				return $this->object;
			}
		};
	}//end task()

	/**
	 * Each open task is a row with its kind, due date, object and metadata, asked of the engine by kind.
	 *
	 * @return void
	 */
	public function testEachOpenTaskIsARowWithItsObject(): void {
		$service = new class ([self::task(uuid: 't-1', object: 'case-1', meta: ['legacyRef' => 'adviesAanvraag/a1'])]) {

			/**
			 * @var array<int, array<int, mixed>>
			 */
			public array $asked = [];

			public function __construct(private readonly array $tasks) {
			}

			public function findOpenByKind(string $kind, int $limit): array {
				$this->asked[] = [$kind, $limit];
				return $this->tasks;
			}
		};

		$rows = $this->gateway(service: $service)->openTasksOfKind(kind: ' advice ', limit: 50);

		$this->assertSame(expected: [['advice', 50]], actual: $service->asked);
		$this->assertSame(
			expected: [
				[
					'uuid'       => 't-1',
					'title'      => 'Fire safety',
					'kind'       => 'advice',
					'state'      => 'available',
					'isTerminal' => false,
					'outcome'    => null,
					'dueAt'      => '2027-01-31',
					'assignee'   => 'adviseur',
					'createdAt'  => '2026-12-28T10:00:00+00:00',
					'decidedAt'  => '',
					'metadata'   => ['legacyRef' => 'adviesAanvraag/a1'],
					'objectUuid' => 'case-1',
				],
			],
			actual: $rows
		);
	}//end testEachOpenTaskIsARowWithItsObject()

	/**
	 * A blank kind, an absent engine and an engine without the read each answer null, not an empty list.
	 *
	 * @return void
	 */
	public function testWhenTheEngineCannotBeAskedTheAnswerIsNull(): void {
		$withRead = new class () {

			public function findOpenByKind(string $kind, int $limit): array {
				return [];
			}
		};

		$this->assertNull($this->gateway(service: $withRead)->openTasksOfKind(kind: '  '));
		$this->assertNull($this->gateway(service: null)->openTasksOfKind(kind: 'advice'));
		$this->assertNull($this->gateway(service: new class () {
		})->openTasksOfKind(kind: 'advice'));
		$this->assertSame(expected: [], actual: $this->gateway(service: $withRead)->openTasksOfKind(kind: 'advice'));
	}//end testWhenTheEngineCannotBeAskedTheAnswerIsNull()

	/**
	 * An engine that throws is a refusal: null, never a lost list read as "no open advice".
	 *
	 * @return void
	 */
	public function testAFailingEngineAnswersNull(): void {
		$failing = new class () {

			public function findOpenByKind(string $kind, int $limit): array {
				throw new RuntimeException(message: 'engine down');
			}
		};

		$this->assertNull($this->gateway(service: $failing)->openTasksOfKind(kind: 'advice'));
	}//end testAFailingEngineAnswersNull()
}//end class
