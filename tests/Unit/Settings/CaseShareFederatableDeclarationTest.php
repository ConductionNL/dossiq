<?php

/**
 * Only the case snapshot schema may cross to another instance: in the merged
 * register `caseFederatedShare` declares `federatable`, and nothing else does.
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
 * @spec openspec/specs/federated-case-collaboration/spec.md#requirement-only-the-case-snapshot-is-federatable-and-a-share-names-its-payload
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `federatable` declarations.
 */
class CaseShareFederatableDeclarationTest extends TestCase {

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
	 * The snapshot is the one federatable schema; the live case is not.
	 *
	 * @return void
	 */
	public function testOnlyTheSnapshotIsFederatable(): void {
		$federatable = [];
		foreach ($this->schemas as $slug => $schema) {
			if ((($schema['configuration'] ?? [])['federatable'] ?? false) === true) {
				$federatable[] = $slug;
			}
		}

		$this->assertSame(expected: ['caseFederatedShare'], actual: $federatable);
	}//end testOnlyTheSnapshotIsFederatable()

	/**
	 * The snapshot's version moved, so an instance re-imports the declaration.
	 *
	 * @return void
	 */
	public function testTheSnapshotVersionMoved(): void {
		$this->assertTrue(version_compare($this->schemas['caseFederatedShare']['version'], '1.1.0', '>='));
	}//end testTheSnapshotVersionMoved()
}//end class
