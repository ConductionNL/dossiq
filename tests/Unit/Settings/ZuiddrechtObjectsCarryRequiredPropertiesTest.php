<?php

/**
 * Every dossiq object of the Zuiddrecht set carries what its schema requires.
 *
 * OpenRegister's example-set installer validates each object against its
 * schema and refuses the whole set when one misses a required property. The
 * checklist run in progress shipped without its case, so the set never
 * installed once the duplicate rows ahead of it were gone.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * No dossiq object of the Zuiddrecht set misses a required property.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class ZuiddrechtObjectsCarryRequiredPropertiesTest extends TestCase {

	/**
	 * The settings directory.
	 */
	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * The schemas dossiq ships, from the register and its register.d parts.
	 *
	 * @return array<string, array<string, mixed>> The schemas, by slug.
	 */
	private function schemas(): array {
		$paths = array_merge(
			[self::SETTINGS . '/dossiq_register.json'],
			(array)glob(self::SETTINGS . '/register.d/*.json')
		);
		$schemas = [];
		foreach ($paths as $path) {
			$data = (array)json_decode((string)file_get_contents((string)$path), true);
			foreach ((array)($data['components']['schemas'] ?? []) as $slug => $schema) {
				$schemas[(string)$slug] = (array)$schema;
			}
		}

		return $schemas;
	}//end schemas()

	/**
	 * Every dossiq object names each property its schema requires.
	 *
	 * @return void
	 */
	public function testEveryDossiqObjectCarriesItsRequiredProperties(): void {
		$set = (array)json_decode((string)file_get_contents(self::SETTINGS . '/example-sets/zuiddrecht.json'), true);
		$schemas = $this->schemas();
		$missing = [];
		foreach ((array)($set['objects'] ?? []) as $object) {
			if (($object['register'] ?? '') !== 'dossiq' || isset($schemas[$object['schema'] ?? '']) === false) {
				continue;
			}

			foreach ((array)($schemas[$object['schema']]['required'] ?? []) as $property) {
				if (array_key_exists((string)$property, (array)($object['data'] ?? [])) === false) {
					$missing[] = $object['key'] . ' (' . $object['schema'] . '): ' . $property;
				}
			}
		}

		$this->assertSame(expected: [], actual: $missing);
	}//end testEveryDossiqObjectCarriesItsRequiredProperties()

	/**
	 * Esra's half-answered run is held by her device, so the set seeds no checklist run for the terrace case.
	 *
	 * @return void
	 */
	public function testNoChecklistRunIsSeeded(): void {
		$set = (array)json_decode((string)file_get_contents(self::SETTINGS . '/example-sets/zuiddrecht.json'), true);
		$keys = array_column((array)($set['objects'] ?? []), 'key');

		$this->assertNotContains(needle: 'inspectie-oplevering-esra', haystack: $keys);
		$this->assertNotContains(needle: 'inspectionChecklistRun', haystack: array_column((array)($set['objects'] ?? []), 'schema'));
	}//end testNoChecklistRunIsSeeded()
}//end class
