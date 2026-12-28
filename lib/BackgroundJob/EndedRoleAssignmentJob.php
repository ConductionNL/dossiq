<?php

/**
 * Dossiq EndedRoleAssignmentJob.
 *
 * Daily: hands the open escalations of every role whose assignment ended on a
 * day not swept yet, up to yesterday, to whoever holds the role today. The last
 * day swept is kept, so a night the background jobs did not run is caught up.
 * An assignment whose end date passes changes no object, so no object event
 * queues that handover.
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

use OCA\Dossiq\Service\Mandate\DayRange;
use OCA\Dossiq\Service\Mandate\EndedRoleAssignments;
use OCA\Dossiq\Service\Mandate\RegisterReader;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\SettingsService;
use DateTimeImmutable;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues the role handover for the roles whose assignment ended on a day not swept yet.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-escalation-rerouting-on-personnel-change
 */
class EndedRoleAssignmentJob extends TimedJob {

	/**
	 * Seconds between two sweeps: one day.
	 */
	private const SWEEP_INTERVAL = 86400;

	/**
	 * The app config key holding the last day a sweep covered, Y-m-d.
	 */
	private const LAST_SWEPT_KEY = 'ended_assignment_swept_until';

	/**
	 * The most days one sweep catches up, so a job that was down for months does not read every old assignment as new.
	 */
	private const MAX_CATCH_UP_DAYS = 31;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $time           The clock.
	 * @param IJobList                 $jobList        Queues the handover per role.
	 * @param BackgroundServiceAccount $serviceAccount Reads the assignments with no one signed in.
	 * @param SettingsService          $settings       The object service and the register.
	 * @param LoggerInterface          $logger         Logs a sweep that could not run.
	 * @param EndedRoleAssignments     $ended          Picks the roles that ended within a range of days.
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
	 * Queue the handover for each role whose assignment ended on a day since the last sweep.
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
		$roles     = $this->sweptRoles(range: new DayRange(firstDay: $this->firstDayToSweep(yesterday: $yesterday), lastDay: $yesterday));
		if ($roles === null) {
			return;
		}

		foreach ($roles as $roleId) {
			$this->jobList->add(RoleHandoverJob::class, ['roleId' => $roleId]);
		}

		$this->settings->setConfigValue(self::LAST_SWEPT_KEY, $yesterday);
	}//end run()

	/**
	 * The roles whose assignment ended within the range, or null when the sweep could not read them.
	 *
	 * @param DayRange $range The days to sweep.
	 *
	 * @return list<string>|null The role ids; null leaves the last swept day where it was.
	 */
	private function sweptRoles(DayRange $range): ?array {
		try {
			return array_values((array)$this->serviceAccount->runAs(operation: fn (): array => $this->rolesEndedBetween(range: $range)));
		} catch (Throwable $e) {
			// The last swept day stays where it was, so the next sweep covers these days too.
			$this->logger->error(
				'Dossiq ended-assignment sweep failed: '.$e->getMessage(),
				['app' => 'dossiq', 'day' => $range->lastDay, 'firstDay' => $range->firstDay]
			);
			return null;
		}
	}//end sweptRoles()

	/**
	 * The first day this sweep covers: the day after the last one swept, or yesterday on a first run.
	 *
	 * @param string $yesterday Yesterday, Y-m-d.
	 *
	 * @return string The day, Y-m-d.
	 */
	private function firstDayToSweep(string $yesterday): string {
		$lastSwept = $this->settings->getConfigValue(self::LAST_SWEPT_KEY);
		$isDay     = false;
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $lastSwept, $parts) === 1) {
			$isDay = checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
		}
		if ($isDay === false || $lastSwept >= $yesterday) {
			return $yesterday;
		}

		$firstDay = (new DateTimeImmutable($lastSwept))->modify('+1 day')->format('Y-m-d');
		$earliest = (new DateTimeImmutable($yesterday))->modify('-'.(self::MAX_CATCH_UP_DAYS - 1).' days')->format('Y-m-d');

		return max($firstDay, $earliest);
	}//end firstDayToSweep()

	/**
	 * The roles whose assignment ended within a range of days; none when the register is not set up.
	 *
	 * @param DayRange $range The days to look at.
	 *
	 * @return list<string> The role ids.
	 */
	private function rolesEndedBetween(DayRange $range): array {
		$objectService = $this->settings->getObjectService();
		$register      = (string)$this->settings->getConfigValue('register');
		if ($objectService === null || $register === '') {
			return [];
		}

		$reader = new RegisterReader(settings: $this->settings, objectService: $objectService, register: $register);

		return $this->ended->rolesEndedBetween(
			assignments: array_values($reader->rows(configKey: 'medewerker_rol_toewijzing_schema', filters: [])),
			range: $range
		);
	}//end rolesEndedBetween()
}//end class
