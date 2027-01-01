<?php

/**
 * The roleType schema declares ncGroupId and the role editor exposes it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/role-routing-via-or-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * A role type names the Nextcloud group that holds it.
 */
class RoleTypeNcGroupIdDeclarationTest extends TestCase {

	/**
	 * Read a shipped JSON file from the app root.
	 *
	 * @param string $path Path relative to the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function readJson(string $path): array {
		return json_decode(
			json: (string) file_get_contents(filename: __DIR__.'/../../../'.$path),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
	}//end readJson()

	/**
	 * The roleType schema declares ncGroupId as a nullable string.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#scenario-roletype-declares-ncgroupid
	 */
	public function testRoleTypeDeclaresNcGroupIdAsNullableString(): void {
		$register = $this->readJson(path: 'lib/Settings/dossiq_register.json');
		$property = $register['components']['schemas']['roleType']['properties']['ncGroupId'] ?? null;

		$this->assertIsArray(actual: $property);
		$this->assertSame(expected: 'string', actual: $property['type']);
		$this->assertTrue(condition: $property['nullable']);
	}//end testRoleTypeDeclaresNcGroupIdAsNullableString()

	/**
	 * The role editor page lists ncGroupId among the fields it shows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md#scenario-roletype-declares-ncgroupid
	 */
	public function testRoleEditorExposesNcGroupId(): void {
		$fragment = $this->readJson(path: 'src/manifest.d/68-case-type-parts.json');
		$included = [];
		foreach ($fragment['pages'] ?? [] as $page) {
			if (($page['config']['schema'] ?? '') !== 'roleType' || ($page['type'] ?? '') !== 'detail') {
				continue;
			}

			foreach ($page['config']['widgets'] ?? [] as $widget) {
				$included = array_merge($included, $widget['content']['include'] ?? []);
			}
		}

		$this->assertContains(needle: 'ncGroupId', haystack: $included);
	}//end testRoleEditorExposesNcGroupId()
}//end class
