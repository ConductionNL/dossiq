<?php

/**
 * Tests for RoleHandoverListener.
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
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\BackgroundJob\RoleHandoverJob;
use OCA\Dossiq\Listener\RoleHandoverListener;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

/**
 * A changed role assignment queues the handover of its role, and nothing else does.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class RoleHandoverListenerTest extends TestCase {

	/**
	 * The listener, with a resolver that names every payload the given slug.
	 *
	 * @param string   $slug    The slug the resolver answers.
	 * @param IJobList $jobList The job list.
	 *
	 * @return RoleHandoverListener
	 */
	private function listener(string $slug, IJobList $jobList): RoleHandoverListener {
		$resolver = $this->createMock(ObjectSchemaSlugResolver::class);
		$resolver->method('resolveFromPayload')->willReturn($slug);

		return new RoleHandoverListener(jobList: $jobList, slugResolver: $resolver);
	}//end listener()

	/**
	 * An entity carrying one payload.
	 *
	 * @param array<string, mixed> $object The payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $object): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('a1');
		$entity->setObject($object);

		return $entity;
	}//end entity()

	/**
	 * A created and an updated assignment each queue the handover of the role they name.
	 *
	 * @return void
	 */
	public function testAChangedAssignmentQueuesItsRole(): void {
		$queued  = [];
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			static function (string $job, mixed $argument) use (&$queued): void {
				$queued[] = [$job, $argument];
			}
		);
		$listener = $this->listener(slug: 'medewerkerRolToewijzing', jobList: $jobList);

		$listener->handle(new ObjectCreatedEvent($this->entity(['userId' => 'frank', 'roleId' => ' rol-manager '])));
		$listener->handle(new ObjectUpdatedEvent($this->entity(['userId' => 'carol', 'roleId' => 'rol-hoofd-vv', 'validUntil' => '2026-12-23']), $this->entity(['userId' => 'carol', 'roleId' => 'rol-hoofd-vv'])));

		self::assertSame(
			[
				[RoleHandoverJob::class, ['roleId' => 'rol-manager']],
				[RoleHandoverJob::class, ['roleId' => 'rol-hoofd-vv']],
			],
			$queued
		);
	}//end testAChangedAssignmentQueuesItsRole()

	/**
	 * Another schema, an assignment without a role, or another event queue nothing.
	 *
	 * @return void
	 */
	public function testOtherObjectsAndEventsQueueNothing(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		$this->listener(slug: 'case', jobList: $jobList)->handle(new ObjectCreatedEvent($this->entity(['roleId' => 'rol-manager'])));

		$assignments = $this->listener(slug: 'medewerkerRolToewijzing', jobList: $jobList);
		$assignments->handle(new ObjectCreatedEvent($this->entity(['userId' => 'frank', 'roleId' => '  '])));
		$assignments->handle(new Event());
	}//end testOtherObjectsAndEventsQueueNothing()

	/**
	 * An assignment moved to another role queues both roles; a deleted assignment queues the role it held.
	 *
	 * @return void
	 */
	public function testAMovedOrDeletedAssignmentQueuesTheRoleItLeft(): void {
		$queued  = [];
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			static function (string $job, mixed $argument) use (&$queued): void {
				$queued[] = $argument['roleId'];
			}
		);
		$listener = $this->listener(slug: 'medewerkerRolToewijzing', jobList: $jobList);

		$listener->handle(new ObjectUpdatedEvent($this->entity(['userId' => 'carol', 'roleId' => 'rol-hoofd-vv']), $this->entity(['userId' => 'carol', 'roleId' => 'rol-manager'])));
		self::assertSame(['rol-hoofd-vv', 'rol-manager'], $queued);

		$queued = [];
		$listener->handle(new ObjectDeletedEvent($this->entity(['userId' => 'carol', 'roleId' => 'rol-manager'])));
		self::assertSame(['rol-manager'], $queued);
	}//end testAMovedOrDeletedAssignmentQueuesTheRoleItLeft()
}//end class
