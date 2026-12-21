<?php

/**
 * ConsultationTaskListing: the department's consultations read from their advice tasks.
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
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

use OCA\Dossiq\Service\Task\EngineInboxQuery;

/**
 * Lists the consultations across every case from the engine's tasks of kind `advice`,
 * for the due-soon list and the bottleneck report (advice-onto-task 4.3).
 *
 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
 */
class ConsultationTaskListing {

	/**
	 * The identity the department-wide read is asked as; the reports filter
	 * per reader afterwards, as they do over the rows.
	 *
	 * @var string
	 */
	public const READER = 'dossiq';

	/**
	 * How many tasks one read answers at most.
	 *
	 * @var integer
	 */
	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param AdviceTaskStore        $store  Says whether advice is written as tasks.
	 * @param ConsultationTaskReader $reader Turns a task into the consultation row it stands for.
	 * @param EngineInboxQuery       $inbox  Asks OpenRegister's task inbox.
	 */
	public function __construct(
		private readonly AdviceTaskStore $store,
		private readonly ConsultationTaskReader $reader,
		private readonly EngineInboxQuery $inbox,
	) {
	}//end __construct()

	/**
	 * The consultations still waiting for their answer, from their open tasks.
	 *
	 * Null when the schemas are the store or the engine cannot be asked: the
	 * caller then reads the rows.
	 *
	 * @return array<int, array<string, mixed>>|null The consultations, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
	 */
	public function waiting(): ?array {
		return $this->consultations(criteria: ['isTerminal' => false]);
	}//end waiting()

	/**
	 * The consultations whose task was created in the last days, newest first.
	 *
	 * Null when the schemas are the store or the engine cannot be asked.
	 *
	 * @param int $days How many days back.
	 *
	 * @return array<int, array<string, mixed>>|null The consultations, or null.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
	 */
	public function recent(int $days): ?array {
		$order = [];
		$sort  = $this->inbox->scope('SORT_CREATED');
		if ($sort !== '') {
			$order = ['sort' => $sort, 'sortDescending' => true];
		}

		$rows = $this->consultations(criteria: $order);
		if ($rows === null) {
			return null;
		}

		$since = date('Y-m-d', strtotime('-' . $days . ' days'));

		return array_values(array_filter($rows, static fn (array $row): bool => substr((string)($row['createdAt'] ?? ''), 0, 10) >= $since));
	}//end recent()

	/**
	 * One department-wide read of advice tasks, each standing for a consultation row as that row.
	 *
	 * @param array<string, mixed> $criteria The criteria beyond the audience and the kind.
	 *
	 * @return array<int, array<string, mixed>>|null The consultations, or null when not asked.
	 */
	private function consultations(array $criteria): ?array {
		if ($this->store->writesTasks() === false) {
			return null;
		}

		$rows = $this->inbox->rows(
			criteria: ($this->adviceTaskCriteria() + $criteria),
			limit: self::LIMIT,
			failure: ['Dossiq: could not read the advice tasks for the consultation reports', []]
		);
		if ($this->inbox->lastError() !== '') {
			return null;
		}

		return $this->consultationsIn(rows: $rows);
	}//end consultations()

	/**
	 * Read every advice task, as the reports' reader, across all scopes.
	 *
	 * @return array<string, mixed>
	 */
	private function adviceTaskCriteria(): array {
		return [
			'uid'     => self::READER,
			'isAdmin' => true,
			'scope'   => $this->inbox->scope('SCOPE_ALL'),
			'kind'    => AdviceTaskStore::KIND,
		];
	}//end adviceTaskCriteria()

	/**
	 * The consultations among the inbox rows.
	 *
	 * @param iterable<mixed> $rows The inbox rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function consultationsIn(iterable $rows): array {
		$consultations = [];
		foreach ($rows as $row) {
			$task = $this->task(row: (array)$row);
			if ($task['kind'] === AdviceTaskStore::KIND && $this->reader->standsForConsultation(task: $task) === true) {
				$consultations[] = $this->reader->fromTask(task: $task, caseId: (string)($row['objectUuid'] ?? ''));
			}
		}

		return $consultations;
	}//end consultationsIn()

	/**
	 * An inbox row in the shape the reader knows from the tasks on an object.
	 *
	 * @param array<string, mixed> $row The inbox row (the task's stored fields).
	 *
	 * @return array<string, mixed> The task.
	 */
	private function task(array $row): array {
		return [
			'uuid'       => (string)($row['uuid'] ?? ''),
			'title'      => (string)($row['title'] ?? ''),
			'kind'       => $row['kind'] ?? null,
			'state'      => (string)($row['state'] ?? ''),
			'isTerminal' => (($row['isTerminal'] ?? false) === true),
			'assignee'   => $row['assignee'] ?? null,
			'dueAt'      => substr((string)($row['dueAt'] ?? ''), 0, 10),
			'createdAt'  => (string)($row['created'] ?? ''),
			'metadata'   => (array)($row['metadata'] ?? []),
		];
	}//end task()
}//end class
