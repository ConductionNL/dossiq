<?php

/**
 * Every case type the Voorbeeldzaken set gives a handling team also gets a
 * rights matrix row that lets that team handle its own cases. The case verb
 * `handle` is assignee-only on the case schema and handling teams never carry
 * it, so without the row every dossiq gesture of a ministry employee on a case
 * assigned to a colleague answered 403 (lifecycle, starting documents).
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
 * @spec exclude example-set data integrity; no requirement covers the demo fragment
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The Voorbeeldzaken teams handle the cases of their own team.
 */
class VoorbeeldzakenTeamsHandleTheirCasesTest extends TestCase {

	private const SETS = __DIR__.'/../../../lib/Settings/example-sets/';

	/**
	 * The set and its fragments, decoded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function parts(): array {
		$files = array_merge([self::SETS.'voorbeeldzaken.json'], glob(self::SETS.'voorbeeldzaken.d/*.json'));
		return array_map(static fn (string $file): array => json_decode((string)file_get_contents($file), true), $files);
	}//end parts()

	/**
	 * The organisation role names of the set by the group placeholder they are bound to.
	 *
	 * @return array<string, string>
	 */
	private function roleByGroup(): array {
		$roles = [];
		foreach ($this->parts() as $part) {
			foreach (($part['objects'] ?? []) as $object) {
				if (($object['schema'] ?? '') === 'organisatieRol') {
					$roles[(string)$object['data']['ncGroupId']] = (string)$object['data']['roleName'];
				}
			}
		}

		return $roles;
	}//end roleByGroup()

	/**
	 * Each teamed case type has a handle row for the role bound to its team.
	 *
	 * @return void
	 */
	public function testEveryHandlingTeamMayHandleItsOwnCases(): void {
		$teams = [];
		$handlers = [];
		foreach ($this->parts() as $part) {
			foreach (($part['changes'] ?? []) as $change) {
				if (($change['schema'] ?? '') !== 'caseType') {
					continue;
				}

				$type = (string)$change['where']['identifier'];
				if (isset($change['append']['handling.teams']) === true) {
					$teams[$type] = (string)$change['append']['handling.teams'];
				}

				$row = ($change['append']['rightsMatrix'] ?? null);
				if (is_array($row) === true && in_array('handle', $row['actions'], true) === true && $row['department'] === '$ownTeam') {
					$handlers[$type][] = (string)$row['role'];
				}
			}
		}

		self::assertArrayHasKey('beleidsnota', $teams);
		$roles = $this->roleByGroup();
		foreach ($teams as $type => $group) {
			self::assertArrayHasKey($group, $roles, $type.': its team is no organisation role of the set');
			self::assertContains($roles[$group], ($handlers[$type] ?? []), $type.': its team may not handle its cases');
		}
	}//end testEveryHandlingTeamMayHandleItsOwnCases()

	/**
	 * An appended row is written in the key order the database keeps a JSON object.
	 *
	 * PostgreSQL jsonb and MySQL JSON both keep an object's keys shortest first,
	 * then in byte order. The install reads the object back and looks for the
	 * appended value as written, key order included, so a row in another order
	 * reads as "Written but not kept" and the set as incomplete.
	 *
	 * @return void
	 */
	public function testEveryAppendedRowIsInStoredKeyOrder(): void {
		$checked = 0;
		foreach ($this->parts() as $part) {
			foreach (($part['changes'] ?? []) as $change) {
				foreach (($change['append'] ?? []) as $value) {
					if (is_array($value) === false || array_is_list($value) === true) {
						continue;
					}

					$keys   = array_keys($value);
					$sorted = $keys;
					usort($sorted, static fn (string $a, string $b): int => [strlen($a), $a] <=> [strlen($b), $b]);
					self::assertSame($sorted, $keys, (string)$change['key'].': keys not in stored order');
					$checked++;
				}
			}
		}

		self::assertGreaterThan(0, $checked);
	}//end testEveryAppendedRowIsInStoredKeyOrder()
}//end class
