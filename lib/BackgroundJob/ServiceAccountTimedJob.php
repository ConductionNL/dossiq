<?php

/**
 * Dossiq Service Account Timed Job.
 *
 * The shared shell of a timed job that does its work as the background service account.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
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
 * @spec exclude Shared job plumbing; each job that extends it names the spec of its own work.
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;

/**
 * A timed job that runs once per interval as the background service account.
 *
 * Cron has no user and OpenRegister refuses a write from nobody, so the work runs inside
 * the service account. Without a usable account nothing runs: that is already logged as
 * an error and told to the admins, nothing was read, sent or written, and the next run
 * tries again.
 *
 * @spec exclude Shared job plumbing; each job that extends it names the spec of its own work.
 */
abstract class ServiceAccountTimedJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time            The time factory.
	 * @param BackgroundServiceAccount $serviceAccount  The account the run writes as.
	 * @param int                      $intervalSeconds Seconds between two runs.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly BackgroundServiceAccount $serviceAccount,
		int $intervalSeconds,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: $intervalSeconds);
	}//end __construct()

	/**
	 * Run the job's work as the background service account.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 */
	#[Override]
	protected function run($argument): void {
		$this->serviceAccount->runAsWhenAvailable(operation: fn () => $this->work());
	}//end run()

	/**
	 * The job's work, run as the service account.
	 *
	 * @return void
	 */
	abstract protected function work(): void;
}//end class
