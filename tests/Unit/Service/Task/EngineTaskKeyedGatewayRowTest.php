<?php

/**
 * Tests for EngineTaskKeyedGateway::keyedTaskRow.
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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The task under a key read as a plain row, with the case it hangs off.
 *
 * @covers \OCA\Dossiq\Service\Task\EngineTaskKeyedGateway
 * @uses   \OCA\Dossiq\Service\Task\EngineTaskGateway
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class EngineTaskKeyedGatewayRowTest extends TestCase {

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

		$container = $this->createMock(originalClassName: ContainerInterface::class);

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
	 * An engine answering one finished consultation task under one key, or refusing.
	 *
	 * @param boolean $refuses Whether the lookup throws.
	 *
	 * @return object The engine double.
	 */
	private static function engine(bool $refuses = false): object {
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
					 * The task's getCreatedAt.
					 *
					 * @return DateTimeImmutable
					 */
					public function getCreatedAt(): DateTimeImmutable {
						return new DateTimeImmutable('2026-11-01T09:00:00+00:00');
					}

					/**
					 * The task's getDecidedAt.
					 *
					 * @return ?DateTimeImmutable
					 */
					public function getDecidedAt(): ?DateTimeImmutable {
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
	}//end engine()

	/**
	 * The task under the key reads in the shape `tasksOnObject` answers, plus its case.
	 *
	 * @return void
	 */
	public function testAKeyedTaskReadsAsARow(): void {
		$row = $this->gatewayWith(service: self::engine())->keyedTaskRow(key: ' dossiq:consultation/row-1 ');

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
				'createdAt'  => '2026-11-01T09:00:00+00:00',
				'decidedAt'  => '',
				'metadata'   => ['legacyRef' => 'consultation/row-1'],
				'objectUuid' => 'case-9',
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
		$this->assertNull(actual: $this->gatewayWith(service: self::engine())->keyedTaskRow(key: 'dossiq:consultation/row-9'));
		$this->assertNull(actual: $this->gatewayWith(service: self::engine())->keyedTaskRow(key: '  '));
		$this->assertNull(actual: $this->gatewayWith(service: null)->keyedTaskRow(key: 'dossiq:consultation/row-1'));

		$failing = $this->gatewayWith(service: self::engine(refuses: true));
		$this->assertNull(actual: $failing->keyedTaskRow(key: 'dossiq:consultation/row-1'));
		$this->assertSame(expected: 'engine down', actual: $failing->lastError());
	}//end testNoTaskReadsAsNull()
}//end class
