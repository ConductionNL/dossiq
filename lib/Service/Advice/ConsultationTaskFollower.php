<?php

/**
 * ConsultationTaskFollower: a consultation's answer or withdrawal follows onto its advice task.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;
use OCP\IUserSession;

/**
 * Ends a consultation's task as its row ends while both stores are written (advice-onto-task 4.3).
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class ConsultationTaskFollower {

	/**
	 * The consultation statuses that end its task.
	 *
	 * @var list<string>
	 */
	private const FOLLOWED = ['advice_uitgebracht', 'withdrawn'];

	/**
	 * Constructor.
	 *
	 * @param AdviceTaskStore        $store   Says whether advice is written as tasks.
	 * @param EngineTaskKeyedGateway $tasks   The seam onto OpenRegister's task engine.
	 * @param IUserSession|null      $session Who moved the row; none in a background job.
	 */
	public function __construct(
		private readonly AdviceTaskStore $store,
		private readonly EngineTaskKeyedGateway $tasks,
		private readonly ?IUserSession $session = null,
	) {
	}//end __construct()

	/**
	 * Follow a consultation's answer or withdrawal onto its task.
	 *
	 * `advice_uitgebracht` completes the task with outcome `received` and the
	 * response notes as its result, by the acting user; `withdrawn` cancels
	 * it. Every other status leaves the task as it is: `received` and
	 * `in_handling` would claim it for whoever moved the row, who is not
	 * always the advisor, and `closed` only follows an answer, which already
	 * completed the task. A refusal by the engine (it lets only the assignee
	 * or an administrator complete) is logged by the gateway and never fails
	 * the transition. An answer collected from the case link was given by
	 * the external advisory body, not by whoever collects it, so its task is
	 * completed by dossiq as the system actor (advice-onto-task 4.5, option B).
	 *
	 * @param string               $rowId    The consultation uuid.
	 * @param array<string, mixed> $update   The patch the transition wrote on the row.
	 * @param array<string, mixed> $response The answer as submitted; `answeredOutside` when it came in through the case link.
	 *
	 * @return boolean Whether a task followed.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-external-advice-answered-outside-closes-its-task-req-adv-task-07
	 */
	public function follow(string $rowId, array $update, array $response = []): bool {
		$status = (string)($update['status'] ?? '');
		if (in_array($status, self::FOLLOWED, true) === false || $this->store->writesTasks() === false) {
			return false;
		}

		$taskId = $this->tasks->keyedTaskId(key: 'dossiq:consultation/' . trim($rowId));
		if ($taskId === '') {
			return false;
		}

		$actor = $this->session?->getUser()?->getUID();
		if ($status === 'withdrawn') {
			return $this->tasks->cancel(taskId: $taskId, reason: 'The consultation was withdrawn.', actor: $actor);
		}

		if (($response['answeredOutside'] ?? false) === true) {
			return $this->tasks->closeBySystem(
				taskId: $taskId,
				outcome: 'received',
				reason: 'The advisory body answered through the case link; the handler collected it.'
			);
		}

		$resultText = null;
		if (is_string($update['notes'] ?? null) === true && trim($update['notes']) !== '') {
			$resultText = $update['notes'];
		}

		return $this->tasks->completeWithResult(taskId: $taskId, outcome: 'received', resultText: $resultText, actor: $actor);
	}//end follow()
}//end class
