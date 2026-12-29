<?php

/**
 * AdviceTaskLookup: one advice request found by its id on the task that holds it.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;

/**
 * Reads an advice request from its task when the task is the only store (advice-onto-task 4.10a).
 *
 * An advice request keeps its id when it moves onto a task: the task's key is
 * `dossiq:adviesAanvraag/<id>`, whether a repair step moved an old row or the
 * request was filed as a task from the start. So a transition, a reminder or a
 * guard that names the id finds the same request in either store.
 *
 * @spec openspec/changes/advice-onto-task/tasks.md
 */
class AdviceTaskLookup {

	/**
	 * The key prefix every advice request task carries.
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'dossiq:adviesAanvraag/';

	/**
	 * Constructor.
	 *
	 * @param EngineTaskKeyedGateway $tasks The seam onto OpenRegister's task engine.
	 * @param AdviceTaskRow          $rows  Maps a task onto the request row a reader knows.
	 */
	public function __construct(
		private readonly EngineTaskKeyedGateway $tasks,
		private readonly AdviceTaskRow $rows = new AdviceTaskRow(),
	) {
	}//end __construct()

	/**
	 * The advice request with this id, read from its task, or null when no task holds it.
	 *
	 * The row carries what the guard, the notifier and the transitions read:
	 * `id`, `task`, `case`, `subject`, `advisor`, `type` (`extern` when the
	 * task names an external party), `requestedBy`, `deadline`, `status` and
	 * `decisionRef`. Null when the id is blank, no task carries its key, or the
	 * engine cannot be asked; the caller then refuses, as it does for a row
	 * that is not there.
	 *
	 * @param string $adviceId The advice request id.
	 *
	 * @return array<string, mixed>|null The request row, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function find(string $adviceId): ?array {
		$id = trim($adviceId);
		if ($id === '') {
			return null;
		}

		$taskId = $this->tasks->keyedTaskId(key: self::KEY_PREFIX . $id);
		if ($taskId === '') {
			return null;
		}

		$task   = $this->tasks->find(taskId: $taskId);
		$caseId = (string)($task['objectUuid'] ?? '');
		if ($caseId === '') {
			return null;
		}

		foreach (($this->tasks->tasksOnObject(objectUuid: $caseId) ?? []) as $onCase) {
			if ((string)($onCase['uuid'] ?? '') === $taskId) {
				return $this->requestRow(task: $onCase, adviceId: $id, caseId: $caseId);
			}
		}

		return null;
	}//end find()

	/**
	 * The advice requests on a case, read from its advice tasks.
	 *
	 * Rows in the shape a reader of `adviesAanvraag` knows: `id`, `subject`,
	 * `deadline` and `status`. Null when the engine cannot be asked: the
	 * caller then knows nothing, which is not the same as no advice.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>|null The advice requests, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-overdue-advice-marker-reads-the-advice-the-case-holds-req-adv-task-03
	 */
	public function onCase(string $caseId): ?array {
		$tasks = $this->tasks->tasksOnObject(objectUuid: $caseId);
		if ($tasks === null) {
			return null;
		}

		$requests = [];
		foreach ($tasks as $task) {
			if (($task['kind'] ?? null) !== AdviceTaskStore::KIND) {
				continue;
			}

			$requests[] = $this->rows->fromTask(task: $task);
		}

		return $requests;
	}//end onCase()

	/**
	 * Every open advice request across the system, read from its open advice tasks.
	 *
	 * Rows as {@see find()} gives them. Null when the engine cannot be asked,
	 * so the caller reads the schema rows instead; a task on no case is left
	 * out, as `find()` refuses one.
	 *
	 * @return array<int, array<string, mixed>>|null The open request rows, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function findOpen(): ?array {
		$tasks = $this->tasks->openTasksOfKind(kind: 'advice');
		if ($tasks === null) {
			return null;
		}

		$requests = [];
		foreach ($tasks as $task) {
			$caseId = (string)($task['objectUuid'] ?? '');
			if ($caseId === '') {
				continue;
			}

			$adviceId = (string)$this->rows->fromTask(task: $task)['id'];
			$requests[] = $this->requestRow(task: $task, adviceId: $adviceId, caseId: $caseId);
		}

		return $requests;
	}//end findOpen()

	/**
	 * The request row for one task on the case.
	 *
	 * @param array<string, mixed> $task     The task as the case lists it.
	 * @param string               $adviceId The request id.
	 * @param string               $caseId   The case.
	 *
	 * @return array<string, mixed> The request row.
	 */
	private function requestRow(array $task, string $adviceId, string $caseId): array {
		$metadata = (array)($task['metadata'] ?? []);
		$type     = 'intern';
		if (trim((string)($metadata['externalParty'] ?? '')) !== '') {
			$type = 'extern';
		}

		$decisionRef = null;
		if (is_string($metadata['decisionRef'] ?? null) === true && $metadata['decisionRef'] !== '') {
			$decisionRef = $metadata['decisionRef'];
		}

		return array_merge(
			$this->rows->fromTask(task: $task),
			[
				'id'          => $adviceId,
				'case'        => $caseId,
				'type'        => $type,
				'requestedBy' => (string)($metadata['requestedBy'] ?? ''),
				'decisionRef' => $decisionRef,
			]
		);
	}//end requestRow()
}//end class
