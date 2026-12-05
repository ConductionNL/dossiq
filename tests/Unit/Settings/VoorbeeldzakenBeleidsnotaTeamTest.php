<?php

/**
 * The ministry's policy notes are handled by Directie Beleid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.conduction.nl
 *
 * @spec openspec/changes/voorbeeldzaken-beleid-team-handles-beleidsnota/specs/voorbeeldzaken-case-access/spec.md#requirement-the-policy-directorate-handles-the-ministrys-policy-notes
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The voorbeeldzaken set gives the beleidsnota case type Directie Beleid as handling team.
 */
class VoorbeeldzakenBeleidsnotaTeamTest extends TestCase {

	private const SETTINGS = __DIR__.'/../../../lib/Settings/example-sets/';

	/**
	 * Read a set file.
	 *
	 * @param string $path Relative to the example-sets folder.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $path): array {
		$data = json_decode((string)file_get_contents(self::SETTINGS.$path), true);
		$this->assertIsArray(actual: $data, message: "$path must parse");
		return $data;
	}//end read()

	/**
	 * The change appends the Directie Beleid group to the beleidsnota case type's handling teams.
	 *
	 * @return void
	 */
	public function testDirectieBeleidHandlesEveryBeleidsnota(): void {
		$changes = $this->read(path: 'voorbeeldzaken.d/30-beleidsnota-handling-team.json')['changes'];
		$this->assertCount(expectedCount: 1, haystack: $changes);
		$change = $changes[0];
		$this->assertSame(expected: 'caseType', actual: $change['schema']);
		$this->assertSame(expected: ['identifier' => 'beleidsnota'], actual: $change['where']);
		$this->assertSame(expected: ['handling.teams' => '{{cast:beleid.gid}}'], actual: $change['append']);
	}//end testDirectieBeleidHandlesEveryBeleidsnota()

	/**
	 * The Wdto note sits with Directie Beleid, so its writer keeps his rights while the director holds it.
	 *
	 * @return void
	 */
	public function testTheWdtoNoteIsInTheHandlingTeam(): void {
		$objects = array_column($this->read(path: 'voorbeeldzaken.json')['objects'], null, 'key');
		$nota    = $objects['mvz-nota-wdto'];
		$this->assertSame(expected: 'beleidsnota', actual: $nota['lookups']['caseType']['where']['identifier']);
		$this->assertSame(expected: '{{cast:beleid.gid}}', actual: $nota['data']['assignedGroup']);
		$this->assertSame(expected: '{{cast:annemiek.uid}}', actual: $nota['data']['assignee']);
	}//end testTheWdtoNoteIsInTheHandlingTeam()
}//end class
