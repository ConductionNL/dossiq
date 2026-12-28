<?php

/**
 * Sends the employee complaint threshold alert once a day.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\Complaint\EmployeeComplaintAlert;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use Override;

/**
 * Daily: alerts the hr coordinator and the department head about employees at the complaint threshold.
 *
 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
 */
class EmployeeComplaintAlertJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time   The clock.
	 * @param EmployeeComplaintAlert $alert  Counts and alerts.
	 * @param IConfig                $config Holds the instance secret (system value `secret`) the employee pseudonyms are keyed with.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly EmployeeComplaintAlert $alert,
		private readonly IConfig $config,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 86400);
	}//end __construct()

	/**
	 * Run the alert, keyed with the instance secret.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#scenario-employee-complaint-threshold-alert
	 */
	#[Override]
	protected function run($argument): void {
		$this->alert->run(secret: $this->config->getSystemValueString('secret', ''));
	}//end run()
}//end class
