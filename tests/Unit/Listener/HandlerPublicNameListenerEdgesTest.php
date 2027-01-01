<?php

/**
 * HandlerPublicNameListener edge-case unit tests
 *
 * The event side of the listener: events it ignores, a payload it cannot
 * read, objects of another schema, the create and update events, and the
 * write that only happens when the name changes. Plus the name lookup's
 * non-string and whitespace assignees and its strict opt-in.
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
 * @spec openspec/changes/archive/2026-12-07-handler-public-name/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\HandlerPublicNameListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge cases of HandlerPublicNameListener.
 */
#[CoversClass(\OCA\Dossiq\Listener\HandlerPublicNameListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class HandlerPublicNameListenerEdgesTest extends TestCase {

	/**
	 * The settings mock; the case schema is "case".
	 *
	 * @var SettingsServiceInterface&MockObject
	 */
	private SettingsServiceInterface $settingsService;

	/**
	 * The user manager mock; sanne is called "Sanne Verhoeven".
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $users;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The listener under test.
	 *
	 * @var HandlerPublicNameListener
	 */
	private HandlerPublicNameListener $listener;

	/**
	 * Build the listener.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsServiceInterface::class);
		$this->settingsService->method('getConfigValue')
			->willReturnCallback(static fn (string $key): string => ($key === 'case_schema') ? 'case' : '');

		$sanne = $this->createMock(IUser::class);
		$sanne->method('getDisplayName')->willReturn(' Sanne Verhoeven ');
		$this->users = $this->createMock(IUserManager::class);
		$this->users->method('get')
			->willReturnCallback(static fn (string $uid): ?IUser => ($uid === 'sanne') ? $sanne : null);

		$this->logger = $this->createMock(LoggerInterface::class);

		$this->listener = new HandlerPublicNameListener(
			settingsService: $this->settingsService,
			users: $this->users,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * An object of the given schema carrying the given data.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object data.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setSchema($schema);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * An event that is neither a create nor an update is left alone.
	 *
	 * @return void
	 */
	public function testOtherEventsAreIgnored(): void {
		$this->settingsService->expects($this->never())->method('getConfigValue');
		$this->users->expects($this->never())->method('get');

		$this->listener->handle(new Event());
	}//end testOtherEventsAreIgnored()

	/**
	 * A payload that cannot be read is logged at debug level and the save is untouched.
	 *
	 * @return void
	 */
	public function testAnUnreadablePayloadIsLoggedAndSkipped(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willThrowException(new RuntimeException('broken'));
		$event = new ObjectCreatingEvent(object: $entity);

		$this->logger->expects($this->once())
			->method('debug')
			->with('Dossiq: the handler public name listener could not read the payload: broken');
		$this->settingsService->expects($this->never())->method('getConfigValue');

		$this->listener->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnUnreadablePayloadIsLoggedAndSkipped()

	/**
	 * An object of another schema gets no name, even with an opted-in assignee.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent(
			object: self::entity(schema: 'task', data: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => true])
		);
		$this->users->expects($this->never())->method('get');

		$this->listener->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * A created case of an opted-in team gets its handler's name, beside the modified data already there.
	 *
	 * @return void
	 */
	public function testACreatedCaseGetsTheHandlersName(): void {
		$event = new ObjectCreatingEvent(
			object: self::entity(schema: 'case', data: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => true])
		);
		$event->setModifiedData(['other' => 'kept']);

		$this->listener->handle($event);

		$this->assertSame(['other' => 'kept', 'assigneePublicName' => 'Sanne Verhoeven'], $event->getModifiedData());
	}//end testACreatedCaseGetsTheHandlersName()

	/**
	 * An updated case reads its new object, and modified data overrides the payload.
	 *
	 * @return void
	 */
	public function testAnUpdateReadsTheNewObjectAndTheModifiedData(): void {
		$event = new ObjectUpdatingEvent(
			newObject: self::entity(schema: 'case', data: ['assignee' => 'sanne', 'assigneePublicName' => 'Sanne Verhoeven']),
			oldObject: self::entity(schema: 'case', data: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => true]),
		);
		// The team switched the option off in this save: the name comes off.
		$event->setModifiedData(['assignedGroupPublishesHandlerName' => false]);

		$this->listener->handle($event);

		$this->assertSame(
			['assignedGroupPublishesHandlerName' => false, 'assigneePublicName' => ''],
			$event->getModifiedData()
		);
	}//end testAnUpdateReadsTheNewObjectAndTheModifiedData()

	/**
	 * A case that already carries the right name is not written again.
	 *
	 * @return void
	 */
	public function testAnUnchangedNameIsNotWritten(): void {
		$event = $this->getMockBuilder(ObjectUpdatingEvent::class)
			->setConstructorArgs([
				self::entity(
					schema: 'case',
					data: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => true, 'assigneePublicName' => 'Sanne Verhoeven']
				),
			])
			->onlyMethods(['setModifiedData'])
			->getMock();
		$event->expects($this->never())->method('setModifiedData');

		$this->listener->handle($event);
	}//end testAnUnchangedNameIsNotWritten()

	/**
	 * A case without a name and without an opt-in is not written either ('' equals absent).
	 *
	 * @return void
	 */
	public function testAnAbsentNameEqualsNoName(): void {
		$event = $this->getMockBuilder(ObjectCreatingEvent::class)
			->setConstructorArgs([self::entity(schema: 'case', data: ['assignee' => 'sanne'])])
			->onlyMethods(['setModifiedData'])
			->getMock();
		$event->expects($this->never())->method('setModifiedData');

		$this->listener->handle($event);
	}//end testAnAbsentNameEqualsNoName()

	/**
	 * Only a boolean true opts in; a non-string, blank or unknown assignee has no name; the uid is trimmed.
	 *
	 * @return void
	 */
	public function testTheNameLookupEdges(): void {
		$this->assertSame('', $this->listener->publicName(case: ['assignee' => 'sanne', 'assignedGroupPublishesHandlerName' => 1]));
		$this->assertSame('', $this->listener->publicName(case: ['assignee' => 42, 'assignedGroupPublishesHandlerName' => true]));
		$this->assertSame('', $this->listener->publicName(case: ['assignee' => '   ', 'assignedGroupPublishesHandlerName' => true]));
		$this->assertSame('', $this->listener->publicName(case: ['assignee' => 'gone', 'assignedGroupPublishesHandlerName' => true]));
		$this->assertSame(
			'Sanne Verhoeven',
			$this->listener->publicName(case: ['assignee' => ' sanne ', 'assignedGroupPublishesHandlerName' => true])
		);
	}//end testTheNameLookupEdges()
}//end class
