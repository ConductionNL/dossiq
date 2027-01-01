<?php

/**
 * Tests for queueing the message moments a case save reached.
 *
 * The listener only decides what to queue; the sending is the job's. So each
 * test asserts the exact jobs added (class and arguments) or that none were,
 * and that a failure while reading the save is a log line, never an exception
 * that would roll the case back.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\BackgroundJob\MessageMomentJob;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\MessageTemplateMomentListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Which jobs a case save queues.
 */
#[CoversClass(\OCA\Dossiq\Listener\MessageTemplateMomentListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\MessageMoments::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\QuietWrite::class)]
class MessageTemplateMomentListenerTest extends TestCase {

	/**
	 * The slug resolver.
	 *
	 * @var ObjectSchemaSlugResolverInterface&MockObject
	 */
	private ObjectSchemaSlugResolverInterface&MockObject $slugs;

	/**
	 * The case type reader.
	 *
	 * @var CaseTypeReaderInterface&MockObject
	 */
	private CaseTypeReaderInterface&MockObject $caseTypes;

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobs;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->slugs     = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$this->caseTypes = $this->createMock(CaseTypeReaderInterface::class);
		$this->jobs      = $this->createMock(IJobList::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->slugs->method('resolveFromPayload')->willReturn('case');
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return MessageTemplateMomentListener
	 */
	private function listener(): MessageTemplateMomentListener {
		return new MessageTemplateMomentListener(
			slugResolver: $this->slugs,
			caseTypes: $this->caseTypes,
			jobList: $this->jobs,
			logger: $this->logger,
		);
	}//end listener()

	/**
	 * A case entity with these fields.
	 *
	 * @param array<string, mixed> $data Its fields.
	 * @param string               $uuid Its uuid.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data, string $uuid = 'case-1'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setSchema('7');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * Record every job added.
	 *
	 * @return \ArrayObject<int, array{0: string, 1: mixed}> Filled as jobs are added.
	 */
	private function recordJobs(): \ArrayObject {
		$added = new \ArrayObject();
		$this->jobs->method('add')->willReturnCallback(
			static function (string $class, mixed $argument) use ($added): void {
				$added[] = [$class, $argument];
			}
		);
		return $added;
	}//end recordJobs()

	/**
	 * A status change on a non-final status queues one status-changed job.
	 *
	 * @return void
	 */
	public function testAStatusChangeQueuesOneJob(): void {
		$added = $this->recordJobs();
		$this->caseTypes->method('isFinalStatus')->with('st-2')->willReturn(false);

		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				$this->entity(data: ['status' => 'st-2', 'currentStatusEnteredAt' => '2026-12-07T10:00:00Z']),
				$this->entity(data: ['status' => 'st-1'])
			)
		);

		self::assertSame(
			[[MessageMomentJob::class, ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-2@2026-12-07T10:00:00Z']]],
			$added->getArrayCopy()
		);
	}//end testAStatusChangeQueuesOneJob()

	/**
	 * A status a resync replays queues no message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/quiet-resync-notifies-nobody/specs/case-notifications/spec.md
	 */
	public function testAQuietStatusChangeQueuesNothing(): void {
		$added = $this->recordJobs();
		$this->caseTypes->method('isFinalStatus')->willReturn(false);

		$quiet = new class($this->entity(data: ['status' => 'st-2', 'currentStatusEnteredAt' => '2026-12-07T10:00:00Z']), $this->entity(data: ['status' => 'st-1'])) extends ObjectUpdatedEvent {
			public function isQuiet(): bool {
				return true;
			}
		};
		$this->listener()->handle(event: $quiet);

		self::assertSame([], $added->getArrayCopy());
	}//end testAQuietStatusChangeQueuesNothing()

	/**
	 * A move onto a final status with a new decision queues all three moments, in order.
	 *
	 * @return void
	 */
	public function testAClosingSaveWithADecisionQueuesEveryMoment(): void {
		$added = $this->recordJobs();
		$this->caseTypes->method('isFinalStatus')->willReturnCallback(static fn (string $id): bool => $id === 'st-end');

		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				$this->entity(data: ['status' => 'st-end', 'decisions' => ['d-1', 'd-2']]),
				$this->entity(data: ['status' => 'st-1', 'decisions' => ['d-1']])
			)
		);

		self::assertSame(
			[
				[MessageMomentJob::class, ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-end']],
				[MessageMomentJob::class, ['caseId' => 'case-1', 'moment' => 'decision-made', 'occurrence' => 'd-2']],
				[MessageMomentJob::class, ['caseId' => 'case-1', 'moment' => 'case-closed', 'occurrence' => '']],
			],
			$added->getArrayCopy()
		);
	}//end testAClosingSaveWithADecisionQueuesEveryMoment()

	/**
	 * A save that reached no moment queues nothing.
	 *
	 * @return void
	 */
	public function testAnUnrelatedSaveQueuesNothing(): void {
		$this->jobs->expects($this->never())->method('add');

		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				$this->entity(data: ['status' => 'st-1', 'title' => 'Nieuw']),
				$this->entity(data: ['status' => 'st-1', 'title' => 'Oud'])
			)
		);
	}//end testAnUnrelatedSaveQueuesNothing()

	/**
	 * Another schema's object is left alone, and the slug is read from the new object.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$this->slugs = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$this->slugs->expects($this->once())->method('resolveFromPayload')
			->with($this->callback(static fn (array $p): bool => ($p['status'] ?? null) === 'st-2'))
			->willReturn('task');
		$this->jobs->expects($this->never())->method('add');

		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				$this->entity(data: ['status' => 'st-2']),
				$this->entity(data: ['status' => 'st-1'])
			)
		);
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * Without the object before the save there is nothing to compare: nothing is queued.
	 *
	 * @return void
	 */
	public function testWithoutTheOldObjectNothingIsQueued(): void {
		$this->jobs->expects($this->never())->method('add');

		$this->listener()->handle(event: new ObjectUpdatedEvent($this->entity(data: ['status' => 'st-2'])));
	}//end testWithoutTheOldObjectNothingIsQueued()

	/**
	 * An old object that cannot be read counts as unknown: nothing is queued.
	 *
	 * @return void
	 */
	public function testAnUnreadableOldObjectQueuesNothing(): void {
		$this->jobs->expects($this->never())->method('add');
		$old = $this->createMock(ObjectEntity::class);
		$old->method('jsonSerialize')->willThrowException(new RuntimeException('broken'));

		$this->listener()->handle(event: new ObjectUpdatedEvent($this->entity(data: ['status' => 'st-2']), $old));
	}//end testAnUnreadableOldObjectQueuesNothing()

	/**
	 * An unreadable new object is skipped before the slug is even asked.
	 *
	 * @return void
	 */
	public function testAnUnreadableNewObjectIsSkipped(): void {
		$this->slugs = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$this->slugs->expects($this->never())->method('resolveFromPayload');
		$this->jobs->expects($this->never())->method('add');
		$new = $this->createMock(ObjectEntity::class);
		$new->method('jsonSerialize')->willThrowException(new RuntimeException('broken'));

		$this->listener()->handle(event: new ObjectUpdatedEvent($new, $this->entity(data: ['status' => 'st-1'])));
	}//end testAnUnreadableNewObjectIsSkipped()

	/**
	 * A case without an id queues nothing.
	 *
	 * @return void
	 */
	public function testACaseWithoutAnIdQueuesNothing(): void {
		$this->jobs->expects($this->never())->method('add');
		$new = $this->createMock(ObjectEntity::class);
		$new->method('jsonSerialize')->willReturn(['status' => 'st-2']);

		$this->listener()->handle(event: new ObjectUpdatedEvent($new, $this->entity(data: ['status' => 'st-1'])));
	}//end testACaseWithoutAnIdQueuesNothing()

	/**
	 * The uuid stands in for a missing id.
	 *
	 * @return void
	 */
	public function testTheUuidStandsInForAMissingId(): void {
		$added = $this->recordJobs();
		$new = $this->createMock(ObjectEntity::class);
		$new->method('jsonSerialize')->willReturn(['uuid' => 'case-u', 'status' => 'st-2']);

		$this->listener()->handle(event: new ObjectUpdatedEvent($new, $this->entity(data: ['status' => 'st-1'])));

		self::assertSame('case-u', $added[0][1]['caseId']);
	}//end testTheUuidStandsInForAMissingId()

	/**
	 * A failing job list is a warning, never an exception.
	 *
	 * @return void
	 */
	public function testAFailingQueueIsLoggedNotThrown(): void {
		$this->jobs->method('add')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('could not be queued'), ['error' => 'db down']);

		$this->listener()->handle(
			event: new ObjectUpdatedEvent(
				$this->entity(data: ['status' => 'st-2']),
				$this->entity(data: ['status' => 'st-1'])
			)
		);
	}//end testAFailingQueueIsLoggedNotThrown()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnyOtherEventIsIgnored(): void {
		$this->slugs = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$this->slugs->expects($this->never())->method('resolveFromPayload');
		$this->jobs->expects($this->never())->method('add');

		$this->listener()->handle(event: new ObjectCreatedEvent($this->entity(data: ['status' => 'st-2'])));
	}//end testAnyOtherEventIsIgnored()
}//end class
