<?php

/**
 * Team registratie handles every open kvk case, the appeals included, and HR-2026-0401 is Sanne's third case by deadline.
 *
 * Reads the shipped kvk set and the case type packages.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/kvk-team-lead-reads-appeals/specs/example-set/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The handling teams and the 0401 deadline of the kvk set.
 */
class KvkTeamLeadReadsAppealsTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/';

	/**
	 * The shipped kvk set.
	 *
	 * @return array<string, mixed>
	 */
	private static function set(): array {
		return json_decode((string)file_get_contents(self::SETTINGS.'example-sets/kvk.json'), true);
	}//end set()

	/**
	 * Every packaged case type by identifier.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function caseTypes(): array {
		$types = [];
		foreach ((array)glob(self::SETTINGS.'packages/*/case-type.json') as $file) {
			$package = json_decode((string)file_get_contents((string)$file), true);
			$rows    = $package['caseType'];
			if (isset($rows['identifier']) === true) {
				$rows = [$rows];
			}

			foreach ($rows as $row) {
				$types[(string)($row['identifier'] ?? '')] = $row;
			}
		}

		return $types;
	}//end caseTypes()

	/**
	 * The case type identifier an object of the set looks up.
	 *
	 * @param array<string, mixed> $row The set object.
	 *
	 * @return string
	 */
	private static function caseTypeOf(array $row): string {
		return (string)($row['lookups']['caseType']['where']['identifier'] ?? '');
	}//end caseTypeOf()

	/**
	 * Every open case's case type has team registratie as a handling team (default group or teams), after the set's changes.
	 *
	 * @return void
	 */
	public function testEveryOpenCaseIsHandledByTeamRegistratie(): void {
		$set   = self::set();
		$types = self::caseTypes();
		foreach ($set['changes'] as $change) {
			$teams = ($change['append']['handling.teams'] ?? null);
			if (($change['schema'] ?? '') === 'caseType' && $teams !== null) {
				$types[$change['where']['identifier']]['handling']['teams'][] = $teams;
			}
		}

		$missing = [];
		foreach ($set['objects'] as $row) {
			if (($row['schema'] ?? '') !== 'case' || isset($row['data']['endDate']) === true) {
				continue;
			}

			$handling = (array)($types[self::caseTypeOf(row: $row)]['handling'] ?? []);
			$teams    = [...(array)($handling['teams'] ?? []), (string)($handling['defaultGroup'] ?? '')];
			if (in_array('kvk-registratie', $teams, true) === false && in_array('{{cast:registratie.gid}}', $teams, true) === false) {
				$missing[] = $row['data']['identifier'];
			}
		}

		$this->assertSame(expected: [], actual: $missing);
	}//end testEveryOpenCaseIsHandledByTeamRegistratie()

	/**
	 * Sanne's open cases by deadline put HR-2026-0401 third, after the week's two and before the waiting HR-2026-0393.
	 *
	 * A deadline is startDate plus the case type's processing period; none of these four declares an anchored term.
	 *
	 * @return void
	 */
	public function testGroenwerkDeregistrationIsSannesThirdCase(): void {
		$types     = self::caseTypes();
		$deadlines = [];
		foreach (self::set()['objects'] as $row) {
			$id = (string)($row['data']['identifier'] ?? '');
			if (in_array($id, ['HR-2026-0380', 'HR-2026-0401', 'HR-2026-0393', 'HR-2026-0396', 'HR-2026-0403'], true) === false) {
				continue;
			}

			$type = $types[self::caseTypeOf(row: $row)];
			$this->assertSame(expected: null, actual: ($type['deadlineRule'] ?? null), message: $id);
			preg_match('/^P(\d+)W$/', (string)$type['processingDeadline'], $weeks);
			preg_match('/^\{\{date:(-?\d+)\}\}$/', (string)$row['data']['startDate'], $start);
			$deadlines[$id] = ((int)$start[1] + 7 * (int)$weeks[1]);
		}

		asort($deadlines);
		$this->assertSame(expected: ['HR-2026-0380', 'HR-2026-0401', 'HR-2026-0393'], actual: array_slice(array_keys($deadlines), 0, 3));
		$this->assertSame(expected: [3, 8, 9], actual: array_slice(array_values($deadlines), 0, 3), message: '0401 stays out of the week (<= today + 7)');
	}//end testGroenwerkDeregistrationIsSannesThirdCase()
}//end class
