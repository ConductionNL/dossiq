<?php

/**
 * A case type picks the tabs of its case page.
 *
 * The caseType schema carries `tabs`, an ordered list of ids of the case
 * page's tabs. It is optional, so a case type that lists none keeps every tab.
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
 * @spec openspec/changes/archive/2026-11-30-case-type-picks-its-tabs/specs/case-page/spec.md#requirement-a-case-type-picks-the-tabs-of-its-cases
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * The caseType schema declares the tabs of its case page.
 */
class CaseTypeTabsTest extends TestCase {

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
	 * The tabs are an optional, ordered list of distinct entries: a tab's id, or { id, label } naming it for this type.
	 *
	 * @return void
	 */
	public function testTabsIsAnOptionalListOfIds(): void {
		$schema   = $this->caseType();
		$property = ($schema['properties']['tabs'] ?? null);

		$this->assertIsArray(actual: $property, message: 'caseType declares tabs, or OpenRegister stores it nowhere');
		$this->assertSame(expected: 'array', actual: $property['type']);
		$this->assertArrayNotHasKey(key: 'type', array: $property['items'], message: 'an entry is an id or { id, label }, so items carry no type');
		$this->assertTrue(condition: $property['uniqueItems']);
		$this->assertSame(expected: [], actual: $property['default']);
		$this->assertNotContains(needle: 'tabs', haystack: ($schema['required'] ?? []), message: 'a case type without tabs keeps every tab');
	}//end testTabsIsAnOptionalListOfIds()

	/**
	 * The merged schema carries a version at least as high as the fragment's, so an instance re-imports it.
	 *
	 * @return void
	 */
	public function testTheSchemaVersionMovesWithTheFragment(): void {
		$this->assertTrue(condition: version_compare(version1: (string)$this->caseType()['version'], version2: '1.66.0', operator: '>='));
	}//end testTheSchemaVersionMovesWithTheFragment()

	/**
	 * A case type stores both shapes of entry, and the subsidie case type names its files and decisions as DqGrant does.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#3-checks
	 */
	public function testAnEntryMayNameItsTab(): void {
		$errors = (new RealSchemaValidator())->errors(
			slug: 'caseType',
			payload: ['tabs' => ['overview', ['id' => 'case-grant-decisions', 'label' => ['nl' => 'Besluiten', 'en' => 'Decisions']]]],
			creating: false
		);
		$this->assertSame(expected: [], actual: $errors);

		$root  = dirname(__DIR__, 3);
		$grant = json_decode((string)file_get_contents($root.'/lib/Settings/packages/subsidie/case-type.json'), true);
		$named = [];
		foreach ($grant['caseType']['tabs'] as $entry) {
			if (is_array($entry) === true) {
				$named[$entry['id']] = $entry['label'];
			}
		}

		$this->assertSame(
			expected: [
				'case-files'           => ['nl' => 'Documenten', 'en' => 'Documents'],
				'case-grant-decisions' => ['nl' => 'Besluiten', 'en' => 'Decisions'],
			],
			actual: $named
		);
	}//end testAnEntryMayNameItsTab()
}//end class
