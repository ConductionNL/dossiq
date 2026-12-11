<?php

/**
 * The case schema opts onto Nextcloud team pages with its handling team, in the
 * shape OpenRegister's schema save accepts, and no other schema opts in.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/cases-on-team-pages/spec.md#requirement-the-case-schema-opts-onto-team-pages-with-its-handling-team-req-cotp-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `x-openregister-team-resources` declaration.
 */
class CaseTeamResourcesDeclarationTest extends TestCase {

	/**
	 * The annotation OpenRegister reads (TeamResourceDeclaration::ANNOTATION).
	 */
	private const ANNOTATION = 'x-openregister-team-resources';

	/**
	 * The effective register's schemas (base plus register.d fragments), by slug.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $schemas;

	/**
	 * Read the register as OpenRegister imports it: the base with every fragment merged on top.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$settings = __DIR__ . '/../../../lib/Settings';
		$base     = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		$this->assertIsArray(actual: $base);
		[$merged]      = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
		$this->schemas = $merged['components']['schemas'];
	}//end setUp()

	/**
	 * The merged case version is above every version an instance can hold, so the configuration re-imports.
	 *
	 * @return void
	 */
	public function testCaseVersionMovedPastTheLastShippedOne(): void {
		$this->assertTrue(version_compare($this->schemas['case']['version'], '1.79.0', '>='));
	}//end testCaseVersionMovedPastTheLastShippedOne()

	/**
	 * A case names its handling team as the owning team, and that property exists.
	 *
	 * @return void
	 */
	public function testCaseDeclaresAssignedGroupAsItsTeam(): void {
		$case  = $this->schemas['case'];
		$block = ($case['configuration'][self::ANNOTATION] ?? null);

		$this->assertIsArray(actual: $block);
		$this->assertSame(expected: 'assignedGroup', actual: $block['teamProperty'] ?? null);
		$this->assertArrayHasKey(key: 'assignedGroup', array: $case['properties']);
		$this->assertSame(expected: 'string', actual: $case['properties']['assignedGroup']['type']);
	}//end testCaseDeclaresAssignedGroupAsItsTeam()

	/**
	 * Every other schema keeps the default: off team pages.
	 *
	 * @return void
	 */
	public function testOnlyCasesOptIn(): void {
		$declaring = [];
		foreach ($this->schemas as $slug => $schema) {
			if (array_key_exists(self::ANNOTATION, ($schema['configuration'] ?? [])) === true) {
				$declaring[] = $slug;
			}
		}

		$this->assertSame(expected: ['case'], actual: $declaring);
	}//end testOnlyCasesOptIn()
}//end class
