<?php

/**
 * RoleGenericRoleStampListener Unit Tests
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
use OCA\Dossiq\Listener\RoleGenericRoleStampListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A role row being saved carries its role type's generic role, whatever the
 * save typed; a role type that cannot be read or has none leaves the row
 * without one; another schema is left alone.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
 */
#[CoversClass(\OCA\Dossiq\Listener\RoleGenericRoleStampListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\PreSaveCheck::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class RoleGenericRoleStampListenerTest extends TestCase {

	/**
	 * The role schema id.
	 *
	 * @var string
	 */
	private const ROLE_SCHEMA = '12';

	/**
	 * The role types the fake store holds, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $roleTypes = [
		'rt-co' => ['name' => 'Mede-aanvrager', 'genericRole' => 'co_initiator'],
		'rt-stake' => ['name' => 'Belanghebbende', 'genericRole' => 'stakeholder'],
		'rt-none' => ['name' => 'Zonder generieke rol'],
	];

	/**
	 * Whether the fake store fails to read.
	 *
	 * @var bool
	 */
	private bool $readThrows = false;

	/**
	 * Whether the fake store answers that the role type no longer exists.
	 *
	 * @var bool
	 */
	private bool $roleTypeGone = false;

	/**
	 * Role type reads made with RBAC or tenancy applied.
	 *
	 * @var int
	 */
	public int $scopedReads = 0;

	/**
	 * The mocked settings.
	 *
	 * @var SettingsServiceInterface&MockObject
	 */
	private SettingsServiceInterface $settings;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$config = ['register' => '7', 'role_schema' => self::ROLE_SCHEMA, 'role_type_schema' => '13'];
		$this->settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$this->settings->method('getObjectService')->willReturn($this->store());
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * A fake object service reading the role types above.
	 *
	 * @return object The store.
	 */
	private function store(): object {
		$test = $this;
		return new class ($test) {
			/**
			 * @param RoleGenericRoleStampListenerTest $test The test holding the rows.
			 */
			public function __construct(private RoleGenericRoleStampListenerTest $test) {
			}

			/**
			 * @param string                 $id            The id.
			 * @param ObjectFindOptions|null $options       Where to read.
			 * @param bool                   $_rbac         Whether RBAC applies.
			 * @param bool                   $_multitenancy Whether tenancy applies.
			 *
			 * @return array<string, mixed> The row.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->test->scopedReads += (int)($_rbac || $_multitenancy);
				return $this->test->roleTypeRow(id: $id, schema: (string)($options?->schema ?? ''));
			}
		};
	}//end store()

	/**
	 * The fake store's read: a role type row, or the failures it is set up for.
	 *
	 * @param string $id     The uuid.
	 * @param string $schema The schema asked for.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @throws RuntimeException When the store is set up to fail or the row is unknown.
	 * @throws DoesNotExistException When the store is set up to have lost the role type.
	 */
	public function roleTypeRow(string $id, string $schema): array {
		if ($this->roleTypeGone === true) {
			throw new DoesNotExistException('role type ' . $id . ' is gone');
		}

		if ($this->readThrows === true || $schema !== '13' || isset($this->roleTypes[$id]) === false) {
			throw new RuntimeException('cannot read ' . $id);
		}

		return $this->roleTypes[$id];
	}//end roleTypeRow()

	/**
	 * The listener under test.
	 *
	 * @return RoleGenericRoleStampListener The listener.
	 */
	private function listener(): RoleGenericRoleStampListener {
		return new RoleGenericRoleStampListener(settingsService: $this->settings, logger: $this->logger);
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
	 * A new role row takes its role type's generic role, next to what the save already modified.
	 *
	 * @return void
	 */
	public function testANewRoleRowTakesItsRoleTypesGenericRole(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co', 'portalSubject' => 'subj-b']));
		$event->setModifiedData(['name' => 'B. de Vries']);

		$this->listener()->handle($event);

		$this->assertSame(expected: ['name' => 'B. de Vries', 'genericRole' => 'co_initiator'], actual: $event->getModifiedData());
	}//end testANewRoleRowTakesItsRoleTypesGenericRole()

	/**
	 * A generic role typed into the save is replaced by the role type's own:
	 * a stakeholder row cannot be typed into a co-applicant's grant.
	 *
	 * @return void
	 */
	public function testATypedGenericRoleIsReplaced(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-stake', 'genericRole' => 'co_initiator']));

		$this->listener()->handle($event);

		$this->assertSame(expected: ['genericRole' => 'stakeholder'], actual: $event->getModifiedData());
	}//end testATypedGenericRoleIsReplaced()

	/**
	 * An update that moves the row to another role type takes the new type's generic role.
	 *
	 * @return void
	 */
	public function testAnUpdateFollowsTheNewRoleType(): void {
		$old = $this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co', 'genericRole' => 'co_initiator']);
		$new = $this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co', 'genericRole' => 'co_initiator']);
		$event = new ObjectUpdatingEvent($new, $old);
		$event->setModifiedData(['roleType' => 'rt-stake']);

		$this->listener()->handle($event);

		$this->assertSame(expected: ['roleType' => 'rt-stake', 'genericRole' => 'stakeholder'], actual: $event->getModifiedData());
	}//end testAnUpdateFollowsTheNewRoleType()

	/**
	 * A role type without a generic role, or none named, clears it: no generic role, no shared case.
	 *
	 * @return void
	 */
	public function testNoGenericRoleClearsTheField(): void {
		$withoutGeneric = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-none', 'genericRole' => 'co_initiator']));
		$withoutType = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'genericRole' => 'co_initiator']));

		$this->listener()->handle($withoutGeneric);
		$this->listener()->handle($withoutType);

		$this->assertSame(expected: ['genericRole' => null], actual: $withoutGeneric->getModifiedData());
		$this->assertSame(expected: ['genericRole' => null], actual: $withoutType->getModifiedData());
	}//end testNoGenericRoleClearsTheField()

	/**
	 * Without a configured role type schema nothing is read and nothing is reported: no generic role.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRoleTypeSchemaIsNotReadAndNotReported(): void {
		$config = ['register' => '7', 'role_schema' => self::ROLE_SCHEMA];
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$settings->method('getObjectService')->willReturn($this->store());
		$this->readThrows = true;
		$this->logger->expects($this->never())->method('warning');
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co', 'genericRole' => 'co_initiator']));

		(new RoleGenericRoleStampListener(settingsService: $settings, logger: $this->logger))->handle($event);

		$this->assertSame(expected: ['genericRole' => null], actual: $event->getModifiedData());
	}//end testAnUnconfiguredRoleTypeSchemaIsNotReadAndNotReported()

	/**
	 * A role type that cannot be read fails closed and says so.
	 *
	 * @return void
	 */
	public function testAnUnreadableRoleTypeFailsClosed(): void {
		$this->readThrows = true;
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co', 'genericRole' => 'co_initiator']));
		$this->logger->expects($this->once())->method('warning')
			->with('Dossiq: the role type of a role row could not be read, the row carries no generic role');

		$this->listener()->handle($event);

		$this->assertSame(expected: ['genericRole' => null], actual: $event->getModifiedData());
	}//end testAnUnreadableRoleTypeFailsClosed()

	/**
	 * A role type that no longer exists leaves the row without a generic role,
	 * quietly: a deleted role type is not a read failure.
	 *
	 * @return void
	 */
	public function testADeletedRoleTypeClearsTheGenericRoleWithoutAWarning(): void {
		$this->roleTypeGone = true;
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co', 'genericRole' => 'co_initiator']));
		$this->logger->expects($this->never())->method('warning');

		$this->listener()->handle($event);

		$this->assertSame(expected: ['genericRole' => null], actual: $event->getModifiedData());
	}//end testADeletedRoleTypeClearsTheGenericRoleWithoutAWarning()

	/**
	 * The role type is read without RBAC or tenancy: on a portal filing the
	 * anonymous evaluation scope outranks runAsSystem(), and a scoped read
	 * finds nothing, so the co-applicant's row would carry no generic role.
	 *
	 * @return void
	 */
	public function testTheRoleTypeIsReadUnscoped(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['case' => 'case-1', 'roleType' => 'rt-co']));

		$this->listener()->handle($event);

		$this->assertSame(expected: 'co_initiator', actual: $event->getModifiedData()['genericRole']);
		$this->assertSame(expected: 0, actual: $this->scopedReads);
	}//end testTheRoleTypeIsReadUnscoped()

	/**
	 * An object of another schema is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent($this->entity(payload: ['roleType' => 'rt-co'], schema: '99'));

		$this->listener()->handle($event);

		$this->assertSame(expected: [], actual: $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()
}//end class
