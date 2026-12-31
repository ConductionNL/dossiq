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
final class AdviceTaskLookup {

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
		$caseId = (string)($this->tasks->find(taskId: $taskId)['objectUuid'] ?? '');
		$onCase = $this->taskOnCase(taskId: $taskId, caseId: $caseId);
		if ($onCase === null) {
			return null;
		}

		return $this->requestRow(task: $onCase, ids: ['id' => $id, 'case' => $caseId]);
	}//end find()

	/**
	 * The row the engine lists for this task among the tasks on the case.
	 *
	 * @param string $taskId The task uuid.
	 * @param string $caseId The case uuid.
	 *
	 * @return array<string, mixed>|null The task row, or null.
	 */
	private function taskOnCase(string $taskId, string $caseId): ?array {
		if ($caseId === '') {
			return null;
		}

		foreach (($this->tasks->tasksOnObject(objectUuid: $caseId) ?? []) as $onCase) {
			if ((string)($onCase['uuid'] ?? '') === $taskId) {
				return $onCase;
			}
		}

		return null;
	}//end taskOnCase()

	/**
	 * The request row a task stands for.
	 *
	 * @param array<string, mixed> $task The task row.
	 * @param array<string, string> $ids  The request `id` and its `case`.
	 *
	 * @return array<string, mixed> The request row.
	 */
	private function requestRow(array $task, array $ids): array {
		$metadata = (array)($task['metadata'] ?? []);
		$decision = $metadata['decisionRef'] ?? null;
		if (is_string($decision) === false || $decision === '') {
			$decision = null;
		}

		return array_merge(
			$this->rows->fromTask(task: $task),
			$ids,
			['type' => $this->typeOf(metadata: $metadata), 'requestedBy' => (string)($metadata['requestedBy'] ?? ''), 'decisionRef' => $decision]
		);
	}//end requestRow()

	/**
	 * Whether the advisor is an outside party (`extern`) or a user (`intern`).
	 *
	 * @param array<string, mixed> $metadata The task metadata.
	 *
	 * @return string `extern` when the task names an external party, else `intern`.
	 */
	private function typeOf(array $metadata): string {
		if (trim((string)($metadata['externalParty'] ?? '')) !== '') {
			return 'extern';
		}

		return 'intern';
	}//end requestRow()
}//end class
