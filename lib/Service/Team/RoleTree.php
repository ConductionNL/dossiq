<?php

/**
 * Dossiq RoleTree.
 *
 * Reads an organisation's role tree: a role's id, the roles by id, the roles
 * that bind a user's groups, and a role's parents and depth.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Team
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Team;

/**
 * The organisatieRol rows as a tree. A stateless reader: it reads no store, so
 * callers build it with `new` where they ask.
 *
 * Moved off {@see PrimaryTeamService}, which was over its complexity ceiling
 * (method-decomposition 8pt1); the service keeps the reads and the choice of
 * the user's teams.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-current-users-primary-team-is-read-from-the-organisation-roles
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class RoleTree {
	/**
	 * A role's id, as OpenRegister returns it.
	 *
	 * @param array<string, mixed> $role The role.
	 *
	 * @return string The id, or ''.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function roleId(array $role): string {
		$id = ($role['id'] ?? ($role['uuid'] ?? ''));
		$self = ($role['@self'] ?? null);
		if ($id === '' && is_array($self) === true) {
			$id = ($self['id'] ?? '');
		}

		return trim((string) $id);
	}//end roleId()

	/**
	 * The roles by id; a role without one is left out.
	 *
	 * @param array<int, array<string, mixed>> $roles The organisatieRol rows.
	 *
	 * @return array<string, array<string, mixed>> The roles keyed by id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function rolesById(array $roles): array {
		$byId = [];
		foreach ($roles as $role) {
			$roleId = $this->roleId(role: $role);
			if ($roleId !== '') {
				$byId[$roleId] = $role;
			}
		}

		return $byId;
	}//end rolesById()

	/**
	 * The roles that bind one of the user's groups; the admin group binds none.
	 *
	 * @param array<int, array<string, mixed>> $roles        The organisatieRol rows.
	 * @param array<int, string>               $userGroupIds The user's Nextcloud group ids.
	 *
	 * @return array<int, array<string, mixed>> The bound roles.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function boundRoles(array $roles, array $userGroupIds): array {
		return array_values(
			array_filter(
				$roles,
				static function (array $role) use ($userGroupIds): bool {
					$group = trim((string)($role['ncGroupId'] ?? ''));
					return $group !== '' && $group !== 'admin' && in_array($group, $userGroupIds, true) === true;
				}
			)
		);
	}//end boundRoles()

	/**
	 * The ids of every ancestor of a bound role.
	 *
	 * @param array<int, array<string, mixed>>    $bound The bound roles.
	 * @param array<string, array<string, mixed>> $byId  Every role by id.
	 *
	 * @return array<string, true> The ancestor ids.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function ancestorSet(array $bound, array $byId): array {
		$ancestors = [];
		foreach ($bound as $role) {
			foreach ($this->ancestorIds(role: $role, byId: $byId) as $ancestorId) {
				$ancestors[$ancestorId] = true;
			}
		}

		return $ancestors;
	}//end ancestorSet()

	/**
	 * How many parents a role has, stopping at a cycle or a missing parent.
	 *
	 * @param array<string, mixed>                $role The role.
	 * @param array<string, array<string, mixed>> $byId Every role by id.
	 *
	 * @return int The depth, 0 for a root.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function depth(array $role, array $byId): int {
		$depth = 0;
		$seen = [];
		$parent = trim((string)($role['parentRoleId'] ?? ''));
		while ($parent !== '' && isset($byId[$parent]) === true && isset($seen[$parent]) === false) {
			$seen[$parent] = true;
			$depth++;
			$parent = trim((string)($byId[$parent]['parentRoleId'] ?? ''));
		}

		return $depth;
	}//end depth()

	/**
	 * The ids of a role's parents, nearest first, stopping at a cycle or a missing parent.
	 *
	 * @param array<string, mixed>                $role The role.
	 * @param array<string, array<string, mixed>> $byId Every role by id.
	 *
	 * @return array<int, string> The parent role ids.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function ancestorIds(array $role, array $byId): array {
		$ids = [];
		$parent = trim((string)($role['parentRoleId'] ?? ''));
		while ($parent !== '' && isset($byId[$parent]) === true && in_array($parent, $ids, true) === false) {
			$ids[] = $parent;
			$parent = trim((string)($byId[$parent]['parentRoleId'] ?? ''));
		}

		return $ids;
	}//end ancestorIds()
}//end class
