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
 * @spec openspec/specs/example-set/spec.md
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

	/**
	 * The open cases of the set, by object key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function openCases(): array {
		$open = [];
		foreach (self::set()['objects'] as $row) {
			if (($row['schema'] ?? '') === 'case' && isset($row['data']['endDate']) === false) {
				$open[(string)$row['key']] = $row;
			}
		}

		return $open;
	}//end openCases()

	/**
	 * Team registratie's werkvoorraad holds the 42 open cases of the set, the two appeals among them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-set/spec.md#scenario-the-team-lead-counts-the-appeals-in-his-teams-open-cases
	 */
	public function testTheWerkvoorraadHoldsFortyTwoOpenCasesWithBothAppeals(): void {
		$identifiers = array_map(static fn (array $row): string => (string)$row['data']['identifier'], array_values(self::openCases()));

		$this->assertCount(expectedCount: 42, haystack: $identifiers);
		$this->assertContains(needle: 'BR-2026-0031', haystack: $identifiers);
		$this->assertContains(needle: 'BR-2026-0034', haystack: $identifiers);
	}//end testTheWerkvoorraadHoldsFortyTwoOpenCasesWithBothAppeals()

	/**
	 * Five statutory terms stand paused, each on an open case of the set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-set/spec.md#scenario-the-team-lead-counts-the-stopped-clocks
	 */
	public function testTheTeamLeadCountsFiveStoppedClocks(): void {
		$open   = self::openCases();
		$paused = [];
		foreach (self::set()['objects'] as $row) {
			if (($row['schema'] ?? '') === 'deadlineInstance' && ($row['data']['status'] ?? '') === 'paused') {
				preg_match('/^\{\{object:([^.]+)\.id\}\}$/', (string)$row['data']['case'], $key);
				$this->assertArrayHasKey(key: ($key[1] ?? ''), array: $open, message: (string)$row['key'].' must sit on an open case');
				$paused[] = $row['key'];
			}
		}

		$this->assertCount(expectedCount: 5, haystack: $paused);
	}//end testTheTeamLeadCountsFiveStoppedClocks()

	/**
	 * HR-2026-0410 has waited on the entrepreneur for twelve days, and its paused term ended two days ago.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-set/spec.md#scenario-the-paused-ubo-opgave-has-waited-twelve-days
	 */
	public function testThePausedUboOpgaveHasWaitedTwelveDays(): void {
		$term = array_values(
			array_filter(
				self::set()['objects'],
				static fn (array $row): bool => ($row['key'] ?? '') === 'kvk-termijn-hr-2026-0410'
			)
		);

		$this->assertCount(expectedCount: 1, haystack: $term);
		$this->assertSame(expected: 'HR-2026-0410', actual: self::openCases()['kvk-nordlicht-ubo']['data']['identifier']);
		$this->assertSame(expected: '{{object:kvk-nordlicht-ubo.id}}', actual: $term[0]['data']['case']);
		$this->assertSame(expected: 'paused', actual: $term[0]['data']['status']);
		$this->assertSame(expected: 'applicant', actual: $term[0]['data']['pauseWaitingOn']);
		$this->assertSame(expected: '{{date:-12}}', actual: $term[0]['data']['pauzeStartDatum']);
		$this->assertSame(expected: '{{date:-2}}', actual: $term[0]['data']['endDateCurrent']);
	}//end testThePausedUboOpgaveHasWaitedTwelveDays()
}//end class
