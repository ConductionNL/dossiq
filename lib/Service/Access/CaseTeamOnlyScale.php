<?php
/**
 * The classification scale that keeps team-only cases to their handling teams.
 *
 * A case type with `handlingTeamOnly` limits reading its cases to its handling
 * teams, administrators included (REQ-SDC-SAFE-01). The team rules
 * ({@see CaseTeamAccessRules}) say who reads which case type, but they are
 * authorization entries, and OpenRegister lets an administrator past those and
 * past every grant. What it does not let an administrator past is a
 * classification scale that declares `administratorClearance: groups`
 * (openregister#11485, #11511): such a scale clears an administrator from the
 * group mappings like anybody else. This class builds that scale; the decision
 * is the coordinator's of 29 Nov 2026 22:42Z, option (a).
 *
 * 🔴 THE LABEL IS THE CASE TYPE. Every case carries `caseType`, so it is the
 * property the scale ranks and no case needs a label written or migrated. The
 * levels are every shared case type, then a boundary, then every team-only
 * case type. A caller no mapping names is cleared to the boundary and reads
 * every shared case type; the handling teams of the team-only case types are
 * cleared to the top. The team rules still narrow a team to its own case
 * types, so the top level opens nothing an authorization rule does not.
 *
 * 🔴 AN UNKNOWN CASE TYPE RANKS ABOVE THE TOP. OpenRegister ranks a label it
 * does not know as most restrictive, so a case of a case type the projection
 * has not seen yet is read by the system only until the next projection, which
 * every case type save and every import runs. That fails closed.
 *
 * 🔴 NO TEAM-ONLY CASE TYPE, NO SCALE. Without one the block is null and the
 * case schema carries no classification, so an instance that uses none reads
 * exactly as before.
 *
 * Known gap: an administrator who is in the handling team of ONE team-only
 * case type is cleared to the top, and an administrator passes the team rules,
 * so they read every team-only case. A linear scale cannot separate two teams;
 * the team rules do that for everybody who is not an administrator.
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
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Access;

/**
 * Builds the case schema's classification block from the case types.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
 */
class CaseTeamOnlyScale {

	/**
	 * OpenRegister's configuration key for a classification scale.
	 */
	public const ANNOTATION = 'x-openregister-classification';

	/**
	 * The case property the scale ranks.
	 */
	public const PROPERTY = 'caseType';

	/**
	 * The level between the shared and the team-only case types; what an unmapped caller is cleared to.
	 */
	public const BOUNDARY = 'shared-case-types';

	/**
	 * The account the background jobs write as, cleared to the top like a handling team.
	 */
	public const BACKGROUND_GROUP = 'dossiq-background-service';

	/**
	 * The block OpenRegister evaluates, or null when no case type is team-only.
	 *
	 * @param array<int, array{id: string, teams: array<int, string>, teamOnly?: bool}> $caseTypes Every case type.
	 *
	 * @return array<string, mixed>|null The block.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-a-case-type-can-require-a-special-category-classification-and-keep-cases-to-its-team-req-sdc-safe-01
	 */
	public function block(array $caseTypes): ?array {
		[$shared, $teamOnly, $teams] = $this->split(caseTypes: $caseTypes);
		if ($teamOnly === []) {
			return null;
		}

		$levels = array_merge($shared, [self::BOUNDARY], $teamOnly);
		$top    = $teamOnly[(count($teamOnly) - 1)];

		$clearances = [];
		foreach (array_merge($teams, [self::BACKGROUND_GROUP]) as $group) {
			$clearances[] = ['group' => $group, 'level' => $top];
		}

		return [
			'property'               => self::PROPERTY,
			'levels'                 => $levels,
			'clearances'             => $clearances,
			'default'                => self::BOUNDARY,
			'administratorClearance' => 'groups',
		];
	}//end block()

	/**
	 * The shared ids, the team-only ids and the teams cleared to the top, each sorted and unique.
	 *
	 * A case type id that is listed both ways (two rows with one id) counts as
	 * team-only: the stricter reading wins.
	 *
	 * @param array<int, array{id: string, teams: array<int, string>, teamOnly?: bool}> $caseTypes Every case type.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>, 2: array<int, string>}
	 */
	private function split(array $caseTypes): array {
		$shared   = [];
		$teamOnly = [];
		$teams    = [];
		foreach ($caseTypes as $caseType) {
			$id = trim($caseType['id']);
			if ($id === '' || $id === self::BOUNDARY) {
				continue;
			}

			if (($caseType['teamOnly'] ?? false) !== true) {
				$shared[$id] = true;
				continue;
			}

			$teamOnly[$id] = true;
			foreach ($caseType['teams'] as $team) {
				$team = trim($team);
				if ($team !== '') {
					$teams[$team] = true;
				}
			}
		}

		$shared = array_diff_key($shared, $teamOnly);

		return [$this->sortedKeys(set: $shared), $this->sortedKeys(set: $teamOnly), $this->sortedKeys(set: $teams)];
	}//end split()

	/**
	 * The keys of a set, as sorted strings.
	 *
	 * @param array<string|int, true> $set The set.
	 *
	 * @return array<int, string>
	 */
	private function sortedKeys(array $set): array {
		$keys = array_map('strval', array_keys($set));
		sort($keys, SORT_STRING);
		return $keys;
	}//end sortedKeys()
}//end class
