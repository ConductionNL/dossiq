<?php

/**
 * The KvK example set's open cases per colleague: the team lead's start page
 * (board LpTeamLead) counts these rows.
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
 * @spec openspec/changes/kvk-team-caseload/specs/example-sets/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The team caseload of board LpTeamLead in the kvk fragment.
 */
class KvkTeamCaseloadTest extends TestCase {

	/**
	 * The open cases of the kvk fragment: cases without an end date.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function openCases(): array {
		$set = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'), true);

		return array_values(
			array_filter(
				$set['objects'],
				static fn (array $row): bool => ($row['schema'] ?? '') === 'case' && isset($row['data']['endDate']) === false
			)
		);
	}//end openCases()

	/**
	 * 42 open cases, spread over the colleagues as the board draws them.
	 *
	 * @return void
	 */
	public function testTheOpenCasesAreSpreadAsOnTheBoard(): void {
		$counts = [];
		foreach ($this->openCases() as $row) {
			$who          = ($row['data']['assignee'] ?? '-');
			$counts[$who] = (($counts[$who] ?? 0) + 1);
		}

		arsort($counts);
		$this->assertSame(
			expected: [
				'{{cast:yusuf.uid}}'          => 9,
				'{{cast:sanneverhoeven.uid}}' => 7,
				'{{cast:iris.uid}}'           => 6,
				'{{cast:petra.uid}}'          => 5,
				'-'                           => 4,
				'{{cast:marco.uid}}'          => 4,
				'{{cast:lotte.uid}}'          => 3,
				'{{cast:noor.uid}}'           => 2,
				'{{cast:thomas.uid}}'         => 2,
			],
			actual: $counts
		);
		$this->assertCount(expectedCount: 42, haystack: $this->openCases());
	}//end testTheOpenCasesAreSpreadAsOnTheBoard()

	/**
	 * HR-2026-0380 is Sanne's and started eleven days ago, so its two-week term falls in three days.
	 *
	 * @return void
	 */
	public function testTheChangeOfOfficersIsSannesAndDueThisWeek(): void {
		$case = array_values(array_filter($this->openCases(), static fn (array $row): bool => $row['data']['identifier'] === 'HR-2026-0380'))[0]['data'];

		$this->assertSame(expected: '{{cast:sanneverhoeven.uid}}', actual: $case['assignee']);
		$this->assertSame(expected: '{{date:-11}}', actual: $case['startDate']);
	}//end testTheChangeOfOfficersIsSannesAndDueThisWeek()

	/**
	 * Ruud's agenda holds the five meetings of board LpTeamLead, in order.
	 *
	 * @return void
	 */
	public function testRuudsDayHasTheFiveMeetingsOfTheBoard(): void {
		$set  = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/example-sets/kvk.json'), true);
		$ruud = array_values(array_filter($set['appointments'], static fn (array $row): bool => $row['data']['owner'] === '{{cast:ruud.uid}}'));

		$this->assertSame(
			expected: ['09:30', '10:30', '13:00', '15:30', '16:30'],
			actual: array_map(static fn (array $row): string => substr($row['data']['start'], -7, 5), $ruud)
		);
	}//end testRuudsDayHasTheFiveMeetingsOfTheBoard()
}//end class
