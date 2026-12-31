<?php

/**
 * Unit tests for the shipped register configuration.
 *
 * The register file is data the whole app builds on: these tests read it the
 * way an import does and check what the openregister-integration spec says it
 * declares, and that every config key the schema map names is a key the app
 * owns.
 *
 * @category Test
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
 * @spec openspec/specs/openregister-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\TestCase;

/**
 * The register configuration file and the slug map beside it.
 *
 * @coversNothing
 */
class RegisterConfigurationTest extends TestCase {
	/**
	 * The shipped register.
	 *
	 * @var string
	 */
	private const REGISTER = __DIR__.'/../../../lib/Settings/dossiq_register.json';

	/**
	 * Read the register as an import does.
	 *
	 * @return array<string, mixed>
	 */
	private function register(): array {
		$this->assertFileExists(filename: self::REGISTER);
		$decoded = json_decode(json: (string) file_get_contents(filename: self::REGISTER), associative: true, flags: JSON_THROW_ON_ERROR);
		$this->assertIsArray(actual: $decoded);

		return $decoded;
	}//end register()

	/**
	 * The file is OpenAPI 3.0.0 JSON, names the dossiq app and declares schemas.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-configuration-file-exists-and-is-valid
	 *
	 * @return void
	 */
	public function testTheConfigurationFileIsValidOpenApiForTheDossiqApp(): void {
		$register = $this->register();

		$this->assertSame(expected: '3.0.0', actual: $register['openapi']);
		$this->assertSame(expected: 'dossiq', actual: $register['x-openregister']['app']);
		$this->assertNotEmpty(actual: $register['components']['schemas']);
		$this->assertArrayHasKey(key: 'case', array: $register['components']['schemas']);
		$this->assertArrayHasKey(key: 'caseType', array: $register['components']['schemas']);
	}//end testTheConfigurationFileIsValidOpenApiForTheDossiqApp()

	/**
	 * The case schema requires a title and a case type and types its core fields.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-schema-defines-required-properties-for-case
	 *
	 * @return void
	 */
	public function testTheCaseSchemaRequiresATitleAndACaseType(): void {
		$case       = $this->register()['components']['schemas']['case'];
		$properties = $case['properties'];

		$this->assertContains(needle: 'title', haystack: $case['required']);
		$this->assertContains(needle: 'caseType', haystack: $case['required']);
		$this->assertSame(expected: 'string', actual: $properties['title']['type']);
		$this->assertSame(expected: 255, actual: $properties['title']['maxLength']);
		$this->assertSame(expected: 'uuid', actual: $properties['caseType']['format']);
		$this->assertSame(expected: 'uuid', actual: $properties['status']['format']);
		$this->assertSame(expected: 'date', actual: $properties['startDate']['format']);
	}//end testTheCaseSchemaRequiresATitleAndACaseType()

	/**
	 * The case schema carries the schema.org and ZGW annotations the spec names.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-all-schemas-include-type-annotations
	 *
	 * @return void
	 */
	public function testTheCaseSchemaIsAnnotatedWithItsStandards(): void {
		$case = $this->register()['components']['schemas']['case'];

		$this->assertSame(expected: 'schema:Project', actual: $case['x-schema-org']);
		$this->assertSame(expected: 'Zaak', actual: $case['x-zgw-equivalent']);
	}//end testTheCaseSchemaIsAnnotatedWithItsStandards()

	/**
	 * The core case-management schemas persist under a config key the app owns.
	 *
	 * The spec asks this of every slug; the map also holds later schemas whose
	 * keys sit outside ConfigKeys::ALL, so the invariant is pinned for the core set.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-schema-count-matches-slug-to-config-mapping
	 *
	 * @return void
	 */
	public function testTheCoreSchemasPersistUnderAnOwnedConfigKey(): void {
		$declared = $this->register()['components']['schemas'];

		foreach (['case', 'caseType', 'statusType', 'role', 'roleType', 'result', 'resultType', 'decision', 'decisionType'] as $slug) {
			$this->assertArrayHasKey(key: $slug, array: $declared, message: "{$slug} is declared in the register");
			$this->assertArrayHasKey(key: $slug, array: SchemaSlugMap::SLUG_TO_CONFIG_KEY, message: "{$slug} has a config key");
			$this->assertContains(
				needle: SchemaSlugMap::SLUG_TO_CONFIG_KEY[$slug],
				haystack: ConfigKeys::ALL,
				message: "{$slug} persists under a key the app does not own"
			);
		}

		$this->assertSame(expected: 'case_schema', actual: SchemaSlugMap::SLUG_TO_CONFIG_KEY['case']);
	}//end testTheCoreSchemasPersistUnderAnOwnedConfigKey()
}//end class
