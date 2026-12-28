<?php

/**
 * Queues the handover of a role's open escalations when one of its assignments changes.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\RoleHandoverJob;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * A created, changed or deleted role assignment queues a handover of the open escalations of every role it names:
 * the new role, and on a change or a delete also the role the assignment held before.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class RoleHandoverListener implements IEventListener {

	/**
	 * The role assignment schema slug.
	 */
	public const SCHEMA = 'medewerkerRolToewijzing';

	/**
	 * Constructor.
	 *
	 * @param IJobList                          $jobList      Queues the handover off the request.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Tells an assignment from another object.
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
	) {
	}//end __construct()

	/**
	 * Queue the handover for every role the assignment names, before and after the event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	#[Override]
	public function handle(Event $event): void {
		foreach ($this->rolesOf(event: $event) as $roleId) {
			$this->jobList->add(RoleHandoverJob::class, ['roleId' => $roleId]);
		}
	}//end handle()

	/**
	 * The roles an assignment event touches: the role a created or changed assignment names, the role a changed
	 * assignment named before, and the role a deleted assignment held. Each once, none for another object.
	 *
	 * @param Event $event The event.
	 *
	 * @return list<string> The role ids.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	private function rolesOf(Event $event): array {
		$roles = [];
		foreach ($this->payloadsOf(event: $event) as $assignment) {
			$roleId = $this->roleOf(assignment: $assignment);
			if ($roleId !== '') {
				$roles[$roleId] = true;
			}
		}

		return array_keys($roles);
	}//end rolesOf()

	/**
	 * The assignment payloads of an event: the deleted one, or the new and the old one of a create or update.
	 *
	 * @param Event $event The event.
	 *
	 * @return list<array<string, mixed>|null> The payloads; null where the event carries none.
	 */
	private function payloadsOf(Event $event): array {
		$reader = new EventObjectPayload();
		if ($event instanceof ObjectDeletedEvent) {
			return [$reader->firstOf(event: $event, methods: ['getObject'])];
		}

		if ($reader->createdOrUpdated(event: $event) === null) {
			return [];
		}

		return [
			$reader->firstOf(event: $event, methods: ['getNewObject', 'getObject']),
			$reader->firstOf(event: $event, methods: ['getOldObject']),
		];
	}//end payloadsOf()

	/**
	 * The role an assignment payload names; '' for another object or no role.
	 *
	 * @param array<string, mixed>|null $assignment The payload.
	 *
	 * @return string The role id.
	 */
	private function roleOf(?array $assignment): string {
		if ($assignment === null || $this->slugResolver->resolveFromPayload(payload: $assignment) !== self::SCHEMA) {
			return '';
		}

		return trim((string)($assignment['roleId'] ?? ''));
	}//end roleOf()
}//end class
