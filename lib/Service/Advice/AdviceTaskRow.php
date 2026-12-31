<?php

/**
 * AdviceTaskRow: one advice task read as the adviceRequestRecord row it stands for.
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
 * Maps a task row of kind `advice` onto the fields a reader of `adviceRequestRecord` knows (advice-onto-task 4.3).
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-case-advice-card-reads-the-store-the-setting-names-req-adv-task-04
 */
final class AdviceTaskRow {

	/**
	 * One advice task as the advice request a reader of `adviceRequestRecord` knows.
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
		$status   = $this->status(task: $task);

		return [
			'id'          => self::rowIdOf(task: $task, metadata: $metadata),
			'task'        => (string)$task['uuid'],
			'subject'     => $task['title'],
			'advisor'     => (string)($metadata['externalParty'] ?? $task['assignee'] ?? ''),
			'requestedAt' => self::filledOrNull(value: $task['createdAt'] ?? ''),
			'deadline'    => $task['dueAt'],
			'receivedAt'  => self::receivedAt(task: $task, status: $status),
			'status'      => $status,
		];
	}//end fromTask()

	/**
	 * The legacy advice request row id the task stands for, or the task's own id when it has none.
	 *
	 * @param array<string, mixed> $task     The task.
	 * @param array<mixed>         $metadata The task metadata.
	 *
	 * @return string
	 */
	private static function rowIdOf(array $task, array $metadata): string {
		$legacy = (string)($metadata['legacyRef'] ?? '');
		if (str_starts_with($legacy, 'adviesAanvraag/') === true) {
			return substr($legacy, strlen('adviesAanvraag/'));
		}

		return (string)$task['uuid'];
	}//end rowIdOf()

	/**
	 * When the advice was received: the decision date of a received request, null otherwise.
	 *
	 * @param array<string, mixed> $task   The task.
	 * @param string               $status The request status.
	 *
	 * @return string|null
	 */
	private static function receivedAt(array $task, string $status): ?string {
		if ($status !== 'received') {
			return null;
		}

		return self::filledOrNull(value: $task['decidedAt'] ?? '');
	}//end receivedAt()

	/**
	 * The value as a string, or null when it is empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function filledOrNull(mixed $value): ?string {
		if ((string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end filledOrNull()

	/**
	 * The `adviceRequestRecord` status an advice task stands for.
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
