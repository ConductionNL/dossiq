<?php

/**
 * Arm the engine timers of bezwaar triggers already running.
 *
 * BezwaarTermijnJob retires in the release that ships the bezwaartermijn
 * timers, so a trigger active before the upgrade has no timer until this
 * step arms one. Arming supersedes, so the step is safe on every upgrade.
 * A trigger whose archive date passed while nobody watched is acted on
 * here, as the job would have on its next run.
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
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\ObjectionPeriodArchiveTimerInterface;
use OCA\Dossiq\Kernel\Contracts\ObjectionPeriodArchiveTriggerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Repair\Support\RepairSchema;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Syncs the timer of every active bezwaar trigger once.
 *
 * @spec openspec/specs/termijnbewaking-op-engine-timers/spec.md
 */
class ArmObjectionPeriodArchiveTimers implements IRepairStep {
	use RunsUnderSystemIdentity;
	use SearchesObjects;

	/**
	 * Build the step.
	 *
	 * @param SettingsServiceInterface       $settingsService Reaches OpenRegister and the schema.
	 * @param ObjectionPeriodArchiveTimerInterface   $timer           Arms each trigger's timer.
	 * @param ObjectionPeriodArchiveTriggerInterface $trigger         Acts on the triggers already due.
	 * @param LoggerInterface       $logger          Logs the counts.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly ObjectionPeriodArchiveTimerInterface $timer,
		private readonly ObjectionPeriodArchiveTriggerInterface $trigger,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 */
	#[Override]
	public function getName(): string {
		return 'Arm OpenRegister engine timers for running Dossiq bezwaartermijnen';
	}//end getName()

	/**
	 * Run the step.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$objectService = $this->settingsService->getObjectService();
		$register      = (string) $this->settingsService->getConfigValue('register');
		$schema        = (string) $this->settingsService->getConfigValue(ObjectionPeriodArchiveTriggerInterface::SCHEMA_CONFIG_KEY);
		if ($this->migrationReady(objectService: $objectService, register: $register, schema: $schema) === false) {
			$output->warning('OpenRegister or the bezwaarTrigger schema is not available. Skipping bezwaartermijn timer migration.');
			return;
		}

		$target = new RepairSchema(objectService: $objectService, register: $register);
		$target->schema = $schema;
		$counts = $this->syncAll(target: $target);

		$this->report(output: $output, counts: $counts);
	}//end run()

	/**
	 * Sync every active trigger under the system identity.
	 *
	 * @param RepairSchema $target The bezwaarTrigger schema in its register.
	 *
	 * @return array<string, int> The armed, due and failed counts.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 */
	private function syncAll(RepairSchema $target): array {
		$counts = ['armed' => 0, 'due' => 0, 'failed' => 0];

		// No session, so OpenRegister sees Anonymous: the read and the archive
		// writes run under the system identity every other writing step uses.
		$this->withSystemIdentity(
			objectService: $target->objectService,
			work: function () use ($target, &$counts): void {
				$triggers = $this->activeTriggers(target: $target);
				foreach ($triggers as $trigger) {
					$this->syncOne(trigger: $trigger, counts: $counts);
				}
			}
		);

		return $counts;
	}//end syncAll()

	/**
	 * Log and print the migration's counts.
	 *
	 * @param IOutput            $output The output.
	 * @param array<string, int> $counts The counts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 */
	private function report(IOutput $output, array $counts): void {
		$this->logger->info('Dossiq bezwaartermijn timer migration complete', $counts);
		$output->info(
			sprintf(
				'Bezwaartermijn timer migration: %d armed, %d due and handled, %d failed.',
				$counts['armed'],
				$counts['due'],
				$counts['failed']
			)
		);
	}//end report()

	/**
	 * Whether OpenRegister and the bezwaarTrigger schema are available.
	 *
	 * @param object|null $objectService OpenRegister's object service.
	 * @param string      $register      The register.
	 * @param string      $schema        The bezwaarTrigger schema.
	 *
	 * @return bool
	 */
	private function migrationReady(?object $objectService, string $register, string $schema): bool {
		return !($this->settingsService->isOpenRegisterAvailable() === false || $objectService === null || $register === '' || $schema === '');
	}//end migrationReady()

	/**
	 * Read the active bezwaar archive triggers, or none when they cannot be read.
	 *
	 * @param RepairSchema $target The bezwaarTrigger schema in its register.
	 *
	 * @return array<int, array<string, mixed>> The triggers.
	 */
	private function activeTriggers(RepairSchema $target): array {
		try {
			$triggers = $this->searchObjectsAsArrays(
				objectService: $target->objectService,
				register: $target->register,
				schema: $target->schema,
				filters: ['archiveTriggerActive' => true, '_limit' => 1000],
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq bezwaartermijn timer migration: the triggers could not be read', ['error' => $e->getMessage()]);
			$triggers = [];
		}

		return $triggers;
	}//end activeTriggers()

	/**
	 * Sync one trigger and count the outcome.
	 *
	 * @param array<string, mixed> $trigger The trigger.
	 * @param array<string, int>   $counts  The running counts.
	 *
	 * @return void
	 */
	private function syncOne(array $trigger, array &$counts): void {
		$outcome = $this->timer->sync(trigger: $trigger);
		if ($outcome === ObjectionPeriodArchiveTimerInterface::ARMED) {
			$counts['armed']++;
			return;
		}

		if ($outcome === ObjectionPeriodArchiveTimerInterface::DUE) {
			$this->trigger->process(trigger: $trigger);
			$counts['due']++;
			return;
		}

		if ($outcome === ObjectionPeriodArchiveTimerInterface::UNAVAILABLE) {
			$counts['failed']++;
		}
	}//end syncOne()
}//end class
