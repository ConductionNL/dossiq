<?php

/**
 * Every field a shipped relation role writes into its record is a property of that record's schema.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/specs/linked-case-with-a-role/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Tests\Unit\Fixtures\ShippedRegisterSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * OpenRegister stores no key its schema does not declare, so a role whose record
 * field is undeclared loses that field without a word: the objection's
 * `registeredBy` did, until 99-objection-registered-by.json declared it.
 *
 * @spec openspec/specs/linked-case-with-a-role/spec.md
 */
class RoleRecordFieldsDeclaredTest extends TestCase {

	/**
	 * The relation roles the shipped packages declare, keyed by package, case type and role.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function roles(): array {
		$roles = [];
		foreach (glob(__DIR__ . '/../../../lib/Settings/packages/*/case-type.json') as $file) {
			$decoded   = json_decode((string)file_get_contents($file), true);
			$caseTypes = ($decoded['caseType'] ?? []);
			if (isset($caseTypes['title']) === true) {
				$caseTypes = [$caseTypes];
			}

			foreach ($caseTypes as $caseType) {
				foreach (($caseType['relations'] ?? []) as $role) {
					$name         = basename(dirname($file)) . ' ' . ($caseType['title'] ?? '?') . ' ' . $role['role'];
					$roles[$name] = [$role];
				}
			}
		}

		return $roles;
	}//end roles()

	/**
	 * The roles are found, so the check below runs on something.
	 *
	 * @return void
	 */
	public function testTheShippedRolesAreRead(): void {
		self::assertArrayHasKey(key: 'bezwaar-beroep Bezwaar contests', array: self::roles());
	}//end testTheShippedRolesAreRead()

	/**
	 * The case, target and actor fields of the role's record are properties of its schema.
	 *
	 * @param array<string, mixed> $role The role as the package declares it.
	 *
	 * @return void
	 */
	#[DataProvider('roles')]
	public function testTheRecordFieldsAreDeclared(array $role): void {
		$record = ($role['record'] ?? null);
		if (is_array($record) === false) {
			self::assertArrayNotHasKey(key: 'record', array: $role);
			return;
		}

		$slug       = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', substr($record['schema'], 0, -strlen('_schema'))))));
		$schemas    = ShippedRegisterSchema::merged()['components']['schemas'];
		$properties = array_keys(($schemas[$slug]['properties'] ?? []));
		self::assertNotSame(expected: [], actual: $properties, message: "No shipped schema '$slug' for {$record['schema']}.");

		foreach (['caseField', 'targetField', 'actorField'] as $key) {
			if (isset($record[$key]) === false) {
				continue;
			}

			self::assertContains(
				needle: $record[$key],
				haystack: $properties,
				message: "Role {$role['role']} writes {$record[$key]} into $slug, which does not declare it.",
			);
		}
	}//end testTheRecordFieldsAreDeclared()
}//end class
