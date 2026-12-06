<?php

/**
 * The case and case type schemas declare the search result OpenRegister's one search
 * provider draws for them, in the shape OpenRegister's schema save accepts, and both are
 * claimed by dossiq's deep links so the results show under dossiq's own identity.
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
 * @spec openspec/specs/search-result/spec.md#requirement-a-case-and-a-case-type-say-how-they-read-as-a-search-result-req-dsr-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shipped `x-openregister-search-result` declarations.
 */
class SearchResultDeclarationTest extends TestCase {

	/**
	 * The annotation OpenRegister reads (SearchResultDeclaration::ANNOTATION).
	 */
	private const ANNOTATION = 'x-openregister-search-result';

	/**
	 * The schemas that declare a result, with title, subline and ordering date.
	 */
	private const DECLARED = [
		'case'     => ['title', 'identifier', 'startDate'],
		'caseType' => ['title', 'identifier', 'versionDate'],
	];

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
	 * Both versions moved past the last shipped ones, so the configuration re-imports.
	 *
	 * @return void
	 */
	public function testVersionsMovedPastTheLastShippedOnes(): void {
		$this->assertTrue(version_compare($this->schemas['case']['version'], '1.83.0', '>='));
		$this->assertTrue(version_compare($this->schemas['caseType']['version'], '1.69.0', '>='));
	}//end testVersionsMovedPastTheLastShippedOnes()

	/**
	 * Each declaration names its title, subline and ordering date.
	 *
	 * @return void
	 */
	public function testEachSchemaDeclaresItsResult(): void {
		foreach (self::DECLARED as $slug => [$title, $subline, $orderDate]) {
			$block = ($this->schemas[$slug]['configuration'][self::ANNOTATION] ?? null);
			$this->assertSame(
				expected: ['titleProperty' => $title, 'sublineProperty' => $subline, 'orderDateProperty' => $orderDate],
				actual: $block,
				message: $slug
			);
		}
	}//end testEachSchemaDeclaresItsResult()

	/**
	 * Every named property exists on the schema as text (OpenRegister's save check,
	 * SearchResultDeclaration::faults), and the ordering property is a date.
	 *
	 * @return void
	 */
	public function testTheDeclarationNamesReadableProperties(): void {
		foreach (array_keys(self::DECLARED) as $slug) {
			$properties = $this->schemas[$slug]['properties'];
			$block      = $this->schemas[$slug]['configuration'][self::ANNOTATION];
			foreach ($block as $key => $property) {
				$this->assertArrayHasKey(key: $property, array: $properties, message: $slug . '.' . $key);
				$this->assertSame(expected: 'string', actual: $properties[$property]['type'], message: $slug . '.' . $property);
				$this->assertNotSame(expected: 'uuid', actual: ($properties[$property]['format'] ?? null), message: $slug . '.' . $property . ' holds a uuid');
			}

			$this->assertSame(expected: 'date', actual: ($properties[$block['orderDateProperty']]['format'] ?? null), message: $slug);
		}
	}//end testTheDeclarationNamesReadableProperties()

	/**
	 * Both schemas are claimed by dossiq's deep links, which is where OpenRegister reads the
	 * identity the results show under.
	 *
	 * @return void
	 */
	public function testDossiqClaimsBothSchemas(): void {
		$root     = __DIR__ . '/../../..';
		$manifest = json_decode((string)file_get_contents($root . '/src/manifest.json'), true);
		$claimed  = [];
		foreach (($manifest['deepLinks'] ?? []) as $link) {
			if (($link['registerSlug'] ?? null) === 'dossiq') {
				$claimed[] = $link['schemaSlug'];
			}
		}

		foreach (array_keys(self::DECLARED) as $slug) {
			$this->assertContains(needle: $slug, haystack: $claimed);
		}
	}//end testDossiqClaimsBothSchemas()

	/**
	 * Both schemas keep the configuration of the other fragments beside the declaration.
	 *
	 * @return void
	 */
	public function testSchemasKeepTheirOtherConfiguration(): void {
		$this->assertArrayHasKey(key: 'x-openregister-card', array: $this->schemas['case']['configuration']);
		$this->assertArrayHasKey(key: 'x-openregister-lifecycle', array: $this->schemas['case']['configuration']);
		$this->assertArrayHasKey(key: 'x-openregister-shareable', array: $this->schemas['caseType']['configuration']);
	}//end testSchemasKeepTheirOtherConfiguration()
}//end class
