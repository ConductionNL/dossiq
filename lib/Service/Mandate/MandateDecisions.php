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
use OCA\Dossiq\Service\Task\EngineTaskCompletion;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\AppFramework\Http;
use OCP\IUserSession;

/**
 * Approves or rejects the user task CaseMandates::escalate() opened.
 *
 * The user task is the one store of an escalated decision: the engine rules on
 * who is in its candidate pool, dossiq re-asks decidiq whether the approver
 * holds the act. MandateDecisionUseListener records the use on approval.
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
	 * @param DecidiqMandates   $mandates Whether the approver holds the act.
	 * @param IUserSession      $session  The deciding user: never a request field.
	 */
	public function __construct(
		private readonly EngineTaskGateway $tasks,
		private readonly DecidiqMandates $mandates,
		private readonly IUserSession $session,
	) {
	}//end __construct()

	/**
	 * Approve the escalated decision as the signed-in holder.
	 *
	 * @param string $taskId The mandate-decision task.
	 *
	 * @return array{taskId: string, outcome: string, caseId: string, act: string}
	 *
	 * @throws RefusedException When the task is no mandate decision, the approver holds no mandate, or the engine refuses.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	public function approve(string $taskId): array {
		$decision = $this->decisionOf(taskId: $taskId);
		$this->assertHolds(act: $decision['act']);
		$this->finish(taskId: $taskId, reason: null);

		// The use is recorded by MandateDecisionUseListener on the engine's
		// terminal event, so an approval from OpenRegister's inbox records one too.
		return ['taskId' => $taskId, 'outcome' => self::OUTCOME_APPROVED] + $decision;
	}//end approve()

	/**
	 * Reject the escalated decision as the signed-in user; nothing is executed and no use is recorded.
	 *
	 * @param string $taskId The mandate-decision task.
	 * @param string $reason Why, kept on the task.
	 *
	 * @return array{taskId: string, outcome: string, caseId: string, act: string}
	 *
	 * @throws RefusedException When the task is no mandate decision or the engine refuses.
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-is-decided-on-its-user-task
	 */
	public function reject(string $taskId, string $reason): array {
		$decision = $this->decisionOf(taskId: $taskId);
		$this->finish(taskId: $taskId, reason: $reason);

		return ['taskId' => $taskId, 'outcome' => self::OUTCOME_REJECTED] + $decision;
	}//end reject()

	/**
	 * The signed-in user, or '' when nobody is: '' holds no mandate.
	 *
	 * @return string
	 */
	private function actor(): string {
		return (string)$this->session->getUser()?->getUID();
	}//end actor()

	/**
	 * The mandate a task decides, or a refusal when it decides none.
	 *
	 * @param string $taskId The task.
	 *
	 * @return array{act: string, caseId: string}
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

		return ['act' => $act, 'caseId' => (string)($task['objectUuid'] ?? '')];
	}//end decisionOf()

	/**
	 * Refuse an approver decidiq does not name as a holder of the act.
	 *
	 * @param string $act The act the decision needs.
	 *
	 * @return void
	 *
	 * @throws RefusedException When decidiq cannot be asked or the approver holds no such mandate.
	 */
	private function assertHolds(string $act): void {
		$held = $this->mandates->heldBy(actor: $this->actor());
		if ($held === null) {
			throw self::unreadable();
		}

		if (self::holds(held: $held, act: $act) === false) {
			throw self::notHeld();
		}
	}//end assertHolds()

	/**
	 * The refusal when decidiq cannot be asked.
	 *
	 * @return RefusedException
	 */
	private static function unreadable(): RefusedException {
		return new RefusedException(
			rule: 'mandate-register-unreadable',
			sentence: 'The mandate register could not be asked, so this decision cannot be approved right now.',
			status: RefusedException::STATUS_INDETERMINATE,
		);
	}//end unreadable()

	/**
	 * The refusal when the approver holds no mandate for the act.
	 *
	 * @return RefusedException
	 */
	private static function notHeld(): RefusedException {
		return new RefusedException(
			rule: 'mandate-not-held',
			sentence: 'You do not hold the mandate this decision needs.',
			status: RefusedException::STATUS_FORBIDDEN,
		);
	}//end notHeld()

	/**
	 * Whether one of the held authorities grants the act.
	 *
	 * @param array<int, array<string, mixed>> $held The authorities decidiq names.
	 * @param string                           $act  The act.
	 *
	 * @return bool
	 */
	private static function holds(array $held, string $act): bool {
		foreach ($held as $authority) {
			if (in_array($act, (array)($authority['acts'] ?? []), true) === true) {
				return true;
			}
		}

		return false;
	}//end holds()

	/**
	 * Complete the task: approved without a reason, rejected with one.
	 *
	 * @param string      $taskId The task.
	 * @param string|null $reason Why it is rejected, or null for an approval.
	 *
	 * @return void
	 *
	 * @throws RefusedException When the engine does not complete the task.
	 */
	private function finish(string $taskId, ?string $reason): void {
		$outcome = self::OUTCOME_APPROVED;
		if ($reason !== null) {
			$outcome = self::OUTCOME_REJECTED;
		}

		$completion = new EngineTaskCompletion(taskId: $taskId, data: [], outcome: $outcome, comment: $reason);
		if ($this->tasks->complete(completion: $completion, actor: $this->actor()) === true) {
			return;
		}

		throw new RefusedException(
			rule: 'mandate-decision-refused',
			sentence: 'The task engine did not accept this decision.',
			status: RefusedException::STATUS_REFUSED,
		);
	}//end finish()
}//end class
