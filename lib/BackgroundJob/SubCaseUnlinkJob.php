<?php

/**
 * Dossiq SubCaseUnlinkJob
 *
 * Detaches every sub-case of one parent, outside the request that asked for it (#793).
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/deelzaak-support/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\Contracts\SubCaseServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Detaches every sub-case of one parent, as the background service account.
 *
 * A parent with many sub-cases used to be unlinked inside the request: one full OpenRegister save per
 * sub-case, each dispatching every listener, while the browser waited (openregister#2420's shape).
 * Above SubCaseUnlinkJob::SYNC_LIMIT the controller queues this job instead and answers 202. Deleting
 * the parent meanwhile is refused by CaseDeleteGuardListener while any sub-case still names it, so the
 * sub-cases cannot be orphaned under a dead reference by the deferral.
 *
 * @spec openspec/specs/deelzaak-support/spec.md
 */
class SubCaseUnlinkJob extends QueuedJob {

	/**
	 * The most sub-cases a request detaches itself; a parent with more is handed to this job.
	 *
	 * @var int
	 */
	public const SYNC_LIMIT = 25;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time           The time factory.
	 * @param SubCaseServiceInterface  $subCases       Detaches the sub-cases.
	 * @param IJobList                 $jobList        The job list, to queue the argument again.
	 * @param LoggerInterface          $logger         The logger.
	 * @param BackgroundServiceAccount $serviceAccount The account the run writes as.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly SubCaseServiceInterface $subCases,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly BackgroundServiceAccount $serviceAccount,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Detach the parent's sub-cases, as the background service account.
	 *
	 * @param mixed $argument `{parentCaseId, requestedBy}`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deelzaak-support/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		$parentCaseId = trim((string)(((array)$argument)['parentCaseId'] ?? ''));
		if ($parentCaseId === '') {
			return;
		}

		try {
			$result = $this->serviceAccount->runAs(operation: fn (): array => $this->subCases->unlinkSubCases(parentCaseUuid: $parentCaseId));
		} catch (ServiceAccountUnavailableException) {
			// Nothing was written; a queued job is gone after this run, so the
			// same argument waits for the next one.
			$this->jobList->add(self::class, $argument);
			return;
		}

		$this->logger->info(
			'SubCaseUnlinkJob: sub-cases detached from their parent',
			['parent' => $parentCaseId, 'requestedBy' => (string)(((array)$argument)['requestedBy'] ?? '')] + (array)$result
		);
	}//end run()
}//end class
