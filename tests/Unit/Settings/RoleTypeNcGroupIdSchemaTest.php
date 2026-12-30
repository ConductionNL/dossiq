<?php

/**
 * The roleType schema declares ncGroupId as a nullable string, and the role type
 * detail page lists it in its editable data widget.
 *
 * @spec openspec/specs/role-routing-via-or-rbac/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class RoleTypeNcGroupIdSchemaTest extends TestCase {

	/**
	 * Decode a shipped JSON file.
	 *
	 * @param string $relativePath Path from the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function decode(string $relativePath): array {
		$decoded = json_decode((string)file_get_contents(__DIR__ . '/../../../' . $relativePath), true);
		$this->assertIsArray(actual: $decoded, message: $relativePath . ' is valid JSON');
		return $decoded;
	}//end decode()

	/**
	 * The roleType schema carries ncGroupId as a nullable string.
	 *
	 * @return void
	 */
	public function testRoleTypeDeclaresNcGroupIdAsANullableString(): void {
		$register = $this->decode(relativePath: 'lib/Settings/dossiq_register.json');
		$property = $register['components']['schemas']['roleType']['properties']['ncGroupId'] ?? null;

		$this->assertIsArray(actual: $property, message: 'roleType declares ncGroupId');
		$this->assertSame(expected: 'string', actual: $property['type']);
		$this->assertTrue(condition: $property['nullable']);
	}//end testRoleTypeDeclaresNcGroupIdAsANullableString()

	/**
	 * The role type detail page lists ncGroupId in a data widget.
	 *
	 * @return void
	 */
	public function testTheRoleTypeDetailPageExposesNcGroupId(): void {
		$manifest = $this->decode(relativePath: 'src/manifest.d/68-case-type-parts.json');
		$page = null;
		foreach ($manifest['pages'] as $candidate) {
			if (($candidate['id'] ?? '') === 'RoleTypeDetail') {
				$page = $candidate;
			}
		}

		$this->assertIsArray(actual: $page, message: 'the role type detail page is declared');
		$this->assertSame(expected: 'roleType', actual: $page['config']['schema']);
		$included = [];
		foreach ($page['config']['widgets'] as $widget) {
			if (($widget['type'] ?? '') === 'data') {
				$included = array_merge($included, $widget['content']['include'] ?? []);
			}
		}

		$this->assertContains(needle: 'ncGroupId', haystack: $included);
	}//end testTheRoleTypeDetailPageExposesNcGroupId()
}//end class
