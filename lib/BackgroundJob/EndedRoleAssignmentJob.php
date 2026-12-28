<?php

/**
 * Dossiq EndedRoleAssignmentJob.
 *
 * Daily: hands the open escalations of every role whose assignment ended
 * yesterday to whoever holds the role today. An assignment whose end date
 * passes changes no object, so no object event queues that handover.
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
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Service\Mandate\EndedRoleAssignments;
use OCA\Dossiq\Service\Mandate\RegisterReader;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues the role handover for the roles whose assignment ended yesterday.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class EndedRoleAssignmentJob extends TimedJob {

	/**
	 * Seconds between two sweeps: one day, so each sweep looks at the one day before it.
	 */
	private const SWEEP_INTERVAL = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time           The clock.
	 * @param IJobList                 $jobList        Queues the handover per role.
	 * @param BackgroundServiceAccount $serviceAccount Reads the assignments with no one signed in.
	 * @param SettingsService          $settings       The object service and the register.
	 * @param LoggerInterface          $logger         Logs a sweep that could not run.
	 * @param EndedRoleAssignments     $ended          Picks the roles that ended on a day.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IJobList $jobList,
		private readonly BackgroundServiceAccount $serviceAccount,
		private readonly SettingsService $settings,
		private readonly LoggerInterface $logger,
		private readonly EndedRoleAssignments $ended = new EndedRoleAssignments(),
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::SWEEP_INTERVAL);
	}//end __construct()

	/**
	 * Queue the handover for each role whose assignment ended yesterday.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
	 */
	#[Override]
	protected function run($argument): void {
		$yesterday = $this->time->getDateTime('yesterday')->format('Y-m-d');
		try {
			$roles = (array)$this->serviceAccount->runAs(operation: fn (): array => $this->rolesEndedOn(day: $yesterday));
		} catch (Throwable $e) {
			// The escalations stay where they are; tomorrow's sweep looks at its own yesterday only.
			$this->logger->error('Dossiq ended-assignment sweep failed: '.$e->getMessage(), ['app' => 'dossiq', 'day' => $yesterday]);
			return;
		}

		foreach ($roles as $roleId) {
			$this->jobList->add(RoleHandoverJob::class, ['roleId' => $roleId]);
		}
	}//end run()

	/**
	 * The roles whose assignment ended on a day; none when the register is not set up.
	 *
	 * @param string $day The day, Y-m-d.
	 *
	 * @return list<string> The role ids.
	 */
	private function rolesEndedOn(string $day): array {
		$objectService = $this->settings->getObjectService();
		$register      = (string)$this->settings->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return [];
		}

		$reader = new RegisterReader(settings: $this->settings, objectService: $objectService, register: $register);

		return $this->ended->rolesEndedOn(
			assignments: array_values($reader->rows(configKey: 'medewerker_rol_toewijzing_schema', filters: [])),
			day: $day
		);
	}//end rolesEndedOn()
}//end class
