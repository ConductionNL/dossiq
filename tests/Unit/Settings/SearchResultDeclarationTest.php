<?php

/**
 * dossiq's schemas declare what their record says in the Nextcloud search bar, in the shape
 * OpenRegister's schema save accepts, and a person's citizen service number never reaches a result.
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
 * @spec openspec/specs/search-result-declared/spec.md#requirement-a-dossiq-record-reads-as-itself-in-the-nextcloud-search-bar-req-srd-001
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
	 * The keys the annotation takes (SearchResultDeclaration::KEYS).
	 */
	private const KEYS = ['titleProperty', 'sublineProperty', 'orderDateProperty'];

	/**
	 * What each declaring schema says, and the version that makes an instance re-import it.
	 */
	private const EXPECTED = [
		'brpPerson'  => ['1.9.0', ['titleProperty' => 'displayName']],
		'case'       => ['1.83.0', ['titleProperty' => 'title', 'orderDateProperty' => 'startDate']],
		'caseType'   => ['1.69.0', ['titleProperty' => 'title', 'sublineProperty' => 'identifier', 'orderDateProperty' => 'versionDate']],
		'decision'   => ['1.3.0', ['titleProperty' => 'title', 'orderDateProperty' => 'decisionDate']],
		'kvkCompany' => ['1.9.0', ['titleProperty' => 'tradeName', 'sublineProperty' => 'kvkNumber']],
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
	 * Exactly the five schemas declare a result, each as expected, at or above its re-import version.
	 *
	 * @return void
	 */
	public function testTheDeclaringSchemasAndWhatTheySay(): void {
		$declaring = [];
		foreach ($this->schemas as $slug => $schema) {
			if (array_key_exists(self::ANNOTATION, ($schema['configuration'] ?? [])) === true) {
				$declaring[] = $slug;
			}
		}

		sort($declaring);
		$this->assertSame(expected: array_keys(self::EXPECTED), actual: $declaring);
		foreach (self::EXPECTED as $slug => [$version, $declared]) {
			$this->assertSame(expected: $declared, actual: $this->schemas[$slug]['configuration'][self::ANNOTATION], message: $slug);
			$this->assertTrue(version_compare($this->schemas[$slug]['version'], $version, '>='), $slug . ' version');
		}
	}//end testTheDeclaringSchemasAndWhatTheySay()

	/**
	 * Every named property exists on its schema (what OpenRegister's SearchResultDeclaration::faults
	 * checks on save) as readable text, never a uuid, and the ordering property is a date.
	 *
	 * @return void
	 */
	public function testEveryNamedPropertyIsReadableTextOrADate(): void {
		foreach (array_keys(self::EXPECTED) as $slug) {
			$properties = $this->schemas[$slug]['properties'];
			foreach ($this->schemas[$slug]['configuration'][self::ANNOTATION] as $key => $property) {
				$this->assertContains(needle: $key, haystack: self::KEYS, message: $slug . '.' . $key);
				$this->assertArrayHasKey(key: $property, array: $properties, message: $slug . '.' . $property);
				$this->assertSame(expected: 'string', actual: $properties[$property]['type'], message: $slug . '.' . $property);
				$format = ($properties[$property]['format'] ?? null);
				$this->assertNotSame(expected: 'uuid', actual: $format, message: $slug . '.' . $property . ' holds a uuid');
				if ($key === 'orderDateProperty') {
					$this->assertContains(needle: $format, haystack: ['date', 'date-time'], message: $slug . '.' . $property);
				}
			}
		}
	}//end testEveryNamedPropertyIsReadableTextOrADate()

	/**
	 * A person's result shows no citizen service number: it is neither title nor subline.
	 *
	 * @return void
	 */
	public function testAPersonResultShowsNoCitizenServiceNumber(): void {
		$declared = $this->schemas['brpPerson']['configuration'][self::ANNOTATION];
		$this->assertArrayNotHasKey(key: 'sublineProperty', array: $declared);
		$this->assertNotSame(expected: 'citizenServiceNumber', actual: $declared['titleProperty']);
	}//end testAPersonResultShowsNoCitizenServiceNumber()

	/**
	 * The case keeps its card beside the search declaration: with no declared subline,
	 * OpenRegister writes the card's summary (number, deadline, handler) under the result.
	 *
	 * @return void
	 */
	public function testTheCaseSublineStaysTheCardSummary(): void {
		$configuration = $this->schemas['case']['configuration'];
		$this->assertArrayNotHasKey(key: 'sublineProperty', array: $configuration[self::ANNOTATION]);
		$this->assertSame(expected: ['identifier', 'deadline', 'assignee'], actual: $configuration['x-openregister-card']['summary']);
	}//end testTheCaseSublineStaysTheCardSummary()

	/**
	 * Every schema search names keeps its deep link claim in the manifest, which is what makes
	 * OpenRegister show it under dossiq's own search identity.
	 *
	 * @return void
	 */
	public function testEveryDeclaringSchemaIsClaimedByADeepLink(): void {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$claimed  = [];
		foreach (($manifest['deepLinks'] ?? []) as $link) {
			if (($link['registerSlug'] ?? null) === 'dossiq') {
				$claimed[] = $link['schemaSlug'];
			}
		}

		foreach (array_keys(self::EXPECTED) as $slug) {
			$this->assertContains(needle: $slug, haystack: $claimed, message: $slug . ' has no deep link claim');
		}
	}//end testEveryDeclaringSchemaIsClaimedByADeepLink()
}//end class
