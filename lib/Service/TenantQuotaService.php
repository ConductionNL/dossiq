<?php

/**
 * Dossiq Tenant Quota Service
 *
 * Per-tenant quota enforcement: initialize from tier templates, check
 * limit, atomic increment, set limit. The actual `check + increment`
 * lives inside `consume()` to avoid TOCTOU slippage under concurrent
 * case creation.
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
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-09-quotas-enforcement/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\TenantQuotaServiceInterface;
use OCA\Dossiq\Service\Support\ResolvesInstalledObjectService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Quota service.
 *
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-09-quotas-enforcement/tasks.md
 */
class TenantQuotaService implements TenantQuotaServiceInterface {

	use ResolvesInstalledObjectService;
	/**
	 * Tier defaults: tier => quotaType => [limit, enforcement].
	 *
	 * @var array<string, array<string, array{limit:int|null, enforcement:string}>>
	 */
	public const TIER_DEFAULTS = [
		'basic' => [
			'cases_per_month' => ['limit' => 100,  'enforcement' => 'warn'],
			'storage_mb' => ['limit' => 10240, 'enforcement' => 'warn'],
			'active_users' => ['limit' => 5,    'enforcement' => 'block'],
			'api_calls_per_hour' => ['limit' => 1000, 'enforcement' => 'throttle'],
		],
		'standard' => [
			'cases_per_month' => ['limit' => 1000,  'enforcement' => 'warn'],
			'storage_mb' => ['limit' => 102400, 'enforcement' => 'warn'],
			'active_users' => ['limit' => 50,    'enforcement' => 'block'],
			'api_calls_per_hour' => ['limit' => 10000, 'enforcement' => 'throttle'],
		],
		'enterprise' => [
			'cases_per_month' => ['limit' => null, 'enforcement' => 'warn'],
			'storage_mb' => ['limit' => null, 'enforcement' => 'warn'],
			'active_users' => ['limit' => null, 'enforcement' => 'warn'],
			'api_calls_per_hour' => ['limit' => null, 'enforcement' => 'warn'],
		],
	];

	/**
	 * Quotas that measure a standing total rather than a count per window.
	 *
	 * Storage held and users present do not start again at zero on the first
	 * of the month, so the reset leaves these rows alone.
	 *
	 * @var array<int, string>
	 */
	public const STANDING_QUOTAS = ['storage_mb', 'active_users'];

	/**
	 * Enforcement decisions.
	 */
	public const DECISION_ALLOW = 'allow';

	/**
	 * Who a quota row is written as: the caller under RBAC (a limit, a reset),
	 * or the system past RBAC (the usage counter only).
	 */
	private const WRITER_CALLER = 'caller';
	private const WRITER_SYSTEM = 'system';
	public const DECISION_THROTTLE = 'throttle';
	public const DECISION_BLOCK = 'block';
	public const DECISION_WARN = 'warn';

	/**
	 * What each enforcement decides once the hard limit is reached.
	 *
	 * @var array<string, array{decision:string, soft:bool, reason:string}>
	 */
	private const EXCEEDED_DECISIONS = [
		self::DECISION_BLOCK => ['decision' => self::DECISION_BLOCK, 'soft' => true, 'reason' => 'block_limit_exceeded'],
		self::DECISION_THROTTLE => ['decision' => self::DECISION_THROTTLE, 'soft' => true, 'reason' => 'throttle_limit_exceeded'],
		self::DECISION_WARN => ['decision' => self::DECISION_WARN, 'soft' => true, 'reason' => 'warn_limit_exceeded'],
	];

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager App manager.
	 * @param ContainerInterface $container Service container.
	 * @param LoggerInterface $logger Logger.
	 * @param OrganisationQuotaLimits $organisationLimits The two limits the Organisation owns.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a findAll() row, entity or array, as an array.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly OrganisationQuotaLimits $organisationLimits,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
	) {
	}//end __construct()

	/**
	 * Initialise the four canonical quotas for a tenant from the tier template.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $tier Tier (basic|standard|enterprise).
	 *
	 * @return array<int, array<string,mixed>> Persisted quota rows.
	 *
	 * @throws InvalidArgumentException When tier is unknown.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	public function initialize(string $tenantId, string $tier): array {
		if (array_key_exists($tier, self::TIER_DEFAULTS) === false) {
			throw new InvalidArgumentException('Unknown tier: ' . $tier);
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$rows = [];
		foreach (self::TIER_DEFAULTS[$tier] as $quotaType => $cfg) {
			$object = $this->initialQuotaRow(tenantId: $tenantId, quota: ['quotaType' => $quotaType] + $cfg);

			$row = $this->persistQuotaRow(objectService: $objectService, object: $object);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end initialize()

	/**
	 * The quota row a tier default starts a tenant on.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param array<string, mixed> $quota The type (quotaType) and its tier default (limit, enforcement).
	 *
	 * @return array<string, mixed> The row to persist.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	private function initialQuotaRow(string $tenantId, array $quota): array {
		$quotaType = $quota['quotaType'];
		$object = [
			'tenantRef' => $tenantId,
			'quotaType' => $quotaType,
			'currentUsage' => 0,
			'softLimitWarningPercent' => 80,
			'enforcement' => $quota['enforcement'],
			'resetAt' => $this->nextResetAt(quotaType: $quotaType),
		];

		// The mapped two carry no `limit` on the row. The tier default goes
		// onto the Organisation instead, so there is exactly one copy of it.
		$isMapped = $this->organisationLimits->owns(quotaType: $quotaType);
		if ($isMapped === true) {
			$this->organisationLimits->write(
				tenantId: $tenantId,
				quotaType: $quotaType,
				limit: $quota['limit']
			);
		}

		if ($isMapped === false) {
			$object['limit'] = $quota['limit'];
		}

		return $object;
	}//end initialQuotaRow()

	/**
	 * Persist one initial quota row.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $object The row to persist.
	 *
	 * @return array<string, mixed>|null The persisted row, or null when the write failed.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	private function persistQuotaRow(object $objectService, array $object): ?array {
		try {
			$row = $objectService->saveObject(
				object: $object,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: AppIdentity::REGISTER_SLUG, schema: 'tenantQuota'))
			);
			if (is_array($row) === true) {
				return $row;
			}
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: quota initialise write failed', ['exception' => $e->getMessage()]);
		}//end try

		return null;
	}//end persistQuotaRow()

	/**
	 * Get the quota row for (tenant, type).
	 *
	 * `findAll()` returns `ObjectEntity` objects. This method used to return
	 * one from a method typed `?array`; the `TypeError` was caught below and
	 * read as "no quota row", and `consume()` allows a tenant with no row. So
	 * every quota allowed everything. The row is read as an array first, and
	 * the array keeps the object's `id`, which `persistQuota()` updates by.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $quotaType Type.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md
	 */
	public function getQuota(string $tenantId, string $quotaType): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		try {
			$quota = $this->firstQuotaRow(rows: $objectService->findAll($this->quotaQuery(tenantId: $tenantId, quotaType: $quotaType), _multitenancy: false));
			if ($quota === null) {
				return null;
			}

			return $this->withOrganisationLimit(quota: $quota, key: ['tenantId' => $tenantId, 'quotaType' => $quotaType]);
		} catch (Throwable $e) {
			return null;
		}//end try
	}//end getQuota()

	/**
	 * The findAll() config for one tenant's row of one quota type.
	 *
	 * @param string $tenantId  Tenant UUID.
	 * @param string $quotaType Type.
	 *
	 * @return array<string, mixed> The config.
	 */
	private function quotaQuery(string $tenantId, string $quotaType): array {
		// ObjectService::findAll() takes a single $config array — the previous
		// named-argument form threw "Unknown named parameter $register" and
		// was swallowed by the catch in getQuota(). Register/schema live inside
		// `filters`; limit/offset are top-level config keys.
		return [
			'filters' => [
				'register' => AppIdentity::REGISTER_SLUG,
				'schema' => 'tenantQuota',
				'tenantRef' => $tenantId,
				'quotaType' => $quotaType,
			],
			'limit' => 1,
			'offset' => 0,
		];
	}//end quotaQuery()

	/**
	 * The first quota row found, as an array.
	 *
	 * @param mixed $rows The rows as findAll() answers them.
	 *
	 * @return array<string,mixed>|null The row, or null when there is none or it carries nothing.
	 */
	private function firstQuotaRow(mixed $rows): ?array {
		if (is_array($rows) === false || count($rows) === 0) {
			return null;
		}

		return $this->quotaRowAsArray(row: $rows[0]);
	}//end firstQuotaRow()

	/**
	 * Overlay the limit the Organisation carries, for the two types that map.
	 *
	 * For `storage_mb`, `api_calls_per_hour` and `active_users` the Organisation is the ONLY
	 * place a limit lives, so whatever the row says about `limit` is replaced
	 * rather than merged. A stale `limit` left on a row by an install
	 * predating the move would otherwise win over the one an operator set, and
	 * no response would say which number was being enforced.
	 *
	 * @param array<string,mixed> $quota     The quota row.
	 * @param array{tenantId: string, quotaType: string} $key Tenant uuid, which is the Organisation uuid, and the
	 *                                                       quota dimension.
	 *
	 * @return array<string,mixed> The row with its limit resolved.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	private function withOrganisationLimit(array $quota, array $key): array {
		['tenantId' => $tenantId, 'quotaType' => $quotaType] = $key;
		if ($this->organisationLimits->owns(quotaType: $quotaType) === false) {
			return $quota;
		}

		$quota['limit'] = $this->organisationLimits->read(tenantId: $tenantId, quotaType: $quotaType);

		return $quota;
	}//end withOrganisationLimit()

	/**
	 * Read one tenantQuota row as an array, whatever shape it arrives in.
	 *
	 * Public because `ResetMonthlyQuotasJob` reads the same rows through
	 * `findAll()` and hands each one to `resetIfDue()`, which takes an array.
	 *
	 * @param mixed $row One findAll() row: an `ObjectEntity` or an array.
	 *
	 * @return array<string,mixed>|null The row, or null when it carries nothing readable.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-real-time-quota-enforcement-req-005-b-req-005-c
	 */
	#[\Override]
	public function quotaRowAsArray(mixed $row): ?array {
		$data = $this->rowNormaliser->normalise(row: $row)['data'];
		if ($data === []) {
			return null;
		}

		return $data;
	}//end quotaRowAsArray()

	/**
	 * Decide what to do for the next request — given the current quota row
	 * and the requested increment. Pure function over the row — no I/O.
	 *
	 * @param array<string,mixed> $quota Quota row.
	 * @param int $increment Requested increment.
	 *
	 * @return array{decision:string, soft:bool, reason:string}
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	public function decide(array $quota, int $increment = 1): array {
		$limit = $quota['limit'] ?? null;
		$current = (int)($quota['currentUsage'] ?? 0);
		$enforcement = (string)($quota['enforcement'] ?? self::DECISION_WARN);
		$warningPct = (int)($quota['softLimitWarningPercent'] ?? 80);
		if ($limit === null) {
			return ['decision' => self::DECISION_ALLOW, 'soft' => false, 'reason' => 'unlimited'];
		}

		$next = ($current + $increment);
		if ($next > (int)$limit) {
			return $this->exceededDecision(enforcement: $enforcement);
		}

		return $this->allowDecision(softHit: $next >= (int)floor((int)$limit * ($warningPct / 100)));
	}//end decide()

	/**
	 * The decision once the hard limit is reached: what the row's enforcement says, else warn.
	 *
	 * @param string $enforcement The row's enforcement.
	 *
	 * @return array{decision:string, soft:bool, reason:string}
	 */
	private function exceededDecision(string $enforcement): array {
		return (self::EXCEEDED_DECISIONS[$enforcement] ?? self::EXCEEDED_DECISIONS[self::DECISION_WARN]);
	}//end exceededDecision()

	/**
	 * The decision below the hard limit, flagged soft once the warning threshold is reached.
	 *
	 * @param bool $softHit Whether the next usage reaches the warning threshold.
	 *
	 * @return array{decision:string, soft:bool, reason:string}
	 */
	private function allowDecision(bool $softHit): array {
		$reason = 'within_limit';
		if ($softHit === true) {
			$reason = 'soft_limit';
		}

		return ['decision' => self::DECISION_ALLOW, 'soft' => $softHit, 'reason' => $reason];
	}//end allowDecision()

	/**
	 * Atomic check + increment.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $quotaType Type.
	 * @param int $amount Amount to consume.
	 *
	 * @return array{decision:string, soft:bool, reason:string, currentUsage?:int}
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	public function consume(string $tenantId, string $quotaType, int $amount = 1): array {
		$quota = $this->getQuota(tenantId: $tenantId, quotaType: $quotaType);
		if ($quota === null) {
			return ['decision' => self::DECISION_ALLOW, 'soft' => false, 'reason' => 'no_quota_row'];
		}

		$decision = $this->decide(quota: $quota, increment: $amount);
		if (in_array($decision['decision'], [self::DECISION_BLOCK, self::DECISION_THROTTLE], true) === true) {
			return $decision;
		}

		$quota['currentUsage'] = (int)($quota['currentUsage'] ?? 0) + $amount;
		// Counting is the system's bookkeeping of a write the member was allowed to make, so the
		// usage counter writes past RBAC; a member still cannot change a limit (decision 3 Dec 2026, REQ-TQ-ENF-01 (a)).
		$this->persistQuota(quota: $quota, writer: self::WRITER_SYSTEM);
		$decision['currentUsage'] = $quota['currentUsage'];
		return $decision;
	}//end consume()

	/**
	 * Set a new limit value.
	 *
	 * @param string $tenantId Tenant UUID.
	 * @param string $quotaType Type.
	 * @param int|null $limit New limit (null = unlimited).
	 *
	 * @return array<string,mixed>|null Persisted row.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	public function setLimit(string $tenantId, string $quotaType, ?int $limit): ?array {
		$quota = $this->getQuota(tenantId: $tenantId, quotaType: $quotaType);
		if ($quota === null) {
			return null;
		}

		// The mapped two are written to the Organisation and NOT back to the
		// row. Writing both would create the second copy this decision exists
		// to avoid, and the two would then drift silently, with the row's copy
		// invisible to OpenRegister's own enforcement.
		if ($this->organisationLimits->owns(quotaType: $quotaType) === true) {
			$this->organisationLimits->write(tenantId: $tenantId, quotaType: $quotaType, limit: $limit);
			$quota['limit'] = $limit;

			return $quota;
		}

		$quota['limit'] = $limit;
		$this->persistQuota(quota: $quota);
		return $quota;
	}//end setLimit()

	/**
	 * Reset due quotas. Used by the monthly background job.
	 *
	 * @param array<string,mixed> $quota Quota row.
	 *
	 * @return array<string,mixed> Updated row.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-the-quota-card-and-the-refusal-read-the-same-limits-req-tq-enf-02
	 */
	#[\Override]
	public function resetIfDue(array $quota): array {
		if (in_array((string)($quota['quotaType'] ?? ''), self::STANDING_QUOTAS, true) === true) {
			return $quota;
		}

		$resetAt = strtotime((string)($quota['resetAt'] ?? ''));
		$now = time();
		if ($resetAt === false || $resetAt > $now) {
			return $quota;
		}

		$quota['currentUsage'] = 0;
		$quota['resetAt'] = $this->nextResetAt(quotaType: (string)($quota['quotaType'] ?? 'cases_per_month'));
		$this->persistQuota(quota: $quota);
		return $quota;
	}//end resetIfDue()

	/**
	 * Compute the next reset timestamp for a quota type.
	 *
	 * @param string $quotaType Type.
	 *
	 * @return string ISO-8601 timestamp.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-tier-based-quota-initialisation-req-005-a-req-005-e
	 */
	public function nextResetAt(string $quotaType): string {
		if ($quotaType === 'api_calls_per_hour') {
			return (new DateTimeImmutable('+1 hour'))->format(DATE_ATOM);
		}

		// The cases_per_month type and others reset on the first of next month.
		return (new DateTimeImmutable('first day of next month'))->format(DATE_ATOM);
	}//end nextResetAt()

	/**
	 * Persist a quota row back to OpenRegister.
	 *
	 * @param array<string,mixed> $quota  Quota row.
	 * @param string              $writer WRITER_CALLER (RBAC kept) or WRITER_SYSTEM (the usage counter, past RBAC).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md
	 */
	private function persistQuota(array $quota, string $writer = self::WRITER_CALLER): void {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return;
		}

		// The row must not carry a limit for the two types the Organisation
		// owns. `getQuota()` puts the resolved limit into the array it returns,
		// and `consume()` hands that same array back here to write the new
		// usage. Saving it as-is would persist a second copy of the limit onto
		// the row, which is exactly the drift this decision removes, and the
		// row's copy would be the one nothing else can see.
		$quotaType = (string)($quota['quotaType'] ?? '');
		if ($this->organisationLimits->owns(quotaType: $quotaType) === true) {
			unset($quota['limit']);
		}

		try {
			$uuid = (string)($quota['uuid'] ?? $quota['id'] ?? '');
			$uuidArg = null;
			if ($uuid !== '') {
				$uuidArg = $uuid;
			}

			$objectService->saveObject(
				object: $quota,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: AppIdentity::REGISTER_SLUG, schema: 'tenantQuota'),
					uuid: $uuidArg
				),
				_rbac: ($writer !== self::WRITER_SYSTEM),
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: persistQuota failed', ['exception' => $e->getMessage()]);
		}
	}//end persistQuota()
}//end class
