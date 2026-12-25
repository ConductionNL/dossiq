<?php

/**
 * Records the mandate use when a mandate-decision task is approved.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://conduction.nl
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;

/**
 * On the engine's committed terminal event of an approved mandate-decision
 * task, records the use in decidiq, attributed to whoever completed it.
 *
 * A listener rather than a step in the approve route, because the task can be
 * completed from OpenRegister's own inbox too; this way every approval leaves
 * a use and none leaves two.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
 */
class MandateDecisionUseListener implements IEventListener {

	/**
	 * The terminal state of a completed task.
	 *
	 * @var string
	 */
	public const STATE_COMPLETED = 'completed';

	/**
	 * The outcome of an approved mandate decision.
	 *
	 * @var string
	 */
	public const OUTCOME_APPROVED = 'approved';

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates $mandates Records the use.
	 * @param LoggerInterface $logger   Notes a use decidiq did not record.
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the use of an approved mandate decision; ignore every other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	#[Override]
	public function handle(Event $event): void {
		$use = $this->approvedUse(event: $event);
		if ($use === null) {
			return;
		}

		if ($this->mandates->recordUse(actor: $use['actor'], act: $use['act'], caseId: $use['caseId'], amountCents: $use['amountCents']) === true) {
			return;
		}

		$this->logger->info('Dossiq: decidiq did not record a mandate use', ['app' => 'dossiq', 'caseId' => $use['caseId'], 'act' => $use['act']]);
	}//end handle()

	/**
	 * The use an approved mandate-decision task carries, or null.
	 *
	 * @param Event $event The event.
	 *
	 * @return array{actor: string, act: string, caseId: string, amountCents: int|null}|null
	 */
	private function approvedUse(Event $event): ?array {
		$task = $this->approvedTask(event: $event);
		if ($task === null) {
			return null;
		}

		$mandate = (array)(((array)$this->read(task: $task, getter: 'getMetadata'))['dossiq']['mandate'] ?? []);
		$act     = trim((string)($mandate['act'] ?? ''));
		$actor   = trim((string)$this->read(task: $task, getter: 'getCompletedBy'));
		if ($act === '' || $actor === '') {
			return null;
		}

		$case = (string)$this->read(task: $task, getter: 'getObjectUuid');
		return ['actor' => $actor, 'act' => $act, 'caseId' => $case, 'amountCents' => self::centsOf(mandate: $mandate)];
	}//end approvedUse()

	/**
	 * The decision's amount in cents, or null when it names none.
	 *
	 * @param array<string, mixed> $mandate The task's mandate metadata.
	 *
	 * @return int|null
	 */
	private static function centsOf(array $mandate): ?int {
		$cents = ($mandate['amountCents'] ?? null);
		if (is_int($cents) === true) {
			return $cents;
		}

		return null;
	}//end centsOf()

	/**
	 * The task of a committed, approved completion, or null.
	 *
	 * @param Event $event The event.
	 *
	 * @return object|null
	 */
	private function approvedTask(Event $event): ?object {
		if ($event instanceof TaskTerminalEvent === false || $event->isCommitted() === false) {
			return null;
		}

		$task     = $event->getTask();
		$approved = $this->read(task: $task, getter: 'getState') === self::STATE_COMPLETED
			&& $this->read(task: $task, getter: 'getOutcome') === self::OUTCOME_APPROVED;
		if ($approved === false) {
			return null;
		}

		return $task;
	}//end approvedTask()

	/**
	 * One field of the task through its getter, or null when it has none.
	 *
	 * @param object $task   The task.
	 * @param string $getter The getter.
	 *
	 * @return mixed
	 */
	private function read(object $task, string $getter): mixed {
		if (is_callable([$task, $getter]) === false) {
			return null;
		}

		return $task->{$getter}();
	}//end read()
}//end class
