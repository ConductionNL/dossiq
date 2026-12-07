<?php

/**
 * LensProperties lists exactly the lenses the shipped register declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\Dossiq\Service\Support\LensProperties;
use PHPUnit\Framework\TestCase;

/**
 * The lens map against the shipped register and its fragments.
 */
class LensPropertiesTest extends TestCase {

	/**
	 * The class's map is exactly what the shipped register declares.
	 *
	 * @return void
	 */
	public function testTheMapCoversEveryLensInTheShippedRegister(): void {
		$base = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../../lib/Settings/dossiq_register.json'),
			true
		);
		self::assertIsArray(actual: $base, message: 'The shipped register configuration must parse.');

		[$effective] = (new RegisterFragmentMerger())->merge(
			base: $base,
			fragmentDir: __DIR__ . '/../../../../lib/Settings/register.d'
		);

		$expected = [];
		foreach ((($effective['components'] ?? [])['schemas'] ?? []) as $slug => $schema) {
			$lenses = (($schema['configuration'] ?? [])['x-openregister-lenses'] ?? []);
			if (is_array($lenses) === false || $lenses === []) {
				continue;
			}

			$keys = array_map('strval', array_keys($lenses));
			sort($keys);
			$expected[(string)$slug] = $keys;
		}

		ksort($expected);
		$actual = LensProperties::PROPERTIES;
		ksort($actual);

		self::assertNotSame(expected: [], actual: $expected, message: 'The shipped register must declare a lens, or this sweep is vacuous.');
		self::assertSame(
			expected: $expected,
			actual: $actual,
			message: 'LensProperties::PROPERTIES has drifted from the shipped register. OpenRegister refuses a write '
			. 'that names a lens key, so a read-merge-save must know every lens to leave it out.'
		);
	}//end testTheMapCoversEveryLensInTheShippedRegister()
}//end class
