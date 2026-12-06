<?php

/**
 * Dossiq Single-Role Routing Strategy
 *
 * Returns all participants currently bound to the rule's `roleType` on the
 * case in case-role creation order. Used as the default normalised form of
 * the legacy `WorkflowStep.assigneeRole` field.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Routing\Strategy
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Routing\Strategy;

use OCA\Dossiq\Service\Routing\RoutingStrategyInterface;
use Override;

/**
 * Single-role strategy.
 *
 * @spec openspec/changes/archive/2026-05-11-role-based-step-routing/tasks.md#T03
 */
class SingleRoleStrategy implements RoutingStrategyInterface {
	/**
	 * {@inheritDoc}
	 *
	 * @return string The strategy name.
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md
	 */
	#[Override]
	public function name(): string {
		return 'single-role';
	}//end name()

	/**
	 * Return all participants whose role binding matches `rule.roleType`.
	 *
	 * Sorts case-role objects by their creation timestamp (`created` /
	 * `@self.created`) so callers see a stable, predictable order. Missing
	 * timestamps degrade gracefully to the input order.
	 *
	 * @param array<string, mixed> $rule The routing rule
	 * @param array<string, mixed> $case The case object
	 * @param array<int, array<string, mixed>> $roles Roles bound to the case
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/role-based-step-routing/spec.md
	 */
	#[Override]
	public function resolve(array $rule, array $case, array $roles): array {
		$target = (string)($rule['roleType'] ?? '');
		if ($target === '') {
			return [];
		}

		return self::byCreation(matches: self::matchesFor(roles: $roles, target: $target));
	}//end resolve()

	/**
	 * The participants holding the target role type, with the moment their role was created.
	 *
	 * @param array<int, array<string, mixed>> $roles  The case's roles.
	 * @param string                           $target The role type.
	 *
	 * @return array<int, array{participant: string, sortKey: string}> The matches.
	 */
	private static function matchesFor(array $roles, string $target): array {
		$matches = [];
		foreach ($roles as $role) {
			$participant = (string)($role['participant'] ?? '');
			if ((string)($role['roleType'] ?? '') !== $target || $participant === '') {
				continue;
			}

			$matches[] = [
				'participant' => $participant,
				'sortKey' => (string)(
					$role['created'] ?? ($role['@self']['created'] ?? '')
				),
			];
		}

		return $matches;
	}//end matchesFor()

	/**
	 * The participants, the earliest-created role first.
	 *
	 * @param array<int, array{participant: string, sortKey: string}> $matches The matches.
	 *
	 * @return array<int, string> The participants.
	 */
	private static function byCreation(array $matches): array {
		usort(
			$matches,
			static function (array $left, array $right): int {
				return strcmp((string)$left['sortKey'], (string)$right['sortKey']);
			},
		);

		// The array_values() that used to wrap this was a no-op: usort() above
		// reindexes `$matches` to a list, and array_map() over a list gives a
		// list back.
		return array_map(
			static fn (array $match): string => (string)$match['participant'],
			$matches,
		);
	}//end byCreation()
}//end class
