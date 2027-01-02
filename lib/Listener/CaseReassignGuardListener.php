<?php

/**
 * Dossiq case reassign guard.
 *
 * A case type can keep records private to the people on a case
 * (`caseType.reviewerAccess`, case-reviewer-access). The assignee reads every
 * one of those records, so handing the case to someone else hands the records
 * on. This guard refuses that change before it is saved unless a supervisor
 * or an administrator makes it, and after an accepted change it reconciles
 * the case so the former assignee's read grants go and the new one's arrive.
 * It is generic: any case type that declares reviewer access is guarded, and
 * a case type that does not is left alone.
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
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-case-with-private-records-changes-hands-only-through-a-supervisor-req-cra-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseReviewerAccessInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SavedObjectPayload;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Refuse a change of assignee on a case with private records unless a supervisor makes it.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-case-with-private-records-changes-hands-only-through-a-supervisor-req-cra-005
 */
class CaseReassignGuardListener implements IEventListener {

	use SavedObjectPayload;

	/**
	 * The field that names who handles the case.
	 */
	private const ASSIGNEE = 'assignee';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface    $settingsService The configured case schema.
	 * @param CaseReviewerAccessInterface $access          Who supervises, and the reconciler.
	 * @param IUserSession       $userSession     The caller.
	 * @param LoggerInterface    $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseReviewerAccessInterface $access,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse before the save, reconcile after it.
	 *
	 * A write without a signed-in user (a background job, an import, a flow)
	 * is not a handler handing a case on, and is let through; the reconcile
	 * after the save still moves the grants.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-case-with-private-records-changes-hands-only-through-a-supervisor-req-cra-005
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($this->isUpdateEvent(event: $event) === false) {
			return;
		}

		$change = $this->reassignedCase(event: $event);
		if ($change === null) {
			return;
		}

		if ($event instanceof ObjectUpdatedEvent) {
			$this->access->reconcile(caseId: (string)($change['after']['id'] ?? ''));
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->refuseUnlessSupervised(event: $event, before: $change['before']);
		}
	}//end handle()

	/**
	 * Whether the event is an object update, before or after it is saved.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-case-with-private-records-changes-hands-only-through-a-supervisor-req-cra-005
	 */
	private function isUpdateEvent(Event $event): bool {
		return $event instanceof ObjectUpdatingEvent || $event instanceof ObjectUpdatedEvent;
	}//end isUpdateEvent()

	/**
	 * The case before and after the update when its assignee changed, else null.
	 *
	 * @param Event $event The update event.
	 *
	 * @return array{before: array<string, mixed>, after: array<string, mixed>}|null
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-case-with-private-records-changes-hands-only-through-a-supervisor-req-cra-005
	 */
	private function reassignedCase(Event $event): array|null {
		$before = $this->previousObject(event: $event);
		$after = $this->savedObject(event: $event);
		if ($before === null || $after === null || $this->isCase(object: $before) === false) {
			return null;
		}

		if ($this->unchanged(before: $before, after: $after, fields: [self::ASSIGNEE]) === true) {
			return null;
		}

		return ['before' => $before, 'after' => $after];
	}//end reassignedCase()

	/**
	 * Stop the update when the caller may not hand this case on.
	 *
	 * @param ObjectUpdatingEvent  $event  The pre-persist event.
	 * @param array<string, mixed> $before The case before the change.
	 *
	 * @return void
	 */
	private function refuseUnlessSupervised(ObjectUpdatingEvent $event, array $before): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		$refusal = $this->access->reassignRefusal(case: $before, userId: $user->getUID());
		if ($refusal === null) {
			return;
		}

		$event->setErrors($refusal);
		$event->stopPropagation();

		$this->logger->info(
			'Dossiq: refused handing on a case with private records without a supervisor (REQ-CRA-005)',
			['case' => (string)($before['id'] ?? ''), 'user' => $user->getUID()]
		);
	}//end refuseUnlessSupervised()

	/**
	 * Whether the object is a case.
	 *
	 * @param array<string, mixed> $object The object payload.
	 *
	 * @return bool
	 */
	private function isCase(array $object): bool {
		return $this->inSchema(object: $object, configured: $this->settingsService->getConfigValue('case_schema'));
	}//end isCase()
}//end class
