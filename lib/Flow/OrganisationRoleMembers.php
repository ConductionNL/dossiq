<?php

/**
 * Dossiq OrganisationRoleMembers
 *
 * Who is in an organisation role now: the users of the role's Nextcloud group
 * (`organisatieRol.ncGroupId`). OrganisationRolePrincipalResolver answers
 * OpenRegister's `role` principal type with it, and the flow migration asks it
 * whether a literal name is a role. It implements nothing of OpenRegister, so
 * a class that only needs the lookup still loads while OpenRegister is
 * disabled (occ then lists dossiq's commands instead of failing on a missing
 * interface).
 * The id is the role's object id or its name; a name matches without regard to
 * case, so `Afdelingshoofd` and `afdelingshoofd` are one role, and two roles
 * that share a name answer with the members of both.
 *
 * Nothing is cached: a person who joins or leaves the group is in or out at
 * the next question, which is what the engine asks for (flow-typed-principals
 * D-1). A role bound to `admin` resolves to nobody, as it binds no team either.
 *
 * @category Flow
 * @package  OCA\Dossiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Team\RoleTree;
use OCP\IGroupManager;

/**
 * The user ids in an organisation role's group.
 *
 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
 */
class OrganisationRoleMembers {
	use SearchesObjects;

	/**
	 * The principal type a role is named under in a flow step.
	 */
	public const PRINCIPAL_TYPE = 'role';

	/**
	 * The most roles read; an organisation's role tree is far smaller.
	 */
	private const ROLE_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Reaches the register, the schema and OpenRegister.
	 * @param IGroupManager   $groupManager    The members of a role's group.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The users in the named role's group now.
	 *
	 * The roles are read unscoped: a task is also created from a background
	 * job, which has no user session, and OpenRegister answers an anonymous
	 * scoped read with nothing. Who sits in a role is organisation config, and
	 * only user ids leave this method.
	 *
	 * @param string $id The role's object id or name.
	 *
	 * @return array<int, string> The user ids, sorted, without repeats.
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-a-flow-step-can-name-an-organisation-role
	 */
	public function resolve(string $id): array {
		$name = trim($id);
		if ($name === '') {
			return [];
		}

		$uids = [];
		foreach ($this->groupsOf(roles: $this->matching(name: $name)) as $groupId) {
			$uids += $this->uidsIn(groupId: $groupId);
		}

		$uids = array_map('strval', array_keys($uids));
		sort($uids);

		return $uids;
	}//end resolve()

	/**
	 * The user ids in one group, as keys.
	 *
	 * @param string $groupId The Nextcloud group id.
	 *
	 * @return array<int|string, bool> The user ids as keys; empty when the group is gone.
	 */
	private function uidsIn(string $groupId): array {
		$uids  = [];
		$group = $this->groupManager->get($groupId);
		if ($group === null) {
			return $uids;
		}

		foreach ($group->getUsers() as $user) {
			$uids[$user->getUID()] = true;
		}

		return $uids;
	}//end uidsIn()

	/**
	 * The roles a name or id points at.
	 *
	 * @param string $name The role's object id or name.
	 *
	 * @return array<int, array<string, mixed>> The matching organisatieRol rows.
	 */
	private function matching(string $name): array {
		$tree = new RoleTree();
		$matches = [];
		foreach ($this->roles() as $role) {
			$roleName = trim((string)($role['roleName'] ?? ''));
			if ($tree->roleId(role: $role) === $name || ($roleName !== '' && strcasecmp($roleName, $name) === 0)) {
				$matches[] = $role;
			}
		}

		return $matches;
	}//end matching()

	/**
	 * The Nextcloud groups the roles bind, without `admin` and repeats.
	 *
	 * @param array<int, array<string, mixed>> $roles The organisatieRol rows.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function groupsOf(array $roles): array {
		$groups = [];
		foreach ($roles as $role) {
			$group = trim((string)($role['ncGroupId'] ?? ''));
			if ($group !== '' && $group !== 'admin') {
				$groups[$group] = true;
			}
		}

		return array_map('strval', array_keys($groups));
	}//end groupsOf()

	/**
	 * Every organisation role, or none while the role schema is not configured.
	 *
	 * @return array<int, array<string, mixed>> The organisatieRol rows.
	 */
	private function roles(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('organisatie_rol_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		return $this->searchObjectsAsArraysUnscoped(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['_limit' => self::ROLE_LIMIT],
		);
	}//end roles()
}//end class
