<?php

/**
 * The case schema opts into sharing through Nextcloud's own sharing surface, in the
 * shape OpenRegister's PlatformShareGate reads, and no other schema opts in.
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
 * @spec openspec/specs/case-platform-sharing/spec.md#requirement-the-case-schema-opts-into-nextclouds-own-sharing-req-cps-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `platformSharing` declaration.
 */
class CasePlatformSharingDeclarationTest extends TestCase {

	/**
	 * The configuration key OpenRegister reads (PlatformShareGate::CONFIGURATION_KEY).
	 */
	private const KEY = 'platformSharing';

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
		$this->assertTrue(version_compare($this->schemas['case']['version'], '1.80.0', '>='));
	}//end testCaseVersionMovedPastTheLastShippedOne()

	/**
	 * A case is offered for platform sharing with the boolean true the gate compares strictly.
	 *
	 * @return void
	 */
	public function testCaseOptsIn(): void {
		$this->assertTrue($this->schemas['case']['configuration'][self::KEY] ?? null);
	}//end testCaseOptsIn()

	/**
	 * The case keeps the configuration of the other fragments beside the new key.
	 *
	 * @return void
	 */
	public function testCaseKeepsItsTeamResources(): void {
		$this->assertArrayHasKey(key: 'x-openregister-team-resources', array: $this->schemas['case']['configuration']);
	}//end testCaseKeepsItsTeamResources()

	/**
	 * Every other schema keeps the default: out.
	 *
	 * @return void
	 */
	public function testOnlyCasesOptIn(): void {
		$declaring = [];
		foreach ($this->schemas as $slug => $schema) {
			if (array_key_exists(self::KEY, ($schema['configuration'] ?? [])) === true) {
				$declaring[] = $slug;
			}
		}

		$this->assertSame(expected: ['case'], actual: $declaring);
	}//end testOnlyCasesOptIn()
}//end class
