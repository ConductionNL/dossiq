<?php

/**
 * Dossiq Tenant Package Standing
 *
 * Whether a tenant is within its package, and the line that says so: the
 * Quota tile of board DqTenant's Facturatie card ("Binnen het pakket, 0 van
 * 5.000 zaken, 1 van 50 gebruikers"). The figures are OpenRegister's own: the
 * organisation's object and user limits and the usage it measures, the same
 * numbers the Quota card draws.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Tenant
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
 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Tenant;

use OCA\Dossiq\Service\TenantOrganisationResolver;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Within or over the package, from OpenRegister's organisation quota and usage.
 *
 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
 */
class TenantPackageStanding {
	/**
	 * OpenRegister's usage measurement, resolved by name so dossiq loads without it.
	 */
	private const USAGE_SERVICE = 'OCA\OpenRegister\Service\OrganisationUsageServiceInterface';

	/**
	 * Constructor.
	 *
	 * @param TenantOrganisationResolver $organisations Finds the tenant's organisation.
	 * @param ContainerInterface         $container     Resolves OpenRegister's usage measurement.
	 * @param BillingWords               $words         Numbers in the reader's format.
	 * @param IL10N                      $l10n          Words the standing.
	 * @param LoggerInterface            $logger        Logger.
	 */
	public function __construct(
		private readonly TenantOrganisationResolver $organisations,
		private readonly ContainerInterface $container,
		private readonly BillingWords $words,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The tenant's standing, or null when its organisation or usage cannot be read.
	 *
	 * @param string $tenantId The tenant (organisation) uuid.
	 *
	 * @return array{within: bool, state: string, line: string}|null
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function standing(string $tenantId): ?array {
		$figures = $this->figures(tenantId: $tenantId);
		if ($figures === null) {
			return null;
		}

		return $this->describe(figures: $figures);
	}//end standing()

	/**
	 * Within or over the package, for the case and user figures given.
	 *
	 * @param array{cases: int, caseLimit: int|null, users: int, userLimit: int|null} $figures Usage and limits; a null limit is unlimited.
	 *
	 * @return array{within: bool, state: string, line: string}
	 *
	 * @spec openspec/changes/tenant-quotas-enforced-and-billing-shown/specs/tenant-quotas/spec.md#requirement-an-administrator-sees-and-runs-a-tenants-monthly-billing-req-tq-bill-01
	 */
	public function describe(array $figures): array {
		$within = (self::fits(used: $figures['cases'], limit: $figures['caseLimit'])
			&& self::fits(used: $figures['users'], limit: $figures['userLimit']));

		$state = $this->l10n->t('Over the package');
		if ($within === true) {
			$state = $this->l10n->t('Within the package');
		}

		return [
			'within' => $within,
			'state' => $state,
			'line' => $this->l10n->t(
				'%1$s cases, %2$s users',
				[
					$this->part(used: $figures['cases'], limit: $figures['caseLimit']),
					$this->part(used: $figures['users'], limit: $figures['userLimit']),
				]
			),
		];
	}//end describe()

	/**
	 * "0 of 5,000", or the bare count when there is no limit.
	 *
	 * @param int      $used  The usage.
	 * @param int|null $limit The limit, null for unlimited.
	 *
	 * @return string The part.
	 */
	private function part(int $used, ?int $limit): string {
		if ($limit === null) {
			return $this->words->number(count: $used);
		}

		return $this->l10n->t('%1$s of %2$s', [$this->words->number(count: $used), $this->words->number(count: $limit)]);
	}//end part()

	/**
	 * Whether a usage stays within its limit; no limit always fits.
	 *
	 * @param int      $used  The usage.
	 * @param int|null $limit The limit.
	 *
	 * @return bool Whether it fits.
	 */
	private static function fits(int $used, ?int $limit): bool {
		return ($limit === null || $used <= $limit);
	}//end fits()

	/**
	 * The organisation's case and user usage and limits, as OpenRegister measures them.
	 *
	 * @param string $tenantId The tenant (organisation) uuid.
	 *
	 * @return array{cases: int, caseLimit: int|null, users: int, userLimit: int|null}|null
	 */
	private function figures(string $tenantId): ?array {
		$organisation = $this->organisations->findOrganisation(uuid: $tenantId);
		if ($organisation === null) {
			return null;
		}

		if (interface_exists(self::USAGE_SERVICE) === false) {
			$this->logger->warning('Dossiq: OpenRegister measures no organisation usage here, so the billing overview has no package standing');
			return null;
		}

		$usage = $this->container->get(self::USAGE_SERVICE)->measure(organisation: $organisation);
		$quota = ($organisation->jsonSerialize()['quota'] ?? []);

		return [
			'cases' => (int)($usage['objects'] ?? 0),
			'caseLimit' => self::limit(value: ($quota['objects'] ?? null)),
			'users' => (int)($usage['users'] ?? 0),
			'userLimit' => self::limit(value: ($quota['users'] ?? null)),
		];
	}//end figures()

	/**
	 * A stored limit as an int, or null for unlimited.
	 *
	 * @param mixed $value The stored limit.
	 *
	 * @return int|null The limit.
	 */
	private static function limit(mixed $value): ?int {
		if (is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end limit()
}//end class
