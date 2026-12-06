<?php

/**
 * ConsultationTaskRow: one advice task read as the consultation row it stands for.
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
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

/**
 * Maps a consultation's task of kind `advice` onto the fields a reader of `consultation` knows (advice-onto-task 4.3).
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
 */
final class ConsultationTaskRow {

	/**
	 * The `legacyRef` prefix of a consultation's task.
	 *
	 * @var string
	 */
	public const LEGACY_PREFIX = 'consultation/';

	/**
	 * The consultation fields the task keeps in its metadata (design D2 stack B).
	 *
	 * @var list<string>
	 */
	private const METADATA_FIELDS = ['consultationNumber', 'adviceAuthority', 'advisoryBodyId'];

	/**
	 * Whether a task stands for a consultation row.
	 *
	 * @param array<string, mixed> $task The task row.
	 *
	 * @return boolean True when its `legacyRef` names a consultation.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function standsForConsultation(array $task): bool {
		$legacy = (string)(((array)($task['metadata'] ?? []))['legacyRef'] ?? '');

		return str_starts_with($legacy, self::LEGACY_PREFIX) === true && strlen($legacy) > strlen(self::LEGACY_PREFIX);
	}//end standsForConsultation()

	/**
	 * One consultation task as the consultation row it stands for.
	 *
	 * The id is the row's uuid (from `legacyRef`), so a transition or response
	 * posted on it still reaches the row while both stores are written. The
	 * task's due date is the latest response date, its title the subject.
	 *
	 * @param array<string, mixed> $task   The task row.
	 * @param string               $caseId The case the task is on.
	 *
	 * @return array<string, mixed> The consultation row.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function fromTask(array $task, string $caseId): array {
		$metadata = (array)($task['metadata'] ?? []);
		$status   = $this->status(task: $task);

		$row = [
			'id'                 => substr((string)($metadata['legacyRef'] ?? ''), strlen(self::LEGACY_PREFIX)),
			'task'               => (string)$task['uuid'],
			'parentCase'         => $caseId,
			'subject'            => (string)($task['title'] ?? ''),
			'mandatory'          => (($metadata['mandatory'] ?? false) === true),
			'assignee'           => (string)($task['assignee'] ?? ''),
			'latestResponseDate' => $this->orNull(value: $task['dueAt'] ?? null),
			'createdAt'          => $this->orNull(value: $task['createdAt'] ?? null),
			'closedAt'           => null,
			'status'             => $status,
		];
		foreach (self::METADATA_FIELDS as $field) {
			$row[$field] = $this->orNull(value: $metadata[$field] ?? null);
		}

		if ($status === 'closed') {
			$row['closedAt'] = $this->orNull(value: $metadata['processedAt'] ?? null);
		}

		return $row;
	}//end fromTask()

	/**
	 * The consultation status a task stands for.
	 *
	 * Open: `in_handling` once someone took it (`active`), else `open`; the
	 * task cannot tell `received` from `in_handling` (design D4). Finished:
	 * `withdrawn` for a cancelled task, `closed` once the case worker
	 * processed the advice (`metadata.processedAt`), else `advice_uitgebracht`.
	 *
	 * @param array<string, mixed> $task The task row.
	 *
	 * @return string One of the consultation schema's statuses.
	 */
	private function status(array $task): string {
		if (($task['isTerminal'] ?? false) !== true) {
			if (($task['state'] ?? '') === 'active') {
				return 'in_handling';
			}

			return 'open';
		}

		if (($task['state'] ?? '') === 'cancelled') {
			return 'withdrawn';
		}

		if (trim((string)(((array)($task['metadata'] ?? []))['processedAt'] ?? '')) !== '') {
			return 'closed';
		}

		return 'advice_uitgebracht';
	}//end status()

	/**
	 * A text value, or null when it is empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The trimmed text, or null.
	 */
	private function orNull(mixed $value): ?string {
		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return null;
		}

		return $text;
	}//end orNull()
}//end class
