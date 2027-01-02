<?php

/**
 * Takes a deleted case type's per-role field rules off the shared case schema.
 *
 * A case type's role rules are projected onto the one `case` schema every case
 * type shares ({@see \OCA\Dossiq\Service\Access\CaseFieldRoleProjector}). A
 * publish withdraws what a case type no longer declares, but nothing publishes
 * a case type that was deleted, so its rules stayed and kept refusing writes of
 * the field on every case on the instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @spec openspec/specs/security-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseFieldRoleProjectorInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Withdraws a case type's field role rules when the case type is deleted.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/security-hardening/spec.md
 */
class CaseTypeFieldRolesWithdrawListener implements IEventListener {
	/**
	 * The delete event, by name: OpenRegister may be absent.
	 */
	public const EVENT = 'OCA\\OpenRegister\\Event\\ObjectDeletedEvent';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface        $settings   Names the case type schema.
	 * @param CaseFieldRoleProjectorInterface $fieldRoles Takes the rules off the case schema.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settings,
		private readonly CaseFieldRoleProjectorInterface $fieldRoles,
	) {
	}//end __construct()

	/**
	 * Withdraw the rules of the case type this event deleted.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (is_a($event, self::EVENT) === false || method_exists($event, 'getObject') === false) {
			return;
		}

		$caseTypeId = $this->caseTypeUuidOf(object: $event->getObject());
		if ($caseTypeId === null) {
			return;
		}

		$this->fieldRoles->withdraw(caseTypeId: $caseTypeId);
	}//end handle()

	/**
	 * The uuid of the object when it is a case type, else null.
	 *
	 * @param mixed $object What the event carries.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/security-hardening/spec.md
	 */
	private function caseTypeUuidOf(mixed $object): string|null {
		if (is_object($object) === false || method_exists($object, 'getSchema') === false || method_exists($object, 'getUuid') === false) {
			return null;
		}

		$caseTypeSchema = trim((string)$this->settings->getConfigValue(key: 'case_type_schema'));
		if ($caseTypeSchema === '' || trim((string)($object->getSchema() ?? '')) !== $caseTypeSchema) {
			return null;
		}

		return trim((string)($object->getUuid() ?? ''));
	}//end caseTypeUuidOf()
}//end class
