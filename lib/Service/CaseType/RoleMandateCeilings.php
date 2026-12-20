<?php

/**
 * Dossiq mandate ceilings per role for one case type.
 *
 * The Decide column of a case type's rights by role: for each role, the
 * highest ceiling of the authorities its current holders hold in decidiq for
 * this case type's acts, Unlimited when one of them has no ceiling, No without
 * one, Unknown when decidiq or the role assignments cannot be read.
 *
 * The case type's acts are the values of its `decisionActs`; a case type that
 * declares none counts every authority, as a local mandate without case types
 * did.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Access\OrganisationRoles;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\RoleHolders;
use OCP\IL10N;

/**
 * Reads decidiq's authorities into one Decide cell per role.
 *
 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
 */
class RoleMandateCeilings {

	/**
	 * Constructor.
	 *
	 * @param DecidiqMandates   $mandates Asks decidiq which authorities an account holds.
	 * @param RoleHolders       $holders  Knows who holds a role today.
	 * @param OrganisationRoles $roles    Knows a role by id and by name.
	 * @param IL10N             $l10n     Words the cells.
	 */
	public function __construct(
		private readonly DecidiqMandates $mandates,
		private readonly RoleHolders $holders,
		private readonly OrganisationRoles $roles,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The Decide cell of each role.
	 *
	 * @param array<string, mixed> $caseType The effective case type.
	 * @param array<int, mixed>    $roles    The roles of the card, as the matrix names them.
	 *
	 * @return array<string, string> The cell per role.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-type-rights-by-role/specs/case-types/spec.md
	 * @spec openspec/specs/mandate-matrix/spec.md#requirement-every-mandate-question-is-asked-of-decidiq
	 */
	public function byRole(array $caseType, array $roles): array {
		$acts  = array_values(
			array_filter((array)($caseType[MandaatVerifier::ACTS_PROPERTY] ?? []), static fn (mixed $act): bool => is_string($act) && trim($act) !== '')
		);
		$cells = [];
		try {
			$known = $this->roles->all();
		} catch (RefusedException $e) {
			$known = null;
		}

		foreach ($roles as $role) {
			$cells[(string)$role] = $this->cellOf(role: (string)$role, known: $known, acts: $acts);
		}

		return $cells;
	}//end byRole()

	/**
	 * One role's cell.
	 *
	 * @param string                                $role  The role, as the matrix names it.
	 * @param array<int, array<string, mixed>>|null $known Every role, or null when they could not be read.
	 * @param array<int, string>                    $acts  The case type's acts; empty counts every authority.
	 *
	 * @return string
	 */
	private function cellOf(string $role, ?array $known, array $acts): string {
		$authorities = $this->authoritiesOf(role: $role, known: $known, acts: $acts);
		if ($authorities === null) {
			return $this->l10n->t('Unknown');
		}

		return $this->ceiling(authorities: $authorities);
	}//end cellOf()

	/**
	 * The authorities every holder of a role has for the acts; null when any of it cannot be read.
	 *
	 * @param string                                $role  The role, as the matrix names it.
	 * @param array<int, array<string, mixed>>|null $known Every role, or null when they could not be read.
	 * @param array<int, string>                    $acts  The case type's acts; empty counts every authority.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function authoritiesOf(string $role, ?array $known, array $acts): array|null {
		if ($known === null) {
			return null;
		}

		try {
			$accounts = $this->holders->holdersOf(roleKeys: $this->roles->keysOf(role: $role, roles: $known));
		} catch (RefusedException $e) {
			return null;
		}

		return $this->heldByAll(accounts: $accounts, acts: $acts);
	}//end authoritiesOf()

	/**
	 * The authorities the accounts hold that touch the acts; null when one account's mandates cannot be read.
	 *
	 * @param array<int, string> $accounts The accounts holding the role.
	 * @param array<int, string> $acts     The case type's acts.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function heldByAll(array $accounts, array $acts): array|null {
		$authorities = [];
		foreach ($accounts as $account) {
			$held = $this->mandates->heldBy(actor: $account);
			if ($held === null) {
				return null;
			}

			$authorities = array_merge($authorities, $this->touching(held: $held, acts: $acts));
		}

		return $authorities;
	}//end heldByAll()

	/**
	 * The held authorities that touch one of the acts; all of them when no acts are given.
	 *
	 * @param array<int, array<string, mixed>> $held The authorities one account holds.
	 * @param array<int, string>               $acts The case type's acts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function touching(array $held, array $acts): array {
		return array_values(array_filter($held, static fn (array $authority): bool => $acts === [] || array_intersect($acts, (array)($authority['acts'] ?? [])) !== []));
	}//end touching()

	/**
	 * The highest ceiling of a role's authorities, worded.
	 *
	 * @param array<int, array<string, mixed>> $authorities The authorities its holders hold for the case type.
	 *
	 * @return string No, Unlimited, or Up to the highest ceiling in whole euros.
	 */
	private function ceiling(array $authorities): string {
		if ($authorities === []) {
			return $this->l10n->t('No');
		}

		$highest = 0;
		foreach ($authorities as $authority) {
			$cents = ($authority['ceilingCents'] ?? null);
			if (is_int($cents) === false) {
				return $this->l10n->t('Unlimited');
			}

			$highest = max($highest, $cents);
		}

		return $this->l10n->t('Up to %s', ['€ ' . number_format(intdiv($highest, 100), 0, ',', '.')]);
	}//end ceiling()
}//end class
