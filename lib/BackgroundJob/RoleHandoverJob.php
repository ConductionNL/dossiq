<?php

/**
 * Hands a role's open escalations to whoever holds the role today.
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
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\Mandate\EscalationHandover;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reroutes the open escalations of one role, as the service account.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class RoleHandoverJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time           The time factory.
	 * @param BackgroundServiceAccount $serviceAccount The account the run reads and writes as.
	 * @param EscalationHandover       $handover       Reroutes the escalations.
	 * @param IJobList                 $jobList        Requeues the job without an account.
	 * @param LoggerInterface          $logger         Records a handover that could not run.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly EscalationHandover $handover,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Reroute one role's escalations; a job naming no role does nothing.
	 *
	 * @param mixed $argument The job argument; expects `roleId`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	#[Override]
	protected function run($argument): void {
		$roleId = trim((string)(((array)$argument)['roleId'] ?? ''));
		if ($roleId !== '') {
			try {
				$this->serviceAccount->runAs(operation: fn () => $this->handover->rerouteForRole(roleId: $roleId));
			} catch (ServiceAccountUnavailableException $e) {
				$this->jobList->add(self::class, $argument);
			} catch (Throwable $e) {
				// The open escalations stay with their holder; the next assignment change retries.
				$this->logger->error('Dossiq role handover failed: ' . $e->getMessage(), ['app' => 'dossiq', 'role' => $roleId]);
			}
		}
	}//end run()
}//end class
