<?php

/**
 * Dossiq role generic-role stamp listener.
 *
 * Copies the generic role of a role row's role type onto the row itself, in
 * the same save. The citizen portal's "Gedeelde zaken" collection joins over
 * role rows and filters on a field OF THE JOIN ROW (portaliq's `via.when`):
 * it cannot follow the `roleType` reference, so the generic role has to be on
 * the row. Only a row whose `genericRole` is `co_initiator` opens a case to
 * the resident its `portalSubject` names.
 *
 * THE VALUE IS STAMPED, NEVER TYPED. Whatever a save carries in
 * `genericRole` is replaced by the role type's own, and a row whose role type
 * cannot be read, or has no generic role, gets none. That keeps the portal
 * grant a fact about the role type an administrator configured, not a field
 * anybody writing a role row can fill in, and it fails closed: no generic
 * role, no shared case.
 *
 * This runs on OpenRegister's PRE-persist events, so the stamp lands in the
 * same save as the row; a post-persist stamp would be a second write.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stamps a role row with its role type's generic role.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
 */
class RoleGenericRoleStampListener implements IEventListener {
	use SearchesObjects;

	/**
	 * The check named in the log when a payload cannot be read.
	 */
	private const PAYLOAD_CHECK = 'role generic-role stamp';

	/**
	 * The field stamped on the role row.
	 */
	public const FIELD = 'genericRole';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The register and the role and role type schemas.
	 * @param LoggerInterface          $logger          Says why a role type could not be read.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Stamp the role row a create or an update is about to save.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->stamp(...));
	}//end handle()

	/**
	 * Write the role type's generic role into the save of a role row.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 */
	private function stamp(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: self::PAYLOAD_CHECK);
		$isRole  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: $this->settingsService->getConfigValue('role_schema')
		);
		if ($payload === null || $isRole === false) {
			return;
		}

		$modified = $event->getModifiedData();
		$roleType = trim((string)(array_merge($payload, $modified)['roleType'] ?? ''));

		$event->setModifiedData(array_merge($modified, [self::FIELD => $this->genericRoleOf(roleTypeId: $roleType)]));
	}//end stamp()

	/**
	 * The generic role of a role type, or null when it has none or cannot be read.
	 *
	 * Read as the system: the role types are configuration, and a resident's
	 * session that seats a co-applicant may not read them, which would
	 * otherwise strip the generic role from a row that should carry it.
	 *
	 * @param string $roleTypeId The role type uuid, '' when the row names none.
	 *
	 * @return string|null The generic role.
	 */
	private function genericRoleOf(string $roleTypeId): ?string {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('role_type_schema');
		if ($objectService === null || in_array('', [$roleTypeId, $register, $schema], true) === true) {
			return null;
		}

		$roleType = $this->readRoleType(objectService: $objectService, ids: [$roleTypeId, $register, $schema]);

		return self::genericOf(roleType: $roleType);
	}//end genericRoleOf()

	/**
	 * The generic role a role type carries, or null when it carries none.
	 *
	 * @param array<string, mixed>|null $roleType The role type, null when it could not be read.
	 *
	 * @return string|null The generic role.
	 */
	private static function genericOf(?array $roleType): ?string {
		$generic = trim((string)(($roleType ?? [])[self::FIELD] ?? ''));

		if ($generic === '') {
			return null;
		}

		return $generic;
	}//end genericOf()

	/**
	 * Read a role type as the system, or null when it is gone or cannot be read.
	 *
	 * @param object             $objectService The object service.
	 * @param array<int, string> $ids           The role type uuid, the register and the role type schema.
	 *
	 * @return array<string, mixed>|null The role type.
	 */
	private function readRoleType(object $objectService, array $ids): ?array {
		try {
			// Unscoped: on a portal filing the anonymous evaluation scope
			// outranks runAsSystem() and a scoped read finds no role type.
			return $this->runAsSystemIfAvailable(
				objectService: $objectService,
				operation: fn (): ?array => $this->findRoleType(objectService: $objectService, ids: $ids)
			);
		} catch (DoesNotExistException) {
			return null;
		} catch (Throwable $e) {
			return $this->unreadable(roleTypeId: $ids[0], error: $e);
		}
	}//end readRoleType()

	/**
	 * Note a role type that could not be read: the row carries no generic role.
	 *
	 * @param string    $roleTypeId The role type uuid.
	 * @param Throwable $error      Why it could not be read.
	 *
	 * @return array<string, mixed>|null Always null.
	 */
	private function unreadable(string $roleTypeId, Throwable $error): ?array {
		$this->logger->warning(
			'Dossiq: the role type of a role row could not be read, the row carries no generic role',
			['roleType' => $roleTypeId, 'exception' => $error->getMessage()]
		);

		return null;
	}//end unreadable()

	/**
	 * Find a role type, unscoped.
	 *
	 * @param object             $objectService The object service.
	 * @param array<int, string> $ids           The role type uuid, the register and the role type schema.
	 *
	 * @return array<string, mixed>|null The role type, null when the object cannot be turned into an array.
	 */
	private function findRoleType(object $objectService, array $ids): ?array {
		return $this->objectToArrayOrNull(
			value: $objectService->find(
				id: $ids[0],
				options: new ObjectFindOptions(register: $ids[1], schema: $ids[2]),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end findRoleType()
}//end class
