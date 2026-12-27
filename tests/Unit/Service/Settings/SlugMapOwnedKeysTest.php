<?php

/**
 * Every schema slug maps to a config key the app owns.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/openregister-integration/spec.md#scenario-schema-count-matches-slug-to-config-mapping
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Settings;

use OCA\Dossiq\Service\Settings\ConfigKeys;
use OCA\Dossiq\Service\Settings\SchemaSlugMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The slug map writes only keys the settings allowlist carries.
 */
#[CoversClass(SchemaSlugMap::class)]
#[CoversClass(ConfigKeys::class)]
class SlugMapOwnedKeysTest extends TestCase {

	/**
	 * One case per slug of the map.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function slugs(): array {
		$cases = [];
		foreach (SchemaSlugMap::SLUG_TO_CONFIG_KEY as $slug => $key) {
			$cases[$slug] = [(string) $slug, $key];
		}

		return $cases;
	}//end slugs()

	/**
	 * A slug's key is in ConfigKeys::ALL, so the settings read and write it.
	 *
	 * @param string $slug The schema slug.
	 * @param string $key  The config key it maps to.
	 *
	 * @return void
	 */
	#[DataProvider('slugs')]
	public function testEverySlugMapsToAnOwnedConfigKey(string $slug, string $key): void {
		$this->assertContains(needle: $key, haystack: ConfigKeys::ALL, message: "slug {$slug} maps to {$key}, which ConfigKeys::ALL does not own");
	}//end testEverySlugMapsToAnOwnedConfigKey()

	/**
	 * The case schema requires title and caseType only, and the register has no task schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#scenario-schema-defines-required-properties-for-case
	 */
	public function testCaseSchemaRequiresTitleAndCaseTypeAndNoTaskSchemaExists(): void {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/dossiq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$schemas  = $register['components']['schemas'];

		$this->assertSame(expected: ['title', 'caseType'], actual: $schemas['case']['required']);
		$this->assertArrayNotHasKey(key: 'task', array: $schemas);
	}//end testCaseSchemaRequiresTitleAndCaseTypeAndNoTaskSchemaExists()
}//end class
