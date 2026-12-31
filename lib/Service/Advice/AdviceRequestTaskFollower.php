<?php

/**
 * Ends an advice request's task as its row is answered or expires (advice-onto-task 4.5).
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

/**
 * Ends an adviceRequestRecord's task as its row is answered or expires, while both stores are written.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class AdviceRequestTaskFollower {

	/**
	 * The adviceRequestRecord statuses that end its task.
	 *
	 * @var list<string>
	 */
	private const FOLLOWED = ['received', 'expired'];

	/**
	 * Constructor.
	 *
	 * @param EngineTaskKeyedGateway $tasks The seam onto OpenRegister's task engine.
	 * @param AdviceTaskStore        $store Says whether advice is written as tasks.
	 * @param string|null            $actor Who recorded the answer; null in a background job.
	 */
	public function __construct(
		private readonly EngineTaskKeyedGateway $tasks,
		private readonly AdviceTaskStore $store,
		private readonly ?string $actor = null,
	) {
	}//end __construct()

	/**
	 * Follow an adviceRequestRecord's answer or expiry onto its task.
	 *
	 * `received` completes the task with the advice text as its result, by the
	 * acting user; an external advice (`type: extern`) is closed by dossiq as
	 * the system actor. `expired` closes it through the engine's timer path.
	 * Any other status, the schema store, or a row without a keyed task leaves
	 * the engine alone.
	 *
	 * @param string                                                         $rowId      The adviceRequestRecord uuid.
	 * @param array{update: array<string, mixed>, row: array<string, mixed>} $transition The patch the transition wrote, and the row as saved.
	 *
	 * @return boolean Whether a task followed.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-external-advice-answered-outside-closes-its-task-req-adv-task-07
	 */
	public function follow(string $rowId, array $transition): bool {
		$status = (string)($transition['update']['status'] ?? '');
		$taskId = $this->followedTask(rowId: $rowId, status: $status);
		if ($taskId === '') {
			return false;
		}

		if ($status === 'expired') {
			return $this->tasks->closeAsExpired(taskId: $taskId, reason: 'The advice deadline passed.');
		}

		return $this->completed(taskId: $taskId, transition: $transition);
	}//end follow()

	/**
	 * The engine task a transition follows; empty when the status leaves the task as it is or no task exists.
	 *
	 * @param string $rowId  The adviceRequestRecord uuid.
	 * @param string $status The status the transition wrote.
	 *
	 * @return string
	 */
	private function followedTask(string $rowId, string $status): string {
		if (in_array($status, self::FOLLOWED, true) === false || $this->store->writesTasks() === false) {
			return '';
		}

		return $this->tasks->keyedTaskId(key: 'dossiq:adviesAanvraag/' . trim($rowId));
	}//end followedTask()

	/**
	 * Complete the task with the advice text as its result, by the acting user,
	 * or close it as the system when the advice came from an external advisor.
	 *
	 * The conclusion and the conditions are not sent: the engine refuses answer
	 * fields a task does not declare, and an advice task declares no form yet.
	 *
	 * @param string                                                         $taskId     The engine task.
	 * @param array{update: array<string, mixed>, row: array<string, mixed>} $transition The patch the transition wrote, and the row as saved.
	 *
	 * @return bool Whether the task was completed.
	 */
	private function completed(string $taskId, array $transition): bool {
		if (($transition['row']['type'] ?? '') === 'extern') {
			return $this->tasks->closeBySystem(taskId: $taskId, outcome: 'received', reason: 'The external advice was recorded as received by the handler.');
		}

		$text       = ($transition['update']['adviceText'] ?? null);
		$resultText = null;
		if (is_string($text) === true && trim($text) !== '') {
			$resultText = $text;
		}

		return $this->tasks->completeWithResult(taskId: $taskId, outcome: 'received', resultText: $resultText, actor: $this->actor);
	}//end completed()
}//end class
