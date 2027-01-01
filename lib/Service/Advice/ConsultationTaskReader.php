<?php

/**
 * ConsultationTaskReader: a case's consultations read from their advice tasks.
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

use OCA\Dossiq\Service\Task\EngineTaskKeyedGateway;

/**
 * Reads a case's consultations from their tasks of kind `advice`, in the fields a reader of `consultation` knows (advice-onto-task 4.3).
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
 */
class ConsultationTaskReader {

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
	private const METADATA_FIELDS = [
		'consultationNumber',
		'adviceAuthority',
		'advisoryBodyId',
		'decisionRef',
		'extensionRequestedAt',
		'extensionJustification',
		'advice',
		'adviesDatum',
	];

	/**
	 * Constructor.
	 *
	 * @param AdviceTaskStore        $store Says whether advice is written as tasks.
	 * @param EngineTaskKeyedGateway $tasks The seam onto OpenRegister's task engine.
	 */
	public function __construct(
		private readonly AdviceTaskStore $store,
		private readonly EngineTaskKeyedGateway $tasks,
	) {
	}//end __construct()

	/**
	 * The consultations on a case, read from their advice tasks.
	 *
	 * Only the tasks standing for a `consultation` row, each as that row.
	 * Null when the schemas are the store or the engine cannot be asked: the
	 * caller then reads the rows.
	 *
	 * @param string $caseId The case.
	 *
	 * @return array<int, array<string, mixed>>|null The consultations, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function consultationsOn(string $caseId): ?array {
		$tasks = null;
		if ($this->store->writesTasks() === true) {
			$tasks = $this->tasks->tasksOnObject(objectUuid: $caseId);
		}

		if ($tasks === null) {
			return null;
		}

		return $this->consultationsIn(tasks: $tasks, caseId: $caseId);
	}//end consultationsOn()

	/**
	 * The consultations among a case's tasks.
	 *
	 * @param array<int, array<string, mixed>> $tasks  The tasks on the case.
	 * @param string                           $caseId The case UUID.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function consultationsIn(array $tasks, string $caseId): array {
		$consultations = [];
		foreach ($tasks as $task) {
			if (($task['kind'] ?? null) === AdviceTaskStore::KIND && $this->standsForConsultation(task: $task) === true) {
				$consultations[] = $this->fromTask(task: $task, caseId: $caseId);
			}
		}

		return $consultations;
	}//end consultationsIn()

	/**
	 * One consultation, read from its task by the id it was filed under.
	 *
	 * Null when advice is not written as tasks, when no task carries the id,
	 * or when the task is not a consultation's.
	 *
	 * @param string $consultationId The consultation's id (the uuid in its task's `legacyRef`).
	 *
	 * @return array<string, mixed>|null The consultation, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-cases-consultations-read-the-store-the-setting-names-req-adv-task-05
	 */
	public function consultationById(string $consultationId): ?array {
		$id = trim($consultationId);
		if ($id === '' || $this->store->writesTasks() === false) {
			return null;
		}

		$task = $this->taskOf(consultationId: $id);
		if ($task === null) {
			return null;
		}

		return $this->fromTask(task: $task, caseId: (string)($task['objectUuid'] ?? ''));
	}//end consultationById()

	/**
	 * The consultation's task row, or null when there is none or it is not an advice task of a consultation.
	 *
	 * @param string $consultationId The consultation's id.
	 *
	 * @return array<string, mixed>|null The task row.
	 */
	private function taskOf(string $consultationId): ?array {
		$task = $this->tasks->keyedTaskRow(key: 'dossiq:' . self::LEGACY_PREFIX . $consultationId);
		if (($task['kind'] ?? null) !== AdviceTaskStore::KIND || $this->standsForConsultation(task: $task) === false) {
			return null;
		}

		return $task;
	}//end taskOf()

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
		$row      = $this->taskRow(task: $task, of: ['caseId' => $caseId, 'status' => $status]);
		foreach (self::METADATA_FIELDS as $field) {
			$row[$field] = $this->orNull(value: $metadata[$field] ?? null);
		}

		$row['extensionApproved'] = (($metadata['extensionApproved'] ?? false) === true);
		if ($status === 'closed') {
			$row['closedAt'] = $this->orNull(value: $metadata['processedAt'] ?? null);
		}

		return $row;
	}//end fromTask()

	/**
	 * The consultation row a task reads as, before its metadata fields and close date.
	 *
	 * @param array<string, mixed>                  $task The task.
	 * @param array{caseId: string, status: string} $of   The case UUID, and the consultation status.
	 *
	 * @return array<string, mixed>
	 */
	private function taskRow(array $task, array $of): array {
		$metadata = (array)($task['metadata'] ?? []);
		return [
			'id'                 => substr((string)($metadata['legacyRef'] ?? ''), strlen(self::LEGACY_PREFIX)),
			'task'               => (string)$task['uuid'],
			'parentCase'         => $of['caseId'],
			...$this->texts(task: $task),
			'mandatory'          => (($metadata['mandatory'] ?? false) === true),
			'assignee'           => (string)($task['assignee'] ?? ''),
			'latestResponseDate' => $this->orNull(value: $task['dueAt'] ?? null),
			'createdAt'          => $this->orNull(value: $task['createdAt'] ?? null),
			'closedAt'           => null,
			'status'             => $of['status'],
		];
	}//end taskRow()

	/**
	 * The consultation's subject and its question, which a task keeps as its title and description.
	 *
	 * @param array<string, mixed> $task The task.
	 *
	 * @return array{subject: string, questionFormulation: string}
	 */
	private function texts(array $task): array {
		return [
			'subject'             => (string)($task['title'] ?? ''),
			'questionFormulation' => (string)($task['description'] ?? ''),
		];
	}//end texts()

	/**
	 * The consultation status a task stands for.
	 *
	 * Open: `in_handling` once someone took it (`active`), else `open`; the
	 * task cannot tell `received` from `in_handling` (design D4). Finished:
	 * `withdrawn` for a cancelled task, `closed` once the case worker
	 * processed the advice (`metadata.processedAt`), else `advice_given`.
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

		return 'advice_given';
	}//end status()

	/**
	 * Whether the consultation's task went to a portal party and was completed there.
	 *
	 * Only a completed task counts: an expired one (the timer completes it with
	 * outcome `expired`) or a cancelled one is no answer, so the case link
	 * keeps working for a late reply.
	 *
	 * @param string $caseId         The case the consultation hangs off.
	 * @param string $consultationId The consultation row's uuid.
	 *
	 * @return boolean True when the advisory body already answered in the portal.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-an-advisory-body-with-a-portal-account-answers-through-the-portal-task-req-adv-task-08
	 */
	public function answeredInPortal(string $caseId, string $consultationId): bool {
		$legacyRef = self::LEGACY_PREFIX . trim($consultationId);
		foreach ($this->adviceTasksOn(caseId: $caseId, consultationId: $consultationId) as $task) {
			if ((string)(((array)($task['metadata'] ?? []))['legacyRef'] ?? '') === $legacyRef && $this->completedByPortalParty(task: $task) === true) {
				return true;
			}
		}

		return false;
	}//end answeredInPortal()

	/**
	 * The tasks on the case under the task store, or none when it is not asked or nothing is named.
	 *
	 * @param string $caseId         The case.
	 * @param string $consultationId The consultation.
	 *
	 * @return array<int, array<string, mixed>> The tasks.
	 */
	private function adviceTasksOn(string $caseId, string $consultationId): array {
		if ($this->store->writesTasks() === false || trim($caseId) === '' || trim($consultationId) === '') {
			return [];
		}

		return ($this->tasks->tasksOnObject(objectUuid: $caseId) ?? []);
	}//end adviceTasksOn()

	/**
	 * Whether an advice task was assigned to a portal party and completed with an answer, not by the timer.
	 *
	 * @param array<string, mixed> $task The task row.
	 *
	 * @return boolean True when the party completed it.
	 */
	private function completedByPortalParty(array $task): bool {
		return ($task['kind'] ?? null) === AdviceTaskStore::KIND
			&& str_starts_with((string)($task['assignee'] ?? ''), AdvicePortalParty::PARTY_PREFIX) === true
			&& ($task['isTerminal'] ?? false) === true
			&& ($task['state'] ?? '') === 'completed'
			&& ($task['outcome'] ?? null) !== 'expired';
	}//end completedByPortalParty()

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
	 * A text value, or null when it is empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The trimmed text, or null.
	 */
	private function orNull(mixed $value): ?string {
		$texts = array_filter([trim((string)($value ?? ''))], static fn (string $text): bool => $text !== '');

		return (array_shift($texts) ?? null);
	}//end orNull()
}//end class
