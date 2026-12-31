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
use OCA\OpenRegister\Kernel\Contracts\Value\TaskActorRef;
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
	private const FOLLOWED = ['advice_given', 'withdrawn'];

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
	 * `advice_given` completes the task with outcome `received` and the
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
		if ((string)($update['status'] ?? '') === 'closed') {
			// A closed consultation's task is already completed: the processed mark is an annotation.
			return $this->markProcessed(rowId: $rowId, processedAt: (string)($update['closedAt'] ?? ''));
		}

		$taskId = $this->followedTask(rowId: $rowId, update: $update);
		if ($taskId === '') {
			return false;
		}

		if ((string)($update['status'] ?? '') === 'withdrawn') {
			return $this->tasks->cancel(taskId: $taskId, reason: 'The consultation was withdrawn.', actor: $this->actor());
		}

		return $this->completed(taskId: $taskId, answer: array_merge($update, ['answeredOutside' => ($response['answeredOutside'] ?? false) === true]));
	}//end follow()

	/**
	 * Follow an approved deadline extension onto the consultation's task as its new due date.
	 *
	 * @param string $rowId       The consultation uuid.
	 * @param string $newDeadline The approved deadline (Y-m-d).
	 *
	 * @return boolean Whether the task's due date moved.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function extend(string $rowId, string $newDeadline): bool {
		$taskId = $this->keyedTask(rowId: $rowId);
		if ($taskId === '') {
			return false;
		}

		return $this->tasks->editDueDate(task: new TaskActorRef(uuid: $taskId, actor: $this->actor()), dueDate: $newDeadline);
	}//end extend()

	/**
	 * Record a requested deadline extension on the consultation's task metadata.
	 *
	 * A task has no field for the request, so the moment, the justification and
	 * `extensionApproved: false` go into its metadata, the same keys the row holds.
	 *
	 * @param string               $rowId   The consultation uuid.
	 * @param array<string, mixed> $request The extension keys the row holds: `extensionRequestedAt`,
	 *                                      `extensionJustification` and `extensionApproved`.
	 *
	 * @return boolean Whether the task recorded it.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function requestExtension(string $rowId, array $request): bool {
		$taskId = '';
		if ($this->store->writesTasks() === true) {
			$taskId = $this->tasks->keyedTaskId(key: 'dossiq:consultation/' . trim($rowId));
		}

		return $taskId !== '' && $this->tasks->editMetadata(task: new TaskActorRef(uuid: $taskId, actor: $this->actor()), metadata: $request);
	}//end requestExtension()

	/**
	 * Record on a consultation's task that the case worker processed its advice, so it reads as `closed`.
	 *
	 * The answer already completed the task, so the mark goes through the engine's annotate verb.
	 *
	 * @param string $rowId       The consultation id the task is keyed on.
	 * @param string $processedAt When the advice was processed.
	 *
	 * @return boolean Whether the task now carries the mark; false under the `schema` store or without a task.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function markProcessed(string $rowId, string $processedAt): bool {
		$taskId = $this->keyedTask(rowId: $rowId);
		if ($taskId === '') {
			return false;
		}

		return $this->tasks->annotateMetadata(
			task: new TaskActorRef(uuid: $taskId, actor: $this->actor()),
			metadata: ['processedAt' => $processedAt]
		);
	}//end markProcessed()

	/**
	 * The engine task a consultation is keyed on; empty under the `schema` store or when it has none.
	 *
	 * @param string $rowId The consultation id the task is keyed on.
	 *
	 * @return string The task uuid, or an empty string.
	 */
	private function keyedTask(string $rowId): string {
		if ($this->store->writesTasks() === false) {
			return '';
		}

		return $this->tasks->keyedTaskId(key: 'dossiq:consultation/' . trim($rowId));
	}//end keyedTask()

	/**
	 * The engine task a transition follows; empty when the status leaves the task as it is or no task exists.
	 *
	 * @param string               $rowId  The consultation uuid.
	 * @param array<string, mixed> $update The patch the transition wrote on the row.
	 *
	 * @return string
	 */
	private function followedTask(string $rowId, array $update): string {
		if (in_array((string)($update['status'] ?? ''), self::FOLLOWED, true) === false || $this->store->writesTasks() === false) {
			return '';
		}

		return $this->tasks->keyedTaskId(key: 'dossiq:consultation/' . trim($rowId));
	}//end followedTask()

	/**
	 * Complete the task with the advisor's notes, or as the system when the answer came in through the case link.
	 *
	 * @param string               $taskId The engine task.
	 * @param array<string, mixed> $answer The row patch, with `answeredOutside` set.
	 *
	 * @return bool Whether the task was completed.
	 */
	private function completed(string $taskId, array $answer): bool {
		$this->storeAdvice(taskId: $taskId, answer: $answer);

		if ($answer['answeredOutside'] === true) {
			return $this->tasks->closeBySystem(
				taskId: $taskId,
				outcome: 'received',
				reason: 'The advisory body answered through the case link; the handler collected it.'
			);
		}

		$resultText = null;
		if (is_string($answer['notes'] ?? null) === true && trim($answer['notes']) !== '') {
			$resultText = $answer['notes'];
		}

		return $this->tasks->completeWithResult(taskId: $taskId, outcome: 'received', resultText: $resultText, actor: $this->actor());
	}//end completed()

	/**
	 * Keep the given advice and its date on the task's metadata, while the task is still open.
	 *
	 * The completion carries only the notes, so the advice value and date would otherwise be lost.
	 * A refusal by the engine is logged by the gateway and does not stop the completion.
	 *
	 * @param string               $taskId The engine task.
	 * @param array<string, mixed> $answer The row patch.
	 *
	 * @return void
	 */
	private function storeAdvice(string $taskId, array $answer): void {
		$metadata = [];
		foreach (['advice', 'adviesDatum'] as $key) {
			if (is_string($answer[$key] ?? null) === true && trim($answer[$key]) !== '') {
				$metadata[$key] = trim($answer[$key]);
			}
		}

		if ($metadata === []) {
			return;
		}

		$this->tasks->editMetadata(task: new TaskActorRef(uuid: $taskId, actor: $this->actor()), metadata: $metadata);
	}//end storeAdvice()

	/**
	 * The acting user's id, null when nobody is signed in.
	 *
	 * @return string|null
	 */
	private function actor(): string|null {
		return $this->session?->getUser()?->getUID();
	}//end actor()
}//end class
