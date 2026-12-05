<?php

/**
 * The voorbeeldzaken set names the teams that handle its cases, so a resident
 * reads the team's public name on MijnOverheid (voorbeeld).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every case team of the set is an organisation role with a public name, before the cases.
 */
class VoorbeeldzakenTeamsTest extends TestCase {

	private const SET = __DIR__.'/../../../lib/Settings/example-sets/voorbeeldzaken.json';

	/**
	 * The set's objects, in file order.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function objects(): array {
		$data = json_decode((string)file_get_contents(self::SET), true);
		$this->assertIsArray(actual: $data, message: 'voorbeeldzaken.json must parse');

		return $data['objects'];
	}//end objects()

	/**
	 * Each group a case is assigned to has a role bound to it with a public name, saved before the first case.
	 *
	 * @return void
	 */
	public function testEveryCaseTeamHasANamedRoleBeforeTheCases(): void {
		$roles     = [];
		$firstCase = null;
		$groups    = [];
		foreach ($this->objects() as $index => $object) {
			if ($object['schema'] === 'organisatieRol') {
				$roles[$object['data']['ncGroupId']] = ['index' => $index, 'publicName' => $object['data']['publicName'] ?? ''];
			}

			if ($object['schema'] === 'case') {
				$firstCase = $firstCase ?? $index;
				if (isset($object['data']['assignedGroup']) === true) {
					$groups[$object['data']['assignedGroup']] = true;
				}
			}
		}

		$this->assertNotNull(actual: $firstCase);
		$this->assertNotEmpty(actual: $groups);
		foreach (array_keys($groups) as $group) {
			$this->assertArrayHasKey(key: $group, array: $roles, message: "$group has no organisation role");
			$this->assertNotSame(expected: '', actual: $roles[$group]['publicName'], message: "$group has no public name");
			$this->assertLessThan(expected: $firstCase, actual: $roles[$group]['index'], message: "$group's role comes after a case");
		}
	}//end testEveryCaseTeamHasANamedRoleBeforeTheCases()

	/**
	 * Esther's Woo request is handled by Team Woo, whose public name the board's 'Wie ziet deze zaak' reads.
	 *
	 * @return void
	 */
	public function testTeamWooReadsAsTheBoardNamesIt(): void {
		foreach ($this->objects() as $object) {
			if ($object['key'] === 'mvz-team-woo') {
				$this->assertSame(expected: '{{cast:woo.gid}}', actual: $object['data']['ncGroupId']);
				$this->assertSame(expected: 'Team Woo, directie Informatie en Parlement', actual: $object['data']['publicName']);

				return;
			}
		}

		$this->fail(message: 'mvz-team-woo is missing');
	}//end testTeamWooReadsAsTheBoardNamesIt()
}//end class
