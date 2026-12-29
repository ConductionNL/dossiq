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
}//end class
