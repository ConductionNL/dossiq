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
}//end class
