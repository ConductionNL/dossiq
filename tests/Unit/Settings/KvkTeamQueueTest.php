<?php

/**
 * The KvK example set's organisation roles: team registratie's queue holds the
 * work of the six teams below it, so its 42 open cases are one queue (board
 * DqWorkQueue "Team registratie", 42 open zaken).
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/team-queue-includes-sub-teams/specs/my-team/spec.md#requirement-a-team-may-include-its-sub-teams-in-its-queue
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Team\PrimaryTeamService;
use PHPUnit\Framework\TestCase;

/**
 * Team registratie and its sub-teams in the kvk fragment.
 */
class KvkTeamQueueTest extends TestCase {

	/**
	 * The cast's group keys and their Nextcloud group ids (openregister's kvk set, cast.groups).
	 */
	private const CAST_GROUPS = [
		'medewerkers'  => 'kvk-medewerkers',
		'kcc'          => 'kvk-kcc',
		'registratie'  => 'kvk-registratie',
		'ubo'          => 'kvk-ubo-register',
		'kwaliteit'    => 'kvk-kwaliteit',
		'handhaving'   => 'kvk-handhaving',
		'juridisch'    => 'kvk-juridische-zaken',
		'afscherming'  => 'kvk-afscherming',
		'deponeringen' => 'kvk-deponeringen',
	];

	/**
	 * The kvk fragment's objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function objects(): array {
		$set = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'), true);

		return $set['objects'];
	}//end objects()

	/**
	 * The organisatieRol rows as the store answers them: id = the row key, parent references resolved.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function roles(): array {
		$roles = [];
		foreach (self::objects() as $row) {
			if (($row['schema'] ?? '') !== 'organisatieRol') {
				continue;
			}

			$role = ['id' => $row['key'], ...$row['data']];
			if (isset($role['parentRoleId']) === true) {
				$role['parentRoleId'] = preg_replace('/^\{\{object:(.+)\.id\}\}$/', '$1', $role['parentRoleId']);
			}

			$roles[] = $role;
		}

		return $roles;
	}//end roles()

	/**
	 * The open cases' Nextcloud groups.
	 *
	 * @return array<int, string>
	 */
	private static function openCaseGroups(): array {
		$groups = [];
		foreach (self::objects() as $row) {
			if (($row['schema'] ?? '') !== 'case' || isset($row['data']['endDate']) === true) {
				continue;
			}

			$key      = preg_replace('/^\{\{cast:(.+)\.gid\}\}$/', '$1', (string)($row['data']['assignedGroup'] ?? ''));
			$groups[] = (self::CAST_GROUPS[$key] ?? $key);
		}

		return $groups;
	}//end openCaseGroups()

	/**
	 * Sanne (medewerkers, registratie) has team registratie, and its queue holds all 42 open cases.
	 *
	 * @return void
	 */
	public function testTeamRegistratieQueueHoldsAllFortyTwoOpenCases(): void {
		$teams = PrimaryTeamService::teams(
			roles: self::roles(),
			userGroupIds: ['kvk-medewerkers', 'kvk-registratie', 'dossiq-medewerkers']
		);
		$this->assertSame(expected: 'kvk-registratie', actual: $teams[0]['groupId']);
		$this->assertSame(expected: 'Team registratie', actual: $teams[0]['name']);
		$this->assertCount(expectedCount: 1, haystack: $teams);

		$queue = PrimaryTeamService::queueGroupIdsOfTeams(teams: $teams);
		$open  = self::openCaseGroups();
		$this->assertCount(expectedCount: 42, haystack: $open);
		$this->assertSame(
			expected: [],
			actual: array_values(array_diff($open, $queue)),
			message: 'every open case sits in a group of team registratie\'s queue'
		);
	}//end testTeamRegistratieQueueHoldsAllFortyTwoOpenCases()

	/**
	 * Iris (UBO-register) keeps her own team: the sub-team does not reach up.
	 *
	 * @return void
	 */
	public function testASubTeamMemberKeepsTheSubTeam(): void {
		$teams = PrimaryTeamService::teams(roles: self::roles(), userGroupIds: ['kvk-medewerkers', 'kvk-ubo-register']);

		$this->assertSame(expected: [['groupId' => 'kvk-ubo-register', 'name' => 'UBO-register']], actual: $teams);
	}//end testASubTeamMemberKeepsTheSubTeam()

	/**
	 * Every role's group is a cast group of the set.
	 *
	 * @return void
	 */
	public function testEveryRoleBindsACastGroup(): void {
		foreach (self::roles() as $role) {
			$this->assertContains(needle: $role['ncGroupId'], haystack: self::CAST_GROUPS, message: $role['id']);
		}
	}//end testEveryRoleBindsACastGroup()
}//end class
