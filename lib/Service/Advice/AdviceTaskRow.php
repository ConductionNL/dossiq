<?php

/**
 * AdviceTaskRow: one advice task read as the adviesAanvraag row it stands for.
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

/**
 * Maps a task row of kind `advice` onto the fields a reader of `adviesAanvraag` knows (advice-onto-task 4.3).
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
 */
final class AdviceTaskRow {

	/**
	 * One advice task as the advice request a reader of `adviesAanvraag` knows.
	 *
	 * The id is the row the task stands for (its `legacyRef`), so a reminder or
	 * transition posted on it still reaches the row while both stores are
	 * written; a task without one keeps its own uuid. The advisor is the
	 * external party of an external advice, else the assignee.
	 *
	 * @param array<string, mixed> $task The task row.
	 *
	 * @return array<string, mixed> The request row.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
	 */
	public function fromTask(array $task): array {
		$metadata = (array)($task['metadata'] ?? []);
		$legacy   = (string)($metadata['legacyRef'] ?? '');
		$status   = $this->status(task: $task);
		$rowId    = (string)$task['uuid'];
		if (str_starts_with($legacy, 'adviesAanvraag/') === true) {
			$rowId = substr($legacy, strlen('adviesAanvraag/'));
		}

		$received = null;
		if ($status === 'received' && (string)($task['decidedAt'] ?? '') !== '') {
			$received = (string)$task['decidedAt'];
		}

		$requested = null;
		if ((string)($task['createdAt'] ?? '') !== '') {
			$requested = (string)$task['createdAt'];
		}

		return [
			'id'          => $rowId,
			'task'        => (string)$task['uuid'],
			'subject'     => $task['title'],
			'advisor'     => (string)($metadata['externalParty'] ?? $task['assignee'] ?? ''),
			'requestedAt' => $requested,
			'deadline'    => $task['dueAt'],
			'receivedAt'  => $received,
			'status'      => $status,
		];
	}//end fromTask()

	/**
	 * The `adviesAanvraag` status an advice task stands for.
	 *
	 * @param array<string, mixed> $task The task row.
	 *
	 * @return string `requested`, `received`, `expired` or `withdrawn`.
	 */
	private function status(array $task): string {
		if (($task['isTerminal'] ?? false) !== true) {
			return 'requested';
		}

		if (($task['outcome'] ?? null) === 'expired') {
			return 'expired';
		}

		if (($task['state'] ?? '') === 'cancelled') {
			return 'withdrawn';
		}

		return 'received';
	}//end status()
}//end class
