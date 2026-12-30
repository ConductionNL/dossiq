<?php

/**
 * Dossiq Share Maintenance Background Job
 *
 * Daily job for share expiration reminders and cleanup.
 *
 * @category BackgroundJob
 * @package  OCA\Dossiq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use DateTime;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Daily background job that manages share lifecycle.
 *
 * Checks for shares expiring within 3 days and sends reminder
 * notifications to case workers.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class ShareMaintenanceJob extends TimedJob {
	/**
	 * Days before expiration to send a reminder.
	 */
	private const REMINDER_DAYS = 3;

	/**
	 * How many shares one read returns.
	 *
	 * @var int
	 */
	private const PAGE_SIZE = 500;

	/**
	 * How many pages one run reads at most, so a run never walks an unbounded register.
	 *
	 * @var int
	 */
	private const MAX_PAGES = 20;

	/**
	 * Constructor for the ShareMaintenanceJob.
	 *
	 * @param ITimeFactory $time The time factory
	 * @param SettingsServiceInterface $settingsService The settings service
	 * @param IAppManager $appManager The app manager
	 * @param ContainerInterface $container The DI container
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private SettingsServiceInterface $settingsService,
		private IAppManager $appManager,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		// Run once per day (86400 seconds).
		$this->setInterval(seconds: 86400);
	}//end __construct()

	/**
	 * Execute the share maintenance job.
	 *
	 * @param mixed $argument Job argument (unused)
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	protected function run($argument): void {
		$objectService = $this->objectService();
		$filters = $this->shareFilters();
		if ($objectService === null || $filters === null) {
			return;
		}

		try {
			$this->reportExpiringShares(objectService: $objectService, filters: $filters);
		} catch (\Exception $e) {
			$this->logger->error(
				'Dossiq: ShareMaintenanceJob failed',
				['exception' => $e->getMessage()]
			);
		}//end try
	}//end run()

	/**
	 * Log a reminder for every share that expires within the reminder window.
	 *
	 * Reads in pages so memory stays bounded, and stops after MAX_PAGES.
	 *
	 * @param object                             $objectService OpenRegister's ObjectService.
	 * @param array{register: int, schema: int} $filters       The register and schema of the case shares.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function reportExpiringShares(object $objectService, array $filters): void {
		$reminderDate = new DateTime('+' . self::REMINDER_DAYS . ' days');
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$shares = $objectService->findAll(
				['filters' => $filters, 'limit' => self::PAGE_SIZE, 'offset' => ($page * self::PAGE_SIZE)],
			);
			foreach ($shares as $share) {
				$this->reportExpiringShare(share: $share, reminderDate: $reminderDate);
			}

			if (count($shares) < self::PAGE_SIZE) {
				return;
			}
		}
	}//end reportExpiringShares()

	/**
	 * OpenRegister's ObjectService, or null when OpenRegister is not there.
	 *
	 * @return object|null
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function objectService(): ?object {
		if (in_array('openregister', $this->appManager->getInstalledApps()) === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Exception $e) {
			$this->logger->error(
				'Dossiq: ShareMaintenanceJob could not get ObjectService',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end objectService()

	/**
	 * The register and schema of the case shares, or null when they are not configured.
	 *
	 * @return array{register: int, schema: int}|null
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function shareFilters(): ?array {
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_share_schema');
		if (empty($register) === true || empty($schema) === true) {
			return null;
		}

		return ['register' => (int)$register, 'schema' => (int)$schema];
	}//end shareFilters()

	/**
	 * Log a reminder when a single share expires within the reminder window.
	 *
	 * Revoked shares are skipped, as are shares without an expiry date and
	 * shares whose expiry lies outside the window (already lapsed, or further
	 * away than self::REMINDER_DAYS).
	 *
	 * @param mixed $share One share entry, either an array or an object exposing jsonSerialize()
	 * @param DateTime $reminderDate The upper bound of the reminder window
	 *
	 * @return void
	 */
	private function reportExpiringShare(mixed $share, DateTime $reminderDate): void {
		$shareData = $share;
		if (is_object($share) === true) {
			$shareData = $share->jsonSerialize();
		}

		// Skip revoked shares.
		if (empty($shareData['revokedAt']) === false) {
			return;
		}

		// Check if share expires within reminder window.
		if (empty($shareData['expiresAt']) === true) {
			return;
		}

		$expiresAt = new DateTime($shareData['expiresAt']);
		if ($expiresAt <= $reminderDate && $expiresAt > new DateTime()) {
			$this->logger->info(
				'Dossiq: Share expiring soon',
				[
					'shareId' => ($shareData['id'] ?? 'unknown'),
					'expiresAt' => $shareData['expiresAt'],
					'createdBy' => ($shareData['createdBy'] ?? 'unknown'),
				]
			);
		}
	}//end reportExpiringShare()
}//end class
