<?php

/**
 * PrimaryTeamService: a user's team is the deepest organisation role that binds one of their groups.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Team
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/my-team/spec.md#requirement-the-current-users-primary-team-is-read-from-the-organisation-roles
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Team;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Team\PrimaryTeamService;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The Zuiddrecht tree: the municipality, a domain under it, a team under that.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Team\PrimaryTeamService::class)]
#[UsesClass(\OCA\Dossiq\Service\Team\RoleTree::class)]
#[UsesClass(\OCA\Dossiq\Service\Team\TeamQueueGroupIds::class)]
class PrimaryTeamServiceTest extends TestCase {

	/**
	 * The organisation roles.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function roles(): array {
		return [
			['id' => 'gemeente', 'roleName' => 'Gemeente Zuiddrecht', 'ncGroupId' => 'zuiddrecht-medewerkers'],
			['id' => 'bedrijfsvoering', 'roleName' => 'Bedrijfsvoering', 'ncGroupId' => 'zuiddrecht-bedrijfsvoering', 'parentRoleId' => 'gemeente'],
			['id' => 'woo', 'roleName' => 'Informatie en Woo', 'ncGroupId' => 'zuiddrecht-woo-en-informatie', 'parentRoleId' => 'bedrijfsvoering'],
			['id' => 'fysiek', 'roleName' => 'Fysiek domein', 'ncGroupId' => 'zuiddrecht-fysiek-domein', 'parentRoleId' => 'gemeente'],
			['id' => 'vergunningen', 'roleName' => 'Vergunningen', 'ncGroupId' => 'zuiddrecht-vergunningen', 'parentRoleId' => 'fysiek'],
			['id' => 'unbound', 'roleName' => 'Unbound', 'parentRoleId' => 'gemeente'],
		];
	}//end roles()

	/**
	 * The team is the deepest bound role, not the municipality above it.
	 *
	 * @return void
	 */
	public function testTheTeamIsTheDeepestRoleThatBindsAGroupOfTheUser(): void {
		$team = PrimaryTeamService::primaryTeam(
			roles: self::roles(),
			userGroupIds: ['zuiddrecht-medewerkers', 'zuiddrecht-woo-en-informatie', 'admin'],
		);

		$this->assertSame(expected: ['groupId' => 'zuiddrecht-woo-en-informatie', 'name' => 'Informatie en Woo'], actual: $team);
	}//end testTheTeamIsTheDeepestRoleThatBindsAGroupOfTheUser()

	/**
	 * Two equally deep teams: the first by role name, the same every time.
	 *
	 * @return void
	 */
	public function testTwoEquallyDeepTeamsAreOrderedByName(): void {
		$groups = ['zuiddrecht-vergunningen', 'zuiddrecht-woo-en-informatie'];

		$inOrder = PrimaryTeamService::primaryTeam(roles: self::roles(), userGroupIds: $groups);
		$this->assertSame(expected: 'zuiddrecht-woo-en-informatie', actual: $inOrder['groupId']);
		$reversed = PrimaryTeamService::primaryTeam(roles: array_reverse(self::roles()), userGroupIds: array_reverse($groups));
		$this->assertSame(expected: 'zuiddrecht-woo-en-informatie', actual: $reversed['groupId']);
	}//end testTwoEquallyDeepTeamsAreOrderedByName()

	/**
	 * A user whose groups no role binds has no team, whatever groups they are in.
	 *
	 * @return void
	 */
	public function testAUserInNoBoundGroupHasNoTeam(): void {
		$this->assertNull(actual: PrimaryTeamService::primaryTeam(roles: self::roles(), userGroupIds: ['admin', 'Unbound']));
		$this->assertNull(actual: PrimaryTeamService::primaryTeam(roles: [], userGroupIds: ['zuiddrecht-medewerkers']));
	}//end testAUserInNoBoundGroupHasNoTeam()

	/**
	 * A parent cycle does not loop.
	 *
	 * @return void
	 */
	public function testAParentCycleEnds(): void {
		$roles = [
			['id' => 'a', 'roleName' => 'A', 'ncGroupId' => 'ga', 'parentRoleId' => 'b'],
			['id' => 'b', 'roleName' => 'B', 'ncGroupId' => 'gb', 'parentRoleId' => 'a'],
		];

		$this->assertNotNull(actual: PrimaryTeamService::primaryTeam(roles: $roles, userGroupIds: ['ga']));
	}//end testAParentCycleEnds()

	/**
	 * A user in no group is not looked up at all.
	 *
	 * @return void
	 */
	public function testAUserInNoGroupHasNoTeamWithoutAReadOfTheRoles(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->expects($this->never())->method('getObjectService');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);

		$service = new PrimaryTeamService(settingsService: $settings, groupManager: $groups, logger: new NullLogger());

		$this->assertNull(actual: $service->teamOf(user: $this->createMock(originalClassName: IUser::class)));
	}//end testAUserInNoGroupHasNoTeamWithoutAReadOfTheRoles()
	/**
	 * A user in two teams belongs to both; the municipality above them and the
	 * admin group are no team; the primary team comes first.
	 *
	 * @return void
	 */
	public function testTheTeamsAreEveryBoundLeafRoleOfTheUserPrimaryFirst(): void {
		$teams = PrimaryTeamService::teams(
			roles: self::roles(),
			userGroupIds: ['admin', 'zuiddrecht-medewerkers', 'zuiddrecht-woo-en-informatie', 'zuiddrecht-vergunningen']
		);

		$this->assertSame(
			expected: [
				['groupId' => 'zuiddrecht-woo-en-informatie', 'name' => 'Informatie en Woo'],
				['groupId' => 'zuiddrecht-vergunningen', 'name' => 'Vergunningen'],
			],
			actual: $teams
		);
		$this->assertSame(
			expected: $teams[0],
			actual: PrimaryTeamService::primaryTeam(roles: self::roles(), userGroupIds: ['zuiddrecht-medewerkers', 'zuiddrecht-woo-en-informatie', 'zuiddrecht-vergunningen'])
		);
	}//end testTheTeamsAreEveryBoundLeafRoleOfTheUserPrimaryFirst()

	/**
	 * A user only in the municipality's group has that one role as team; the
	 * admin group alone is none.
	 *
	 * @return void
	 */
	public function testAnAncestorIsATeamOnlyWithoutADeeperOne(): void {
		$this->assertSame(
			expected: [['groupId' => 'zuiddrecht-medewerkers', 'name' => 'Gemeente Zuiddrecht']],
			actual: PrimaryTeamService::teams(roles: self::roles(), userGroupIds: ['zuiddrecht-medewerkers'])
		);
		$roles = [...self::roles(), ['id' => 'beheer', 'roleName' => 'Beheer', 'ncGroupId' => 'admin']];
		$this->assertSame(expected: [], actual: PrimaryTeamService::teams(roles: $roles, userGroupIds: ['admin']));
	}//end testAnAncestorIsATeamOnlyWithoutADeeperOne()

	/**
	 * A team whose role sets queueIncludesSubTeams holds the groups of every
	 * role below it (any depth) in `groupIds`, its own first; a member of a
	 * sub-team keeps the sub-team alone; without the flag nothing changes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-a-team-may-include-its-sub-teams-in-its-queue
	 */
	public function testATeamMayIncludeItsSubTeamsInItsQueue(): void {
		$roles = [
			['id' => 'reg', 'roleName' => 'Team registratie', 'ncGroupId' => 'g-reg', 'queueIncludesSubTeams' => true],
			['id' => 'ubo', 'roleName' => 'UBO-register', 'ncGroupId' => 'g-ubo', 'parentRoleId' => 'reg'],
			['id' => 'dep', 'roleName' => 'Deponeringen', 'ncGroupId' => 'g-dep', 'parentRoleId' => 'reg'],
			['id' => 'sub', 'roleName' => 'Jaarrekeningen', 'ncGroupId' => 'g-sub', 'parentRoleId' => 'dep'],
			['id' => 'blank', 'roleName' => 'Unbound', 'parentRoleId' => 'reg'],
			['id' => 'kcc', 'roleName' => 'Klantcontactcentrum', 'ncGroupId' => 'g-kcc'],
		];

		$teams = PrimaryTeamService::teams(roles: $roles, userGroupIds: ['g-reg', 'g-kcc']);
		$this->assertSame(
			expected: [
				['groupId' => 'g-kcc', 'name' => 'Klantcontactcentrum'],
				['groupId' => 'g-reg', 'name' => 'Team registratie', 'groupIds' => ['g-reg', 'g-ubo', 'g-dep', 'g-sub']],
			],
			actual: $teams
		);
		$this->assertSame(
			expected: ['g-kcc', 'g-reg', 'g-ubo', 'g-dep', 'g-sub'],
			actual: PrimaryTeamService::queueGroupIdsOfTeams(teams: $teams)
		);

		$this->assertSame(
			expected: [['groupId' => 'g-ubo', 'name' => 'UBO-register']],
			actual: PrimaryTeamService::teams(roles: $roles, userGroupIds: ['g-ubo'])
		);

		$roles[0]['queueIncludesSubTeams'] = false;
		$this->assertSame(
			expected: [['groupId' => 'g-reg', 'name' => 'Team registratie']],
			actual: PrimaryTeamService::teams(roles: $roles, userGroupIds: ['g-reg'])
		);
		$this->assertSame(
			expected: ['g-reg'],
			actual: PrimaryTeamService::queueGroupIdsOfTeams(teams: PrimaryTeamService::teams(roles: $roles, userGroupIds: ['g-reg']))
		);
	}//end testATeamMayIncludeItsSubTeamsInItsQueue()

	/**
	 * A flagged team role without an id has no sub-teams to name, so its queue holds its own group alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/my-team/spec.md#requirement-a-team-may-include-its-sub-teams-in-its-queue
	 */
	public function testAFlaggedTeamWithoutAnIdHoldsItsOwnGroupAlone(): void {
		$roles = [
			['roleName' => 'Team zonder id', 'ncGroupId' => 'g-noid', 'queueIncludesSubTeams' => true],
			['id' => 'child', 'roleName' => 'Onderteam', 'ncGroupId' => 'g-child', 'parentRoleId' => ''],
		];

		$this->assertSame(
			expected: [['groupId' => 'g-noid', 'name' => 'Team zonder id']],
			actual: PrimaryTeamService::teams(roles: $roles, userGroupIds: ['g-noid'])
		);
	}//end testAFlaggedTeamWithoutAnIdHoldsItsOwnGroupAlone()

	/**
	 * Two teams of the same name at the same depth tie: both are teams, in the order the roles are listed.
	 *
	 * @return void
	 */
	public function testTwoTeamsThatTieKeepTheirListedOrder(): void {
		$roles = [
			['id' => 'gemeente', 'roleName' => 'Gemeente Zuiddrecht', 'ncGroupId' => 'zuiddrecht-medewerkers'],
			['id' => 'loket-noord', 'roleName' => 'Loket', 'ncGroupId' => 'loket-noord', 'parentRoleId' => 'gemeente'],
			['id' => 'loket-zuid', 'roleName' => 'Loket', 'ncGroupId' => 'loket-zuid', 'parentRoleId' => 'gemeente'],
		];

		$this->assertSame(
			expected: ['loket-noord', 'loket-zuid'],
			actual: array_column(PrimaryTeamService::teams(roles: $roles, userGroupIds: ['loket-noord', 'loket-zuid']), 'groupId')
		);
		$this->assertSame(
			expected: ['loket-zuid', 'loket-noord'],
			actual: array_column(PrimaryTeamService::teams(roles: array_reverse($roles), userGroupIds: ['loket-noord', 'loket-zuid']), 'groupId')
		);
	}//end testTwoTeamsThatTieKeepTheirListedOrder()
}//end class
