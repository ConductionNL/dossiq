<?php

/**
 * Decides a mandate-decision user task: approve or reject it as the holder.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Mandate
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

namespace OCA\Dossiq\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\AppFramework\Http;

/**
 * Approves or rejects the user task CaseMandates::escalate() opened.
 *
 * The user task is the one store of an escalated decision: the engine rules on
 * who is in its candidate pool, dossiq re-asks decidiq whether the approver
 * holds the act, and an approval records the use.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
 */
class MandateDecisions {

	/**
	 * The outcome an approval records on the task.
	 *
	 * @var string
	 */
	public const OUTCOME_APPROVED = 'approved';

	/**
	 * The outcome a rejection records on the task.
	 *
	 * @var string
	 */
	public const OUTCOME_REJECTED = 'rejected';

	/**
	 * Constructor.
	 *
	 * @param EngineTaskGateway $tasks    Reads and completes the user task.
	 * @param DecidiqMandates   $mandates Whether the approver holds the act, and records the use.
	 */
	public function __construct(
		private readonly EngineTaskGateway $tasks,
		private readonly DecidiqMandates $mandates,
	) {
	}//end __construct()

	/**
	 * Approve the escalated decision as its holder, and record the use.
	 *
	 * @param string $taskId The mandate-decision task.
	 * @param string $actor  The approving user.
	 *
	 * @return array{taskId: string, outcome: string, caseId: string, act: string, useRecorded: bool}
	 *
	 * @throws RefusedException When the task is no mandate decision, the approver holds no mandate, or the engine refuses.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	public function approve(string $taskId, string $actor): array {
		$decision = $this->decisionOf(taskId: $taskId);
		$this->assertHolds(actor: $actor, act: $decision['act']);
		$this->finish(taskId: $taskId, outcome: self::OUTCOME_APPROVED, actor: $actor, comment: null);

		$recorded = $this->mandates->recordUse(
			actor: $actor,
			act: $decision['act'],
			caseId: $decision['caseId'],
			amountCents: $decision['amountCents']
		);

		return [
			'taskId'      => $taskId,
			'outcome'     => self::OUTCOME_APPROVED,
			'caseId'      => $decision['caseId'],
			'act'         => $decision['act'],
			'useRecorded' => $recorded,
		];
	}//end approve()

	/**
	 * Reject the escalated decision; nothing is executed and no use is recorded.
	 *
	 * @param string $taskId The mandate-decision task.
	 * @param string $actor  The rejecting user.
	 * @param string $reason Why, kept on the task.
	 *
	 * @return array{taskId: string, outcome: string, caseId: string, act: string, useRecorded: bool}
	 *
	 * @throws RefusedException When the task is no mandate decision or the engine refuses.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	public function reject(string $taskId, string $actor, string $reason): array {
		$decision = $this->decisionOf(taskId: $taskId);
		$this->finish(taskId: $taskId, outcome: self::OUTCOME_REJECTED, actor: $actor, comment: $reason);

		return [
			'taskId'      => $taskId,
			'outcome'     => self::OUTCOME_REJECTED,
			'caseId'      => $decision['caseId'],
			'act'         => $decision['act'],
			'useRecorded' => false,
		];
	}//end reject()

	/**
	 * The mandate a task decides, or a refusal when it decides none.
	 *
	 * @param string $taskId The task.
	 *
	 * @return array{act: string, caseId: string, amountCents: int|null}
	 *
	 * @throws RefusedException When the task is gone or carries no mandate.
	 */
	private function decisionOf(string $taskId): array {
		$task    = $this->tasks->find(taskId: $taskId);
		$mandate = (array)(((array)($task['metadata'] ?? []))['dossiq']['mandate'] ?? []);
		$act     = trim((string)($mandate['act'] ?? ''));
		if ($task === null || $act === '') {
			throw new RefusedException(
				rule: 'mandate-decision-not-found',
				sentence: 'There is no open mandate decision with this id.',
				status: Http::STATUS_NOT_FOUND,
			);
		}

		$cents = null;
		if (is_int($mandate['amountCents'] ?? null) === true) {
			$cents = $mandate['amountCents'];
		}

		return ['act' => $act, 'caseId' => (string)($task['objectUuid'] ?? ''), 'amountCents' => $cents];
	}//end decisionOf()

	/**
	 * Refuse an approver decidiq does not name as a holder of the act.
	 *
	 * @param string $actor The approving user.
	 * @param string $act   The act the decision needs.
	 *
	 * @return void
	 *
	 * @throws RefusedException When decidiq cannot be asked or the approver holds no such mandate.
	 */
	private function assertHolds(string $actor, string $act): void {
		$held = $this->mandates->heldBy(actor: $actor);
		if ($held === null) {
			throw new RefusedException(
				rule: 'mandate-register-unreadable',
				sentence: 'The mandate register could not be asked, so this decision cannot be approved right now.',
				status: RefusedException::STATUS_INDETERMINATE,
			);
		}

		foreach ($held as $authority) {
			if (in_array($act, (array)($authority['acts'] ?? []), true) === true) {
				return;
			}
		}

		throw new RefusedException(
			rule: 'mandate-not-held',
			sentence: 'You do not hold the mandate this decision needs.',
			status: RefusedException::STATUS_FORBIDDEN,
		);
	}//end assertHolds()

	/**
	 * Complete the task with an outcome, or refuse with the engine's answer.
	 *
	 * @param string      $taskId  The task.
	 * @param string      $outcome The outcome word.
	 * @param string      $actor   The deciding user.
	 * @param string|null $comment Why, for a rejection.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the engine does not complete the task.
	 */
	private function finish(string $taskId, string $outcome, string $actor, ?string $comment): void {
		if ($this->tasks->complete(taskId: $taskId, data: [], outcome: $outcome, actor: $actor, comment: $comment) === true) {
			return;
		}

		throw new RefusedException(
			rule: 'mandate-decision-refused',
			sentence: 'The task engine did not accept this decision.',
			status: RefusedException::STATUS_REFUSED,
		);
	}//end finish()
}//end class
