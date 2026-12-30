<?php

/**
 * The organisation's role tree is read by an instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Team;

use OCA\Dossiq\Service\Team\PrimaryTeamService;
use OCA\Dossiq\Service\Team\RoleTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Team\RoleTree::class)]
final class RoleTreeTest extends TestCase {

	/**
	 * A role's id is its `id`, else its `uuid`, else its `@self.id`, trimmed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testARolesIdIsReadAsOpenRegisterReturnsIt(): void {
		$tree = new RoleTree();

		$this->assertSame(expected: 'r1', actual: $tree->roleId(role: ['id' => ' r1 ', 'uuid' => 'u1']));
		$this->assertSame(expected: 'u1', actual: $tree->roleId(role: ['uuid' => 'u1']));
		$this->assertSame(expected: 's1', actual: $tree->roleId(role: ['@self' => ['id' => 's1']]));
		$this->assertSame(expected: '', actual: $tree->roleId(role: []));
		$this->assertSame(expected: ['r1'], actual: array_keys($tree->rolesById(roles: [['id' => 'r1'], ['roleName' => 'no id']])));
	}//end testARolesIdIsReadAsOpenRegisterReturnsIt()

	/**
	 * Depth and parents stop at a missing parent and at a cycle; the admin group binds no role.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheTreeStopsAtACycleAndAMissingParent(): void {
		$tree  = new RoleTree();
		$roles = [
			['id' => 'a', 'parentRoleId' => 'b', 'ncGroupId' => 'g-a'],
			['id' => 'b', 'parentRoleId' => 'a', 'ncGroupId' => 'admin'],
			['id' => 'c', 'parentRoleId' => 'gone', 'ncGroupId' => 'g-c'],
		];
		$byId = $tree->rolesById(roles: $roles);

		$this->assertSame(expected: ['b', 'a'], actual: $tree->ancestorIds(role: $roles[0], byId: $byId));
		$this->assertSame(expected: 2, actual: $tree->depth(role: $roles[0], byId: $byId));
		$this->assertSame(expected: 0, actual: $tree->depth(role: $roles[2], byId: $byId));
		$this->assertSame(expected: [$roles[0]], actual: $tree->boundRoles(roles: $roles, userGroupIds: ['g-a', 'admin']));
		$this->assertSame(expected: ['b' => true, 'a' => true], actual: $tree->ancestorSet(bound: [$roles[0]], byId: $byId));
	}//end testTheTreeStopsAtACycleAndAMissingParent()

	/**
	 * The tree has no static method, and the service keeps none of the moved readings.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheReadingsLeftTheService(): void {
		foreach ((new ReflectionClass(objectOrClass: RoleTree::class))->getMethods() as $method) {
			$this->assertFalse(condition: $method->isStatic(), message: $method->getName().' is static');
		}

		$service = new ReflectionClass(objectOrClass: PrimaryTeamService::class);
		foreach (['roleId', 'rolesById', 'boundRoles', 'ancestorSet', 'depth', 'ancestorIds'] as $name) {
			$this->assertFalse(condition: $service->hasMethod($name), message: $name.' is still on the service');
		}
	}//end testTheReadingsLeftTheService()
}//end class
