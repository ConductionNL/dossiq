<?php

/**
 * RoleHolderUidStampListener Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\RoleHolderUidStampListener;
use OCA\Dossiq\Service\People\RoleHolderUid;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A role row being saved carries the Nextcloud uid its participant names,
 * whatever the save typed; a participant that is no Nextcloud user clears it;
 * another schema is left alone.
 *
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Listener\RoleHolderUidStampListener::class)]
#[CoversClass(\OCA\Dossiq\Service\People\RoleHolderUid::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class RoleHolderUidStampListenerTest extends TestCase {

	/**
	 * The role schema id.
	 *
	 * @var string
	 */
	private const ROLE_SCHEMA = '12';

	/**
	 * The Nextcloud users that exist.
	 *
	 * @var array<int, string>
	 */
	private const USERS = ['coordinator', 'handler'];

	/**
	 * The listener under test.
	 *
	 * @return RoleHolderUidStampListener The listener.
	 */
	private function listener(): RoleHolderUidStampListener {
		$config = ['register' => '7', 'role_schema' => self::ROLE_SCHEMA];
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => in_array($uid, self::USERS, true)
		);

		return new RoleHolderUidStampListener(
			settingsService: $settings,
			holderUid: new RoleHolderUid(users: $users),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * An entity.
	 *
	 * @param array<string, mixed> $payload The fields.
	 * @param string               $schema  The schema id.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $payload, string $schema = self::ROLE_SCHEMA): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('role-1');

		return $entity;
	}//end entity()

	/**
	 * Stamp a new row and answer what the save will write.
	 *
	 * @param array<string, mixed> $payload The row.
	 *
	 * @return array<string, mixed> The modified data.
	 */
	private function stamped(array $payload): array {
		$event = new ObjectCreatingEvent($this->entity(payload: $payload));
		$this->listener()->handle($event);

		return $event->getModifiedData();
	}//end stamped()

	/**
	 * A participant written as `user:<uid>` binds that uid.
	 *
	 * @return void
	 */
	public function testAUserReferenceBindsItsUid(): void {
		$this->assertSame(
			expected: [RoleHolderUid::FIELD => 'coordinator'],
			actual: $this->stamped(payload: ['case' => 'case-1', 'participant' => 'user:coordinator'])
		);
	}//end testAUserReferenceBindsItsUid()

	/**
	 * A bare uid binds itself.
	 *
	 * @return void
	 */
	public function testABareUidBindsItself(): void {
		$this->assertSame(
			expected: [RoleHolderUid::FIELD => 'handler'],
			actual: $this->stamped(payload: ['case' => 'case-1', 'participant' => 'handler'])
		);
	}//end testABareUidBindsItself()

	/**
	 * A contact, an e-mail address or an unknown name binds nobody, and a
	 * typed uid is not kept.
	 *
	 * @return void
	 */
	public function testANonUserParticipantBindsNobody(): void {
		foreach (['contact:5f1c', 'mirjam@example.org', 'user:nobody', '', 'user:'] as $participant) {
			$this->assertSame(
				expected: [RoleHolderUid::FIELD => null],
				actual: $this->stamped(payload: ['case' => 'case-1', 'participant' => $participant, RoleHolderUid::FIELD => 'coordinator']),
				message: $participant
			);
		}
	}//end testANonUserParticipantBindsNobody()

	/**
	 * An update that moves the role to another person moves the uid with it,
	 * next to what the save already modified.
	 *
	 * @return void
	 */
	public function testAnUpdateFollowsTheNewParticipant(): void {
		$old = $this->entity(payload: ['case' => 'case-1', 'participant' => 'user:handler', RoleHolderUid::FIELD => 'handler']);
		$new = $this->entity(payload: ['case' => 'case-1', 'participant' => 'user:handler', RoleHolderUid::FIELD => 'handler']);
		$event = new ObjectUpdatingEvent($new, $old);
		$event->setModifiedData(['participant' => 'user:coordinator']);

		$this->listener()->handle($event);

		$this->assertSame(
			expected: ['participant' => 'user:coordinator', RoleHolderUid::FIELD => 'coordinator'],
			actual: $event->getModifiedData()
		);
	}//end testAnUpdateFollowsTheNewParticipant()

	/**
	 * A row of another schema is not touched.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['participant' => 'user:coordinator'], schema: '99'));
		$this->listener()->handle($event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()
}//end class
