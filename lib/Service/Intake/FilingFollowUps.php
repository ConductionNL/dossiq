<?php

/**
 * What linking a message to a case may also do (board DqLinkToCase).
 *
 * The Link to case dialog offers two choices under "When linking": put the
 * sender on the case as a party when they are not on it yet, and tell the
 * case's handler a message was added. Both run after the message is filed;
 * neither undoes the filing when it cannot be done.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use DateTime;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\FilingFollowUpsInterface;
use OCA\Dossiq\Notification\Notifier;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ReadsConfiguredSource;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager;
use Override;

/**
 * Puts a message's sender on the case and tells its handler.
 *
 * @spec openspec/specs/case-email-integration/spec.md
 */
class FilingFollowUps implements FilingFollowUpsInterface {
	use SearchesObjects;
	use ReadsConfiguredSource;

	/**
	 * The generic roles a sender may take on a case, first fit first.
	 */
	private const SENDER_ROLES = ['stakeholder', 'contact'];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Schema slug bridge.
	 * @param IManager        $notifications   Nextcloud's notification manager.
	 * @param IFactory        $l10nFactory     The handler's language.
	 * @param IUserManager    $users           The handler as a user, for their language.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IManager $notifications,
		private readonly IFactory $l10nFactory,
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Put the sender on the case as a party, unless they already are one.
	 *
	 * @param string $caseId  The case.
	 * @param string $address The sender's address.
	 * @param string $name    The sender's name, '' when the message gave none.
	 *
	 * @return string `added`, `already`, or `no_role_type` when the case type has no party role to give.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	#[Override]
	public function addSenderAsParty(string $caseId, string $address, string $name): string {
		$target = $this->roleTarget(caseId: $caseId, address: $address);
		if ($target === null) {
			return 'no_role_type';
		}

		[$roles, $party] = $target;
		if ($this->isParty(roles: $roles, party: $party) === true) {
			return 'already';
		}

		$party['name'] = self::labelOf(name: $name, address: $address);

		return $this->addParty(roles: $roles, party: $party);
	}//end addSenderAsParty()

	/**
	 * The role source and the party to add, or null when either source is missing or the address is empty.
	 *
	 * @param string $caseId  The case.
	 * @param string $address The sender's address.
	 *
	 * @return array{0: array{0: object, 1: string, 2: string}, 1: array{case: string, participant: string, caseType: string}}|null
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function roleTarget(string $caseId, string $address): ?array {
		$participant = 'mailto:' . strtolower(trim($address));
		$roles = $this->configuredSource(schemaKey: 'role_schema');
		$caseRow = $this->caseOf(caseId: $caseId);
		if ($roles === null || $caseRow === null || $participant === 'mailto:') {
			return null;
		}

		$caseTypeId = (new ReferenceId())->idOf(value: ($caseRow['caseType'] ?? null));

		return [$roles, ['case' => $caseId, 'participant' => $participant, 'caseType' => $caseTypeId]];
	}//end roleTarget()

	/**
	 * Whether the participant already holds a role on the case.
	 *
	 * @param array{0: object, 1: string, 2: string}       $roles The role source.
	 * @param array{case: string, participant: string, caseType: string} $party The case and the participant.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function isParty(array $roles, array $party): bool {
		[$objectService, $register, $schema] = $roles;
		$existing = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['case' => $party['case'], '_limit' => 200]
		);
		foreach ($existing as $role) {
			if (strtolower((string)($role['participant'] ?? '')) === $party['participant']) {
				return true;
			}
		}

		return false;
	}//end isParty()

	/**
	 * Save the party under the case type's sender role type.
	 *
	 * @param array{0: object, 1: string, 2: string}                                  $roles The role source.
	 * @param array{case: string, participant: string, caseType: string, name: string} $party The party to add.
	 *
	 * @return string `added`, or `no_role_type` when the case type has no sender role type.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private function addParty(array $roles, array $party): string {
		$roleType = $this->senderRoleType(caseTypeId: $party['caseType']);
		if ($roleType === '') {
			return 'no_role_type';
		}

		$row = ['name' => $party['name'], 'roleType' => $roleType, 'case' => $party['case'], 'participant' => $party['participant']];
		$this->saveObjectAsArray(
			objectService: $roles[0],
			write: new ObjectWrite(register: $roles[1], schema: $roles[2], object: $row)
		);

		return 'added';
	}//end addParty()

	/**
	 * The party's name: the sender's name, else their address.
	 *
	 * @param string $name    The sender's name, '' when the message gave none.
	 * @param string $address The sender's address.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private static function labelOf(string $name, string $address): string {
		$label = trim($name);
		if ($label === '') {
			return trim($address);
		}

		return $label;
	}//end labelOf()

	/**
	 * Tell the case's handler a message was linked to it, unless the handler linked it.
	 *
	 * @param string $caseId   The case.
	 * @param string $callerId Who linked the message.
	 * @param string $sender   The sender, by name or address.
	 * @param string $subject  The message's subject.
	 *
	 * @return string `notified`, or `none` when there is no other handler to tell.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	#[Override]
	public function notifyHandler(string $caseId, string $callerId, string $sender, string $subject): string {
		$case = $this->caseOf(caseId: $caseId);
		$handler = trim((string)($case['assignee'] ?? ''));
		if ($handler === '' || $handler === $callerId) {
			return 'none';
		}

		$l = $this->l10nFactory->get(AppIdentity::APP_ID, $this->l10nFactory->getUserLanguage($this->users->get($handler)));
		$this->notify(
			to: ['handler' => $handler, 'caseId' => $caseId],
			message: $l->t('A message from %1$s was linked to this case: %2$s', [$sender, $subject])
		);

		return 'notified';
	}//end notifyHandler()

	/**
	 * Send the handler a case notification carrying one message.
	 *
	 * @param array{handler: string, caseId: string} $to      The handler's uid and the case UUID.
	 * @param string                                 $message The message, in the handler's language.
	 *
	 * @return void
	 */
	private function notify(array $to, string $message): void {
		$notification = $this->notifications->createNotification();
		$notification->setApp(AppIdentity::APP_ID)
			->setUser($to['handler'])
			->setDateTime(new DateTime())
			->setObject('case', $to['caseId'])
			->setSubject(Notifier::SUBJECT_CASE_ROLE_NOTIFIED, ['message' => $message]);
		$this->notifications->notify($notification);
	}//end notify()

	/**
	 * The case, or null when it cannot be read.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<string, mixed>|null
	 */
	private function caseOf(string $caseId): ?array {
		$source = $this->configuredSource(schemaKey: 'case_schema');
		if ($source === null) {
			return null;
		}

		[$objectService, $register, $schema] = $source;

		return $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $caseId);
	}//end caseOf()

	/**
	 * The case type's role type a sender takes on its cases, or '' when it has none.
	 *
	 * @param string $caseTypeId The case type.
	 *
	 * @return string The role type id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function senderRoleType(string $caseTypeId): string {
		$source = $this->configuredSource(schemaKey: 'role_type_schema');
		if ($source === null || $caseTypeId === '') {
			return '';
		}

		[$objectService, $register, $schema] = $source;
		$types = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['caseType' => $caseTypeId, '_limit' => 100]
		);

		return self::senderRoleOf(types: $types);
	}//end senderRoleType()

	/**
	 * The first role type, in SENDER_ROLES order, whose generic role a sender takes; '' when none does.
	 *
	 * @param array<int, array<string, mixed>> $types The case type's role types.
	 *
	 * @return string The role type id.
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	private static function senderRoleOf(array $types): string {
		foreach (self::SENDER_ROLES as $generic) {
			foreach ($types as $type) {
				if (($type['genericRole'] ?? '') === $generic) {
					return (string)($type['id'] ?? (new ReferenceId())->idOf(value: ($type['@self'] ?? null)));
				}
			}
		}

		return '';
	}//end senderRoleOf()
}//end class
