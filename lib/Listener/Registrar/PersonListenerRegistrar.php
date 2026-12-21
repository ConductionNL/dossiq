<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CaseReadStateTriggersListener;
use OCA\Dossiq\Listener\CaseSchemaVocabularyListener;
use OCA\Dossiq\Listener\CoApplicantSeatListener;
use OCA\Dossiq\Listener\PersonLinkListener;
use OCA\Dossiq\Listener\RoleGenericRoleStampListener;
use OCA\Dossiq\Listener\RoleHolderUidStampListener;
use OCA\Dossiq\Listener\RoleRowPartyLinkListener;
use OCA\Dossiq\Listener\RoleTypeVocabularyListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\PersonLinkedEvent;
use OCA\OpenRegister\Event\PersonLinkUpdatedEvent;
use OCA\OpenRegister\Event\PersonUnlinkedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Hears OpenRegister's person links, so a person on a case becomes a role record,
 * and the role type saves, so the roles a person can hold stay current.
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-001-a-person-linked-to-a-case-shall-become-a-role-record-on-that-case
 */
class PersonListenerRegistrar {

	/**
	 * The three events a person link raises.
	 */
	public const PERSON_EVENTS = [
		PersonLinkedEvent::class,
		PersonLinkUpdatedEvent::class,
		PersonUnlinkedEvent::class,
	];

	/**
	 * The events after which a role type may have changed the link vocabulary.
	 */
	public const ROLE_TYPE_EVENTS = [
		ObjectCreatedEvent::class,
		ObjectUpdatedEvent::class,
		ObjectDeletedEvent::class,
	];

	/**
	 * The events after which a role row may name a party its case does not link yet.
	 */
	public const ROLE_ROW_EVENTS = [
		ObjectCreatedEvent::class,
		ObjectUpdatedEvent::class,
	];

	/**
	 * The pre-persist events on which a role row takes its role type's generic role.
	 */
	public const ROLE_ROW_SAVE_EVENTS = [
		ObjectCreatingEvent::class,
		ObjectUpdatingEvent::class,
	];

	/**
	 * Register the person-link listener for all three, and the vocabulary
	 * listener for every role type save and delete.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-the-case/spec.md#requirement-req-poc-001-a-person-linked-to-a-case-shall-become-a-role-record-on-that-case
	 * @spec openspec/specs/roles-decisions/spec.md#requirement-you-add-a-party-from-the-case-page-with-the-case-filled-in-req-role-008
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-reads-the-cases-shared-with-them-req-portal-031
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
	 */
	public function register(IRegistrationContext $context): void {
		foreach (self::PERSON_EVENTS as $event) {
			$context->registerEventListener(event: $event, listener: PersonLinkListener::class);
		}

		foreach (self::ROLE_TYPE_EVENTS as $event) {
			$context->registerEventListener(event: $event, listener: RoleTypeVocabularyListener::class);
		}

		// The other direction: a role row saved on a case links the party it names (REQ-ROLE-008).
		foreach (self::ROLE_ROW_EVENTS as $event) {
			$context->registerEventListener(event: $event, listener: RoleRowPartyLinkListener::class);
		}

		// A role row carries its role type's generic role, so the portal's
		// shared-cases join can filter on the row itself (REQ-PORTAL-031).
		foreach (self::ROLE_ROW_SAVE_EVENTS as $event) {
			(new PreSaveBlock())->register(context: $context, event: $event, listener: RoleGenericRoleStampListener::class);
		}

		// A role row carries the Nextcloud uid it binds, so the case's read rule
		// can admit that person on that case (case-role-binding-grants-read).
		foreach (self::ROLE_ROW_SAVE_EVENTS as $event) {
			(new PreSaveBlock())->register(context: $context, event: $event, listener: RoleHolderUidStampListener::class);
		}

		// A co-applicant a portal filing named sits on the received case (REQ-PORTAL-032).
		foreach ([ObjectCreatedEvent::class, IntakeListenerRegistrar::DRAFT_SENT_EVENT] as $event) {
			$context->registerEventListener(event: $event, listener: CoApplicantSeatListener::class);
		}

		// A register import rewrites the case schema's link roles to the generic ones; this puts the role types back.
		$context->registerEventListener(event: SchemaUpdatedEvent::class, listener: CaseSchemaVocabularyListener::class);

		// A case's type narrows which changes make it unread (unread-state-on-the-case 3.1b).
		// By name: the event exists only on an OpenRegister with the per-object read-state hook.
		$context->registerEventListener(event: CaseReadStateTriggersListener::EVENT, listener: CaseReadStateTriggersListener::class);
	}//end register()
}//end class
