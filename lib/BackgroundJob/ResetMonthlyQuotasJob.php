<?php

/**
 * Dossiq Reset Monthly Quotas Job.
 *
 * Daily background job that scans tenant quotas and resets those whose
 * `resetAt` window has elapsed.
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
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-09-quotas-enforcement/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\BackgroundJob;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\TenantQuotaServiceInterface;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCA\Dossiq\Service\ServiceAccount\ServiceAccountUnavailableException;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resets monthly + hourly quotas after their window elapses.
 *
 * It runs as the background service account, because cron has no user and
 * OpenRegister refuses a write from nobody.
 *
 * Decided 8 Dec 2026 (#3458): on a multi-tenant instance the reset covers the
 * quota rows of EVERY organisation, not only those of the account's own
 * organisation. The read leaves multitenancy off; the write already did.
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-09-quotas-enforcement/tasks.md
 */
class ResetMonthlyQuotasJob extends TimedJob {
	/**
	 * Interval — once per day.
	 */
	private const INTERVAL_SECONDS = 86400;

	/**
	 * The query for every tenant quota row.
	 *
	 * ObjectService::findAll() takes a single $config array — the previous
	 * named-argument form (register:/schema:/limit:/offset:) threw
	 * "Unknown named parameter $register" and was swallowed by the catch in
	 * the run, so this job never reset a single quota. Register/schema are
	 * read from inside `filters`; limit/offset are top-level config keys.
	 */
	private const QUOTA_QUERY = [
		'filters' => [
			'register' => AppIdentity::REGISTER_SLUG,
			'schema' => 'tenantQuota',
		],
		'limit' => 1000,
		'offset' => 0,
	];

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time Time factory.
	 * @param TenantQuotaServiceInterface $quotaService Tenant quota service.
	 * @param IAppManager $appManager App manager.
	 * @param ContainerInterface $container Service container.
	 * @param LoggerInterface $logger Logger.
	 * @param BackgroundServiceAccount $serviceAccount The account the run writes as.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly TenantQuotaServiceInterface $quotaService,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly BackgroundServiceAccount $serviceAccount,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Run once as the background service account.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-monthly-quota-reset-req-005-d
	 */
	#[Override]
	protected function run($argument): void {
		try {
			$this->serviceAccount->runAs(operation: fn () => $this->work());
		} catch (ServiceAccountUnavailableException $e) {
			// Already logged as an error and told to the admins. Nothing was
			// read, sent or written; the next run tries again.
			return;
		}
	}//end run()

	/**
	 * Reset monthly quotas for all tenants when their period is due.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-monthly-quota-reset-req-005-d
	 */
	private function work(): void {
		$rows = $this->quotaRows();
		if ($rows === null) {
			return;
		}

		$resetCount = $this->resetDueQuotas(rows: $rows);
		if ($resetCount > 0) {
			$this->logger->info('Dossiq: ResetMonthlyQuotasJob reset ' . $resetCount . ' quotas');
		}
	}//end work()

	/**
	 * Every tenant quota row, or null when they cannot be read.
	 *
	 * @return array<mixed>|null
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-monthly-quota-reset-req-005-d
	 */
	private function quotaRows(): ?array {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		try {
			// Every organisation's rows, not only the account's own (#3458): on a
			// multi-tenant instance each tenant has its own quota rows, and the
			// reset is a system sweep that no organisation runs for itself.
			$rows = $objectService->findAll(self::QUOTA_QUERY, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: ResetMonthlyQuotasJob fetch failed', ['exception' => $e->getMessage()]);
			return null;
		}

		if (is_array($rows) === false) {
			return null;
		}

		return $rows;
	}//end quotaRows()

	/**
	 * OpenRegister's ObjectService, or null when OpenRegister is not there.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-monthly-quota-reset-req-005-d
	 */
	private function objectService(): ?object {
		// IAppManager::getInstalledApps() declares its array return in PHPDoc
		// only, so normalise defensively before the membership test.
		$installed = (array)$this->appManager->getInstalledApps();
		if (in_array('openregister', $installed, true) === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			$this->logger->info('Dossiq: ResetMonthlyQuotasJob — OR ObjectService unavailable');
			return null;
		}
	}//end objectService()

	/**
	 * Reset every quota row whose window has passed.
	 *
	 * `findAll()` returns ObjectEntity objects. This loop used to index them as
	 * arrays, outside any catch, so the job died on the first row of every run
	 * and no quota was ever reset. Each row is read as an array first: once the
	 * quota lookup reads rows too, a counter that is never reset keeps a `block`
	 * quota refusing long after its window has passed.
	 *
	 * @param array<int, mixed> $rows The tenantQuota rows as findAll() returned them.
	 *
	 * @return int How many quotas went from some usage back to zero.
	 */
	private function resetDueQuotas(array $rows): int {
		$resetCount = 0;
		foreach ($rows as $entity) {
			$row = $this->quotaService->quotaRowAsArray(row: $entity);
			if ($row === null) {
				continue;
			}

			$before = (int)($row['currentUsage'] ?? 0);
			$after = $this->quotaService->resetIfDue($row);
			if ((int)($after['currentUsage'] ?? 0) === 0 && $before > 0) {
				$resetCount++;
			}
		}

		return $resetCount;
	}//end resetDueQuotas()
}//end class
