<?php

/**
 * MilestoneStallTimerListener edge tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\MilestoneStallActsInterface;
use OCA\Dossiq\Kernel\Contracts\MilestoneStallTimerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\MilestoneStallTimerListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Other events, a case reference given as an object, and a failing sync.
 */
#[CoversClass(\OCA\Dossiq\Listener\MilestoneStallTimerListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class MilestoneStallTimerListenerCoverageTest extends TestCase {

	/**
	 * The acts.
	 *
	 * @var MilestoneStallActsInterface&MockObject
	 */
	private MilestoneStallActsInterface $acts;

	/**
	 * The timer.
	 *
	 * @var MilestoneStallTimerInterface&MockObject
	 */
	private MilestoneStallTimerInterface $timer;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The listener: case schema 3, milestone record schema 5.
	 *
	 * @return MilestoneStallTimerListener
	 */
	private function listener(): MilestoneStallTimerListener {
		$this->acts = $this->createMock(originalClassName: MilestoneStallActsInterface::class);
		$this->timer = $this->createMock(originalClassName: MilestoneStallTimerInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['case_schema' => '3', 'milestone_record_schema' => '5'][$key] ?? '')
		);

		return new MilestoneStallTimerListener(settingsService: $settings, timer: $this->timer, acts: $this->acts, logger: $this->logger);
	}//end listener()

	/**
	 * A milestone record entity.
	 *
	 * @param array<string, mixed> $data Its fields.
	 *
	 * @return ObjectEntity
	 */
	private function record(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('rec-1');
		$entity->setSchema('5');
		$entity->setObject($data);

		return $entity;
	}//end record()

	/**
	 * An event that carries no saved object is ignored.
	 *
	 * @return void
	 */
	public function testOtherEventIsIgnored(): void {
		$listener = $this->listener();
		$this->timer->expects($this->never())->method('sync');
		$this->acts->expects($this->never())->method('find');
		$this->logger->expects($this->never())->method('warning');

		$listener->handle(event: new Event());
	}//end testOtherEventIsIgnored()

	/**
	 * A record whose case is an object re-syncs that case by its id.
	 *
	 * @return void
	 */
	public function testCaseReferenceObjectIsFlattened(): void {
		$listener = $this->listener();
		$this->acts->expects($this->once())->method('find')->with('case-7')->willReturn(['id' => 'case-7']);
		$this->timer->expects($this->once())->method('sync')->with(['id' => 'case-7'])->willReturn(MilestoneStallTimerInterface::ARMED);
		$this->acts->expects($this->never())->method('notifyIfStalled');

		$listener->handle(event: new ObjectCreatedEvent($this->record(data: ['case' => ['id' => 'case-7']])));
	}//end testCaseReferenceObjectIsFlattened()

	/**
	 * A failing sync is logged, not thrown.
	 *
	 * @return void
	 */
	public function testFailingSyncIsLogged(): void {
		$listener = $this->listener();
		$this->acts->method('find')->willReturn(['id' => 'case-1']);
		$this->timer->method('sync')->willThrowException(new RuntimeException('engine down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with('Dossiq milestone: the stall timer could not be synced: engine down');

		$listener->handle(event: new ObjectCreatedEvent($this->record(data: ['case' => 'case-1'])));
	}//end testFailingSyncIsLogged()
}//end class
