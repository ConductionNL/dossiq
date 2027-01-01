<?php

/**
 * Where consultations, their dependencies and the obligations they wait on are read and written.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Service\Advice\AdviceTaskStore;
use OCA\Dossiq\Service\Obligations\ObligationService;

/**
 * Where consultations, their dependencies and the obligations they wait on are read and written.
 *
 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
 */
final class ConsultationRecords {
	/**
	 * Meets or withdraws the obligation an advice request kept open.
	 *
	 * @var AdviceObligationSettlement
	 */
	public readonly AdviceObligationSettlement $settlement;

	/**
	 * Constructor.
	 *
	 * @param ConsultationRepository      $repository      OpenRegister reads/writes for consultations
	 * @param ConsultationDependencyGraph $dependencyGraph `dependsOn` cycle detection
	 * @param ObligationService           $obligations     The one mechanism a case waits on.
	 * @param AdviceTaskStore|null        $taskStore       The advice_store gateway (advice-onto-task 4.1).
	 */
	public function __construct(
		public readonly ConsultationRepository $repository,
		public readonly ConsultationDependencyGraph $dependencyGraph,
		public readonly ObligationService $obligations,
		public readonly ?AdviceTaskStore $taskStore = null,
	) {
		$this->settlement = new AdviceObligationSettlement(obligations: $obligations);
	}//end __construct()

	/**
	 * Whether advice is written as tasks (`advice_store` is `task`).
	 *
	 * @return boolean True when the task store is the only record.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function writesTasks(): bool {
		return $this->taskStore?->writesTasks() === true;
	}//end writesTasks()

	/**
	 * Files a new consultation as its advice task only.
	 *
	 * @param ConsultationStatusRules $rules Builds the obligation a consultation mirrors.
	 *
	 * @return TaskConsultationFiling
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function taskFiling(ConsultationStatusRules $rules): TaskConsultationFiling {
		return new TaskConsultationFiling(records: $this, rules: $rules);
	}//end taskFiling()

	/**
	 * The obligations of advice requests, over these records.
	 *
	 * @param ConsultationStatusRules $rules Builds the obligation a consultation mirrors.
	 *
	 * @return AdviceObligations
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function adviceObligations(ConsultationStatusRules $rules): AdviceObligations {
		return new AdviceObligations(records: $this, rules: $rules);
	}//end adviceObligations()

	/**
	 * The id of a saved consultation: the stored object's uuid, else the id it was given.
	 *
	 * @param mixed                $consultation What the save answered
	 * @param array<string, mixed> $data         The consultation data
	 *
	 * @return mixed The consultation id
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function savedId(mixed $consultation, array $data): mixed {
		$consultationId = ($data['id'] ?? '');
		if (is_object($consultation) === true) {
			$consultationId = $consultation->getUuid();
		} else if (is_array($consultation) === true && (string)($consultation['id'] ?? '') !== '') {
			// A save that answers the stored array carries the id it was stored under.
			$consultationId = $consultation['id'];
		}

		return $consultationId;
	}//end savedId()

	/**
	 * Write a change onto the consultation's row. Under the task store only a consultation that
	 * still has its row from before is written; a task-only one has none.
	 *
	 * @param string               $consultationId The consultation UUID.
	 * @param array<string, mixed> $changes        The fields to write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function writeRow(string $consultationId, array $changes): void {
		// A consultation opened while the row was still written beside its task keeps that row current,
		// because reads answer from the row first.
		if ($this->keepsRow(consultationId: $consultationId) === true) {
			$this->repository->patchRow(consultationId: $consultationId, changes: $changes);
		}
	}//end writeRow()

	/**
	 * Whether a consultation has a row to write: always under the `schema` store, and under the task store
	 * only for one opened while the row was still written beside its task.
	 *
	 * @param string $consultationId The consultation UUID.
	 *
	 * @return boolean True when the row is written.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function keepsRow(string $consultationId): bool {
		return $this->writesTasks() === false || $this->repository->findRow(consultationId: $consultationId) !== null;
	}//end keepsRow()

	/**
	 * Write an answer onto the consultation's row, walking the declared steps first.
	 *
	 * The lifecycle takes an answer from in_handling only: a request still
	 * open or received first walks the declared steps, one write each, so
	 * OpenRegister's lifecycle check passes and the trail shows them.
	 *
	 * @param string                  $consultationId The consultation UUID.
	 * @param array<string, mixed>    $changes        The answer's fields.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the consultation's status no longer takes an answer.
	 *
	 * @spec openspec/changes/archive/2026-06-13-consultation-management/tasks.md#TASK-CN-02
	 */
	public function writeAnswer(string $consultationId, array $changes): void {
		$stored = $this->repository->findRow(consultationId: $consultationId);
		if ($this->writesTasks() === true && $stored === null) {
			// A task-only consultation: the answer follows onto its task alone, once its status still takes one.
			$current = (string)(($this->repository->getConsultation(consultationId: $consultationId) ?? [])['status'] ?? '');
			(new ConsultationStatusRules())->stepsBeforeAnswer(current: $current);
			return;
		}

		foreach ((new ConsultationStatusRules())->stepsBeforeAnswer(current: (string)($stored['status'] ?? '')) as $step) {
			$this->writeRow(consultationId: $consultationId, changes: ['status' => $step]);
		}

		$this->writeRow(consultationId: $consultationId, changes: $changes);
	}//end writeAnswer()

	/**
	 * Whether a consultation lives only on its task under the task store and is withdrawn already.
	 *
	 * @param string $consultationId The consultation UUID.
	 *
	 * @return boolean True for a withdrawn task-only consultation.
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function isWithdrawnTaskOnly(string $consultationId): bool {
		if ($this->writesTasks() === false || $this->repository->findRow(consultationId: $consultationId) !== null) {
			return false;
		}

		return (string)(($this->repository->getConsultation(consultationId: $consultationId) ?? [])['status'] ?? '') === 'withdrawn';
	}//end isWithdrawnTaskOnly()

	/**
	 * After a row is saved: place the advice request's obligation and file the task beside the row.
	 *
	 * @param string                  $consultationId The saved consultation's id.
	 * @param array<string, mixed>    $data           The consultation data.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/advice-onto-task/tasks.md
	 */
	public function followRow(string $consultationId, array $data): void {
		$this->adviceObligations(rules: new ConsultationStatusRules())->place(consultationId: $consultationId, data: $data);
		$this->taskStore?->fileConsultation(consultation: $data, rowId: $consultationId);
	}//end followRow()
}//end class
