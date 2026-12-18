<?php

/**
 * Organisation Quota Limits
 *
 * The two quota limits that live on the Organisation, and the unit conversion
 * they need.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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
 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\OrganisationQuotaLimitsInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Reads and writes the quota limits that the Organisation owns.
 *
 * Decision 2b and 272. `storage_mb` maps to `Organisation.storageQuota`,
 * `api_calls_per_hour` to `Organisation.requestQuota` and `active_users` to
 * `Organisation.userQuota`. For those three the row keeps what the entity has
 * no home for, `currentUsage`, `resetAt`, `softLimitWarningPercent` and
 * `enforcement`, and stops carrying `limit`. One limit, in one place, so the
 * organisation page's quota card and the refusal read the same number.
 *
 * `cases_per_month` is a monthly count with no column and stays a row exactly
 * as it is, limit included. `bandwidthQuota` and `objectQuota` have no dossiq
 * counterpart and stay OpenRegister's alone.
 *
 * This lives beside `TenantQuotaService` rather than inside it because the
 * service was already at the complexity ceiling, and because the mapping is a
 * fact about the two data models rather than about quota arithmetic.
 *
 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
 */
class OrganisationQuotaLimits implements OrganisationQuotaLimitsInterface {
	/**
	 * Quota type to the Organisation column that carries its limit.
	 *
	 * @var array<string, string>
	 */
	public const COLUMNS = [
		'storage_mb' => 'storageQuota',
		'api_calls_per_hour' => 'requestQuota',
		'active_users' => 'userQuota',
	];

	/**
	 * Bytes in a megabyte.
	 *
	 * `storage_mb` is counted in megabytes and `storageQuota` is stored in
	 * bytes, so the two are converted rather than compared. A limit written in
	 * MB and read back as bytes would read as roughly a million times more
	 * headroom than the tenant has, and nothing would say so.
	 */
	public const BYTES_PER_MB = 1048576;

	/**
	 * Constructor.
	 *
	 * @param IAppManager                $appManager    App manager, for the OpenRegister availability check.
	 * @param ContainerInterface         $container     DI container, resolves the OrganisationMapper.
	 * @param TenantOrganisationResolver $organisations Resolves the Organisation by uuid.
	 * @param LoggerInterface            $logger        Logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly TenantOrganisationResolver $organisations,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this quota type's limit lives on the Organisation.
	 *
	 * @param string $quotaType The quota dimension.
	 *
	 * @return boolean Whether the Organisation owns the limit.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	public function owns(string $quotaType): bool {
		return array_key_exists($quotaType, self::COLUMNS);
	}//end owns()

	/**
	 * Read the limit the Organisation carries, in the quota's own units.
	 *
	 * Null means unlimited, and an unresolvable Organisation gives null on
	 * purpose. That is the same answer this path gave before the limits moved:
	 * refusing traffic because a lookup failed would take a tenant offline
	 * over an unavailable service, and OpenRegister's own TenantQuotaMiddleware
	 * is what enforces requestQuota.
	 *
	 * @param string $tenantId  Tenant uuid, which is the Organisation uuid.
	 * @param string $quotaType The quota dimension.
	 *
	 * @return integer|null The limit, or null for unlimited.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	#[Override]
	public function read(string $tenantId, string $quotaType): ?int {
		$column = (self::COLUMNS[$quotaType] ?? null);
		if ($column === null) {
			return null;
		}

		$organisation = $this->organisations->findOrganisation(uuid: $tenantId);
		if ($organisation === null) {
			return null;
		}

		$stored = $organisation->{'get' . ucfirst($column)}();
		if ($stored === null) {
			return null;
		}

		return $this->fromStoredUnits(quotaType: $quotaType, stored: (int)$stored);
	}//end read()

	/**
	 * Write a limit onto the Organisation.
	 *
	 * @param string       $tenantId  Tenant uuid, which is the Organisation uuid.
	 * @param string       $quotaType The quota dimension.
	 * @param integer|null $limit     The limit in the quota's own units, or null for unlimited.
	 *
	 * @return boolean Whether the limit was written.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	#[Override]
	public function write(string $tenantId, string $quotaType, ?int $limit): bool {
		$column = (self::COLUMNS[$quotaType] ?? null);
		$mapper = $this->getOrganisationMapper();
		$organisation = $this->organisations->findOrganisation(uuid: $tenantId);
		if ($column === null || $mapper === null || $organisation === null) {
			$this->logger->warning(
				'Dossiq: quota limit not written onto the organisation',
				['tenantId' => $tenantId, 'quotaType' => $quotaType],
			);
			return false;
		}

		$organisation->{'set' . ucfirst($column)}($this->storedUnits(quotaType: $quotaType, limit: $limit));

		return $this->saved(mapper: $mapper, organisation: $organisation, context: ['tenantId' => $tenantId, 'quotaType' => $quotaType]);
	}//end write()

	/**
	 * A limit in the column's stored units, null staying unlimited.
	 *
	 * @param string       $quotaType The quota dimension.
	 * @param integer|null $limit     The limit in the quota's own units, or null for unlimited.
	 *
	 * @return integer|null The stored value.
	 */
	private function storedUnits(string $quotaType, ?int $limit): ?int {
		$stored = null;
		if ($limit !== null) {
			$stored = $this->toStoredUnits(quotaType: $quotaType, limit: $limit);
		}

		return $stored;
	}//end storedUnits()

	/**
	 * Save the Organisation carrying a new limit.
	 *
	 * @param object               $mapper       OpenRegister's OrganisationMapper.
	 * @param object               $organisation The Organisation.
	 * @param array<string, mixed> $context      The tenant and quota type, for the log.
	 *
	 * @return boolean Whether the limit was written.
	 */
	private function saved(object $mapper, object $organisation, array $context): bool {
		try {
			$mapper->update($organisation);
			return true;
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: failed to write a quota limit onto the organisation',
				[...$context, 'exception' => $e->getMessage()],
			);
			return false;
		}
	}//end saved()

	/**
	 * Convert a stored column value into the quota's own units.
	 *
	 * @param string  $quotaType The quota dimension.
	 * @param integer $stored    The column value.
	 *
	 * @return integer The limit in the quota's own units.
	 */
	private function fromStoredUnits(string $quotaType, int $stored): int {
		if ($quotaType === 'storage_mb') {
			return intdiv($stored, self::BYTES_PER_MB);
		}

		return $stored;
	}//end fromStoredUnits()

	/**
	 * Convert a limit in the quota's own units into the stored column value.
	 *
	 * @param string  $quotaType The quota dimension.
	 * @param integer $limit     The limit in the quota's own units.
	 *
	 * @return integer The column value.
	 */
	private function toStoredUnits(string $quotaType, int $limit): int {
		if ($quotaType === 'storage_mb') {
			return ($limit * self::BYTES_PER_MB);
		}

		return $limit;
	}//end toStoredUnits()

	/**
	 * Resolve OpenRegister's OrganisationMapper when the app is installed.
	 *
	 * @return object|null The mapper, or null when unavailable.
	 */
	private function getOrganisationMapper(): ?object {
		$lookup = new OrganisationLookup(appManager: $this->appManager, container: $this->container);
		return $lookup->mapper(logger: $this->logger, failureMessage: 'Dossiq: could not resolve OrganisationMapper for a quota limit');
	}//end getOrganisationMapper()
}//end class
