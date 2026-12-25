<?php

/**
 * Dossiq Specialist Beschikbaarheid Refresh Job.
 *
 * Periodically refreshes the cached specialist availability records. The
 * authoritative source (pipelinq telephony / HR system) pushes status through
 * the contactmoment API; when that push is stale this job marks records whose
 * laatsteUpdate is older than the configured polling interval as `afwezig` so
 * routing never sends a call to a specialist that has gone silent. The job is
 * resilient: when OpenRegister or the source is unreachable it logs and returns,
 * leaving the existing (stale) cache in place.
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
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T16
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Timed job that ages out stale specialist availability records.
 *
 * It runs as the background service account, because cron has no user and
 * OpenRegister refuses a write from nobody.
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T16
 */
class SpecialistBeschikbaarheidRefreshJob extends TimedJob {
	use SearchesObjects;

	/**
	 * Multiplier applied to the poll interval before a record is deemed stale.
	 */
	private const STALE_FACTOR = 4;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The time factory.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param IAppManager $appManager The app manager.
	 * @param LoggerInterface $logger The logger.
	 * @param BackgroundServiceAccount $serviceAccount The account the refresh writes as.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly SettingsServiceInterface $settingsService,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly BackgroundServiceAccount $serviceAccount,
	) {
		parent::__construct(time: $time);
		// Every 30 seconds (matches specialist_availability_polling_interval default).
		$this->setInterval(seconds: 30);
	}//end __construct()

	/**
	 * Run the availability refresh pass.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	#[Override]
	protected function run($argument): void {
		// Without a usable account this runs nothing: that is already logged as an
		// error and told to the admins. Nothing was read, sent or
		// written; the next run tries again.
		$this->serviceAccount->runAsWhenAvailable(operation: fn () => $this->work());
	}//end run()

	/**
	 * The availability refresh pass itself, run as the service account.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function work(): void {
		$run = $this->openRun();
		if ($run === null) {
			return;
		}

		$records = $this->loadRecords(run: $run);
		if ($records === null) {
			return;
		}

		$objects = $this->objects();
		foreach ((array)$records as $record) {
			$this->ageOut(run: $run, record: $objects->toArray(result: $record));
		}
	}//end work()

	/**
	 * OpenRegister as this job sees it.
	 *
	 * @return OpenRegisterObjects
	 */
	private function objects(): OpenRegisterObjects {
		return new OpenRegisterObjects(appManager: $this->appManager, settingsService: $this->settingsService);
	}//end objects()

	/**
	 * The run, or null without OpenRegister, its object service, a register or the schema.
	 *
	 * A record is stale after four poll intervals of at least five seconds.
	 *
	 * @return AvailabilityRun|null
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function openRun(): ?AvailabilityRun {
		$objectService = $this->objects()->objectService();
		if ($objectService === null) {
			return null;
		}

		$run = new AvailabilityRun();
		$run->objectService = $objectService;
		$run->register = $this->settingsService->getConfigValue('register');
		$run->schema = $this->settingsService->getConfigValue('specialist_beschikbaarheid_schema');
		if ($run->register === '' || $run->schema === '') {
			return null;
		}

		return $this->timed(run: $run);
	}//end openRun()

	/**
	 * The run stamped with the time it starts and how old a record may get.
	 *
	 * @param AvailabilityRun $run The run.
	 *
	 * @return AvailabilityRun The same run.
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function timed(AvailabilityRun $run): AvailabilityRun {
		$run->staleSeconds = $this->staleSeconds();
		$run->now = time();

		return $run;
	}//end timed()

	/**
	 * How old a record may get before it is stale: four poll intervals of at least five seconds.
	 *
	 * @return int The seconds.
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function staleSeconds(): int {
		$pollInterval = max(5, (int)$this->settingsService->getKccConfigValue('specialist_availability_polling_interval'));

		return ($pollInterval * self::STALE_FACTOR);
	}//end staleSeconds()

	/**
	 * The availability records; a failed read is logged, keeps the cache and answers null.
	 *
	 * @param AvailabilityRun $run The run.
	 *
	 * @return array<int, mixed>|null
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function loadRecords(AvailabilityRun $run): ?array {
		try {
			return $this->searchObjectsAsArrays(
				objectService: $run->objectService,
				register: $run->register,
				schema: $run->schema,
				filters: ['_limit' => 500]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: specialist availability refresh could not read records (keeping cache): ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
			return null;
		}
	}//end loadRecords()

	/**
	 * Mark one stale record afwezig.
	 *
	 * @param AvailabilityRun      $run    The run.
	 * @param array<string, mixed> $record The availability record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function ageOut(AvailabilityRun $run, array $record): void {
		if ($this->isStale(run: $run, record: $record) === false) {
			return;
		}

		$id = (string)($record['id'] ?? ($record['uuid'] ?? ''));
		if ($id === '') {
			return;
		}

		$this->markAbsent(run: $run, id: $id);
	}//end ageOut()

	/**
	 * Whether a record that is not afwezig yet was last updated too long ago.
	 *
	 * @param AvailabilityRun      $run    The run.
	 * @param array<string, mixed> $record The availability record.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function isStale(AvailabilityRun $run, array $record): bool {
		$status = (string)($record['status'] ?? '');
		if ($status === 'afwezig') {
			return false;
		}

		$lastUpdate = strtotime((string)($record['lastUpdate'] ?? ''));
		if ($lastUpdate === false) {
			return false;
		}

		return ($run->now - $lastUpdate) >= $run->staleSeconds;
	}//end isStale()

	/**
	 * Write afwezig with a fresh lastUpdate; a failed write is logged.
	 *
	 * @param AvailabilityRun $run The run.
	 * @param string          $id  The record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md#requirement-specialist-beschikbaarheid-cache-stays-fresh
	 */
	private function markAbsent(AvailabilityRun $run, string $id): void {
		try {
			$this->patchObjectAsArray(
				objectService: $run->objectService,
				register: $run->register,
				schema: $run->schema,
				id: $id,
				changes: [
					'status' => 'afwezig',
					'lastUpdate' => date('c'),
				],
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not age out stale specialist record: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID],
			);
		}
	}//end markAbsent()
}//end class
