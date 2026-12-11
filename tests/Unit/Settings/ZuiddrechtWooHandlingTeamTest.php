<?php
/**
 * Example data for DqCaseParties: the handling team the Toegang card lists on the Lindelaan Woo case.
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
 * @spec openspec/changes/archive/2026-12-04-case-access-card-lists-team-and-group-grants/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use PHPUnit\Framework\TestCase;

/**
 * The example set gives the woo-verzoek case type the cast group Woo en informatie as a handling team.
 */
class ZuiddrechtWooHandlingTeamTest extends TestCase {

	/**
	 * The example-set folder.
	 */
	private const FOLDER = __DIR__.'/../../../lib/Settings/example-sets';

	/**
	 * The fragment with its parts' lists appended, as the loader reads it.
	 *
	 * @return array<string, mixed> The fragment.
	 */
	private function fragment(): array {
		$fragment = json_decode((string)file_get_contents(self::FOLDER.'/zuiddrecht.json'), true);
		$parts    = glob(self::FOLDER.'/zuiddrecht.d/*.json');
		if ($parts === false) {
			$parts = [];
		}

		sort($parts);
		foreach ($parts as $file) {
			foreach (json_decode((string)file_get_contents($file), true) as $key => $value) {
				if (is_array($value) === true && array_is_list($value) === true) {
					$fragment[$key] = array_merge(($fragment[$key] ?? []), $value);
				}
			}
		}

		return $fragment;

	}//end fragment()

	/**
	 * The change with the given key.
	 *
	 * @param string $key The change key.
	 *
	 * @return array<string, mixed> The change.
	 */
	private function change(string $key): array {
		foreach (($this->fragment()['changes'] ?? []) as $change) {
			if (($change['key'] ?? '') === $key) {
				return $change;
			}
		}

		$this->fail(message: 'No change with key '.$key);

	}//end change()

	/**
	 * The change appends the cast group Woo en informatie to the woo-verzoek case type's handling teams.
	 *
	 * @return void
	 */
	public function testTheWooRequestCaseTypeGetsTheWooTeam(): void {
		$change = $this->change(key: 'woo-verzoek-handling-team');

		$this->assertSame(expected: 'dossiq', actual: $change['register']);
		$this->assertSame(expected: 'caseType', actual: $change['schema']);
		$this->assertSame(expected: ['handling.teams' => '{{cast:woo-en-informatie.gid}}'], actual: $change['append']);
		$this->assertArrayNotHasKey(key: 'set', array: $change, message: 'the shipped default group stays');

	}//end testTheWooRequestCaseTypeGetsTheWooTeam()

	/**
	 * The change finds the same case type the Lindelaan case is created on.
	 *
	 * @return void
	 */
	public function testTheChangedCaseTypeIsTheOneTheLindelaanCaseRunsOn(): void {
		$case = null;
		foreach ($this->fragment()['objects'] as $object) {
			if (($object['key'] ?? '') === 'woo-fietspad-besluitklaar') {
				$case = $object;
			}
		}

		$this->assertNotNull(actual: $case);
		$this->assertSame(
			expected: $case['lookups']['caseType']['where'],
			actual: $this->change(key: 'woo-verzoek-handling-team')['where']
		);

	}//end testTheChangedCaseTypeIsTheOneTheLindelaanCaseRunsOn()

	/**
	 * The shipped woo-verzoek version 2 with the appended team hands its cases to both groups.
	 *
	 * @return void
	 */
	public function testTheChangedCaseTypeNamesBothHandlingGroups(): void {
		$register = json_decode((string)file_get_contents(self::FOLDER.'/../register.d/81-woo-verzoek-version-2.json'), true);
		$shipped  = null;
		foreach ($this->caseTypeRows(node: $register) as $row) {
			if (($row['identifier'] ?? '') === 'woo-verzoek' && (int)($row['version'] ?? 0) === 2) {
				$shipped = $row;
			}
		}

		$this->assertNotNull(actual: $shipped, message: 'register.d ships woo-verzoek version 2');

		$changed = $shipped;
		$changed['handling']['teams'] = array_merge(($shipped['handling']['teams'] ?? []), ['zuiddrecht-woo-en-informatie']);

		$this->assertSame(
			expected: ['behandelaars', 'zuiddrecht-woo-en-informatie'],
			actual: (new CaseTypeHandling())->teams(caseType: $changed)
		);

	}//end testTheChangedCaseTypeNamesBothHandlingGroups()

	/**
	 * Every array in the register fragment that carries an identifier and a handling block.
	 *
	 * @param mixed $node A node of the parsed register fragment.
	 *
	 * @return array<int, array<string, mixed>> The case type rows.
	 */
	private function caseTypeRows(mixed $node): array {
		if (is_array($node) === false) {
			return [];
		}

		$rows = [];
		if (isset($node['identifier'], $node['handling']) === true) {
			$rows[] = $node;
		}

		foreach ($node as $child) {
			$rows = array_merge($rows, $this->caseTypeRows(node: $child));
		}

		return $rows;

	}//end caseTypeRows()
}//end class
