<?php

/**
 * A case type declares its transition buttons.
 *
 * The caseType schema carries `transitionActions`, a list of status moves the
 * case page offers as header buttons. It is optional, so a case type that
 * declares none keeps today's header.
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
 * @spec openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * The caseType schema declares the transition buttons of its case page.
 */
class CaseTypeTransitionActionsTest extends TestCase {

	/**
	 * The caseType schema as an instance imports it: the base with every fragment.
	 *
	 * @return array<string, mixed> The merged caseType schema.
	 */
	private function caseType(): array {
		$root = dirname(__DIR__, 3);
		$base = json_decode((string)file_get_contents($root . '/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root . '/lib/Settings/register.d');

		return $merged['components']['schemas']['caseType'];
	}//end caseType()

	/**
	 * The transition buttons are an optional list of objects with an id, a label and a move.
	 *
	 * @return void
	 */
	public function testTransitionActionsIsAnOptionalListOfButtons(): void {
		$schema   = $this->caseType();
		$property = ($schema['properties']['transitionActions'] ?? null);

		$this->assertIsArray(actual: $property, message: 'caseType declares transitionActions, or OpenRegister stores it nowhere');
		$this->assertSame(expected: 'array', actual: $property['type']);
		$this->assertSame(expected: 'object', actual: $property['items']['type']);
		$this->assertSame(expected: ['id', 'label'], actual: $property['items']['required']);
		foreach (['id', 'label', 'to', 'transition', 'reason', 'icon', 'successMessage'] as $key) {
			$this->assertArrayHasKey(key: $key, array: $property['items']['properties'], message: 'a button declares '.$key);
		}

		$this->assertSame(expected: [], actual: $property['default']);
		$this->assertNotContains(needle: 'transitionActions', haystack: ($schema['required'] ?? []), message: 'a case type without buttons keeps its header');
	}//end testTransitionActionsIsAnOptionalListOfButtons()

	/**
	 * The merged schema carries a version at least as high as the fragment's, so an instance re-imports it.
	 *
	 * @return void
	 */
	public function testTheSchemaVersionMovesWithTheFragment(): void {
		$this->assertTrue(condition: version_compare(version1: (string)$this->caseType()['version'], version2: '1.55.0', operator: '>='));
	}//end testTheSchemaVersionMovesWithTheFragment()
}//end class
