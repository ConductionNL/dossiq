<?php

/**
 * The handling team rules on the case schema, as arithmetic.
 *
 * The pure half of {@see CaseTeamAccessProjector}. That class reads the case
 * types and writes the live schema; this one turns the shipped case block and
 * a list of case types into the block OpenRegister evaluates.
 *
 * One conditional entry per handling team, for read and for update:
 *
 *     {"group": "vergunningen", "match": {"caseType": {"$in": ["<uuid>", ...]}}}
 *
 * OpenRegister compiles `$in` into the list query and evaluates it on a single
 * object with the same operator, so the list and the get agree by construction.
 * dossiq decides nothing here about a person: it says which case types each
 * group handles, and OpenRegister answers who may read (REQ-ACC-01).
 *
 * 🔴 THE WHOLE BLOCK IS COMPUTED AGAIN, NEVER PATCHED. The result is the shipped
 * block plus the team entries of the case types as they are now. A team taken
 * off a case type therefore loses its rule on the next run, with no ledger to
 * keep in step; a ledger that an import wiped would leave a rule nobody can
 * take off.
 *
 * 🔴 THE ORDER IS FIXED. Groups and case type ids are sorted, so the same case
 * types produce the same block byte for byte, and the projector can tell "no
 * change" from "changed" without writing the schema on every case type save.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Access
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
 * @spec openspec/specs/case-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

/**
 * Builds the case schema's authorization block from the shipped block and the case types.
 *
 * @spec openspec/specs/case-access-control/spec.md
 */
class CaseTeamAccessRules {

	/**
	 * The verbs a handling team holds on the cases of its case type.
	 *
	 * Delete is not one of them: it stays with administrators (Ruben, 2026-10-11).
	 * The file verbs keep what a team could do with a case's files before the
	 * case schema named them (case-type-rights-enforced): read, add and delete,
	 * as reading and updating the case allowed.
	 */
	public const TEAM_ACTIONS = ['read', 'update', 'readFiles', 'addFiles', 'deleteFiles'];

	/**
	 * The case property the rule matches on.
	 */
	public const MATCH_FIELD = 'caseType';

	/**
	 * The case property that is empty while nobody has claimed the case.
	 */
	public const UNCLAIMED_FIELD = 'assignee';

	/**
	 * The verbs a handling team holds on an unclaimed case of a type that switches `teamHandlesUnclaimed` on.
	 *
	 * `handle` is the assignee's (Ruben, 5 Dec 2026, option b); these rules add
	 * the team only while the case has no assignee, so an assigned case stays
	 * its assignee's. `readGrants` lets the team see who else has access to a
	 * case it may act on.
	 */
	public const UNCLAIMED_ACTIONS = ['handle', 'readGrants'];

	/**
	 * The values the unclaimed field holds while nobody has the case: absent or null, and empty.
	 */
	public const UNCLAIMED_VALUES = [null, ''];

	/**
	 * The block OpenRegister should evaluate for the case schema.
	 *
	 * @param array<string, mixed>                                        $shipped   The case block the register JSON declares.
	 * @param array<int, array{id: string, teams: array<int, string>}> $caseTypes Every case type, with its handling teams.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	public function block(array $shipped, array $caseTypes): array {
		$entries = $this->teamEntries(caseTypes: $caseTypes);
		if ($entries === []) {
			return $shipped;
		}

		$block = $shipped;
		foreach (self::TEAM_ACTIONS as $action) {
			$existing = ($block[$action] ?? []);
			if (is_array($existing) === false) {
				$existing = [];
			}

			$block[$action] = array_merge(array_values($existing), $entries);
		}

		return $this->withUnclaimedEntries(block: $block, caseTypes: $caseTypes);
	}//end block()

	/**
	 * The block with the handling teams' rules on unclaimed cases of the types that switch them on.
	 *
	 * @param array<string, mixed>             $block     The block so far.
	 * @param array<int, array<string, mixed>> $caseTypes Every case type, with its handling teams and its `teamHandlesUnclaimed`.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @spec openspec/changes/handling-team-takes-unclaimed-cases/tasks.md
	 */
	private function withUnclaimedEntries(array $block, array $caseTypes): array {
		$optedIn = array_values(array_filter($caseTypes, static fn (array $caseType): bool => (($caseType['teamHandlesUnclaimed'] ?? false) === true)));
		$teamEntries = $this->teamEntries(caseTypes: $optedIn);
		if ($teamEntries === []) {
			return $block;
		}

		$unclaimed = [];
		foreach ($teamEntries as $entry) {
			foreach (self::UNCLAIMED_VALUES as $empty) {
				$unclaimed[] = ['group' => $entry['group'], 'match' => $entry['match'] + [self::UNCLAIMED_FIELD => $empty]];
			}
		}

		foreach (self::UNCLAIMED_ACTIONS as $action) {
			$existing = ($block[$action] ?? []);
			if (is_array($existing) === false) {
				$existing = [];
			}

			$entries = $teamEntries;
			if ($action === 'handle') {
				$entries = $unclaimed;
			}

			$block[$action] = array_merge(array_values($existing), $entries);
		}

		return $block;
	}//end withUnclaimedEntries()

	/**
	 * One conditional entry per handling team, over the case types it handles.
	 *
	 * @param array<int, array{id: string, teams: array<int, string>}> $caseTypes Every case type, with its handling teams.
	 *
	 * @return array<int, array<string, mixed>> The entries, sorted by group.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	public function teamEntries(array $caseTypes): array {
		$byTeam = $this->caseTypesByTeam(caseTypes: $caseTypes);

		ksort($byTeam, SORT_STRING);

		return $this->entriesOf(byTeam: $byTeam);
	}//end teamEntries()

	/**
	 * The case type ids each handling team handles.
	 *
	 * @param array<int, array{id: string, teams: array<int, string>}> $caseTypes Every case type, with its handling teams.
	 *
	 * @return array<string, array<string, true>> Case type ids by team.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function caseTypesByTeam(array $caseTypes): array {
		$byTeam = [];
		foreach ($caseTypes as $caseType) {
			$id = trim($caseType['id']);
			if ($id === '') {
				continue;
			}

			$byTeam = $this->withTeams(byTeam: $byTeam, caseType: ['id' => $id, 'teams' => $caseType['teams']]);
		}

		return $byTeam;
	}//end caseTypesByTeam()

	/**
	 * The teams map with one case type added under each of its non-empty teams.
	 *
	 * @param array<string, array<string, true>> $byTeam Case type ids by team so far.
	 * @param array{id: string, teams: array<int, string>} $caseType The case type id and its handling teams.
	 *
	 * @return array<string, array<string, true>> Case type ids by team.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function withTeams(array $byTeam, array $caseType): array {
		$id = $caseType['id'];
		foreach ($caseType['teams'] as $team) {
			$team = trim($team);
			if ($team === '') {
				continue;
			}

			$byTeam[$team][$id] = true;
		}

		return $byTeam;
	}//end withTeams()

	/**
	 * One conditional entry per team, over its sorted case type ids.
	 *
	 * @param array<string, array<string, true>> $byTeam Case type ids by team.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/case-access-control/spec.md
	 */
	private function entriesOf(array $byTeam): array {
		$entries = [];
		foreach ($byTeam as $team => $ids) {
			$caseTypeIds = array_map('strval', array_keys($ids));
			sort($caseTypeIds, SORT_STRING);
			$entries[] = [
				'group' => (string)$team,
				'match' => [self::MATCH_FIELD => ['$in' => $caseTypeIds]],
			];
		}

		return $entries;
	}//end entriesOf()
}//end class
