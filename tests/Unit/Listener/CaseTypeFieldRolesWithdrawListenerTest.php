<?php

/**
 * CaseTypeFieldRolesWithdrawListener unit tests
 *
 * Deleting a case type takes its per-role field rules off the case schema;
 * any other object or event leaves them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CaseTypeFieldRolesWithdrawListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for withdrawing a deleted case type's field role rules.
 */
#[CoversClass(\OCA\Dossiq\Listener\CaseTypeFieldRolesWithdrawListener::class)]
class CaseTypeFieldRolesWithdrawListenerTest extends TestCase {

	/**
	 * The listener with case types in schema 65.
	 *
	 * @param CaseFieldRoleProjectorInterface $fieldRoles The projector double.
	 * @param string                          $schema     The configured case type schema.
	 *
	 * @return CaseTypeFieldRolesWithdrawListener
	 */
	private function listener(CaseFieldRoleProjectorInterface $fieldRoles, string $schema = '65'): CaseTypeFieldRolesWithdrawListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['case_type_schema' => $schema][$key] ?? ''
		);

		return new CaseTypeFieldRolesWithdrawListener(settings: $settings, fieldRoles: $fieldRoles);
	}//end listener()

	/**
	 * An object of the given schema and uuid.
	 *
	 * @param string $schema The schema id.
	 * @param string $uuid   The object uuid.
	 *
	 * @return ObjectEntity
	 */
	private function objectOf(string $schema, string $uuid = 'ct-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schema);
		$object->setUuid($uuid);

		return $object;
	}//end objectOf()

	/**
	 * Deleting a case type withdraws its rules by its uuid.
	 *
	 * @return void
	 */
	public function testADeletedCaseTypeIsWithdrawn(): void {
		$fieldRoles = $this->createMock(originalClassName: CaseFieldRoleProjectorInterface::class);
		$fieldRoles->expects($this->once())->method('withdraw')->with('ct-1')->willReturn(true);

		$this->listener(fieldRoles: $fieldRoles)->handle(new ObjectDeletedEvent($this->objectOf(schema: '65')));
	}//end testADeletedCaseTypeIsWithdrawn()

	/**
	 * Another schema's delete, an update, a plain event or no configured schema withdraws nothing.
	 *
	 * @return void
	 */
	public function testAnythingElseWithdrawsNothing(): void {
		$fieldRoles = $this->createMock(originalClassName: CaseFieldRoleProjectorInterface::class);
		$fieldRoles->expects($this->never())->method('withdraw');

		$listener = $this->listener(fieldRoles: $fieldRoles);
		$listener->handle(new ObjectDeletedEvent($this->objectOf(schema: '66')));
		$listener->handle(new ObjectUpdatedEvent($this->objectOf(schema: '65'), $this->objectOf(schema: '65')));
		$listener->handle(new Event());
		$this->listener(fieldRoles: $fieldRoles, schema: '')->handle(new ObjectDeletedEvent($this->objectOf(schema: '')));
	}//end testAnythingElseWithdrawsNothing()
}//end class
