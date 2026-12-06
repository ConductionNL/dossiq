<?php

/**
 * The groups a team queue holds.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Team
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/team-queue-includes-sub-teams/specs/my-team/spec.md#requirement-a-team-may-include-its-sub-teams-in-its-queue
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Team;

/**
 * Every group the user's team queue holds, read from the teams.
 *
 * @spec openspec/changes/team-queue-includes-sub-teams/specs/my-team/spec.md#requirement-a-team-may-include-its-sub-teams-in-its-queue
 */
class TeamQueueGroupIds {

	/**
	 * Every group the user's team queue holds: each team's `groupIds`, without
	 * repeats. A team entry without `groupIds` counts its own group.
	 *
	 * @param array<int, array<string, mixed>> $teams The teams, as PrimaryTeamService::teams() or teamsOf() answer them.
	 *
	 * @return array<int, string> The group ids, primary team first.
	 *
	 * @spec openspec/changes/team-queue-includes-sub-teams/specs/my-team/spec.md#requirement-a-team-may-include-its-sub-teams-in-its-queue
	 */
	public function groupIdsOf(array $teams): array {
		$groups = [];
		foreach ($teams as $team) {
			$own = (array)($team['groupIds'] ?? [($team['groupId'] ?? '')]);
			foreach ($own as $group) {
				$group = trim((string)$group);
				if ($group !== '' && in_array($group, $groups, true) === false) {
					$groups[] = $group;
				}
			}
		}

		return $groups;
	}//end groupIdsOf()
}//end class
