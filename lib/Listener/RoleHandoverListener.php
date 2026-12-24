<?php

/**
 * Queues a refresh of the open mandate decisions when a role assignment changes.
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
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\RoleHandoverJob;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\EventObjectPayload;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * A created or changed role assignment queues a refresh of the open mandate decisions.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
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
	 * Queue the handover for the role the assignment names.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
	 */
	#[Override]
	public function handle(Event $event): void {
		$reader = new EventObjectPayload();
		if ($reader->createdOrUpdated(event: $event) === null) {
			return;
		}

		$assignment = $reader->firstOf(event: $event, methods: ['getNewObject', 'getObject']);
		if ($assignment === null || $this->slugResolver->resolveFromPayload(payload: $assignment) !== self::SCHEMA) {
			return;
		}

		$roleId = trim((string)($assignment['roleId'] ?? ''));
		if ($roleId !== '') {
			$this->jobList->add(RoleHandoverJob::class, ['roleId' => $roleId]);
		}
	}//end handle()
}//end class
