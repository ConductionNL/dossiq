<?php

/**
 * Offers the open mandate decisions to today's holders after a role changes hands.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\Mandate\MandateDecisionPools;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Override;

/**
 * Refreshes the open mandate decisions, as the service account.
 *
 * A refresh that fails is not requeued: it is not a missing account, and the
 * next assignment change asks again.
 *
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
 */
class RoleHandoverJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time           The time factory.
	 * @param BackgroundServiceAccount $serviceAccount The account the run reads and writes as.
	 * @param MandateDecisionPools     $handover       Refreshes the open mandate decisions.
	 * @param IJobList                 $jobList        Requeues the job without an account.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly MandateDecisionPools $handover,
		private readonly IJobList $jobList,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Refresh the open mandate decisions; a job naming no role does nothing.
	 *
	 * @param mixed $argument The job argument; expects `roleId`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-an-escalated-decision-follows-the-mandate-holders
	 */
	#[Override]
	protected function run($argument): void {
		$roleId = trim((string)(((array)$argument)['roleId'] ?? ''));
		if ($roleId !== '') {
			try {
				$this->serviceAccount->runAs(operation: fn () => $this->handover->refresh());
			} catch (ServiceAccountUnavailableException $e) {
				$this->jobList->add(self::class, $argument);
			}

			// Any other failure reaches the job runner, which logs it; the
			// open decisions keep their pool and the next assignment change retries.
		}
	}//end run()
}//end class
