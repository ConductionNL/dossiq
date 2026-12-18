<?php

/**
 * Dossiq repair step: arm the daily advice bottleneck timer.
 *
 * The coordinator's bottleneck signal (dossiq#5293) runs each day on one
 * OpenRegister engine timer, which re-arms itself on every fire. This step
 * arms the first one. Arming cancels the timer armed before, so a rerun leaves
 * exactly one.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Service\Consultation\AdviceBottleneckSignal;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Arms the daily advice bottleneck timer once.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
class ArmAdviceBottleneckTimer implements IRepairStep {

	/**
	 * Build the step.
	 *
	 * @param AdviceBottleneckSignal $signal Arms the timer.
	 */
	public function __construct(
		private readonly AdviceBottleneckSignal $signal,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	#[Override]
	public function getName(): string {
		return 'Arm the daily OpenRegister engine timer for the advice bottleneck signal';
	}//end getName()

	/**
	 * Run the step.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->signal->arm() !== FlowTimerEngine::ARMED) {
			$output->warning('OpenRegister\'s timer engine is not available. The advice bottleneck signal is not armed.');
			return;
		}

		$output->info('Advice bottleneck signal armed for tomorrow.');
	}//end run()
}//end class
