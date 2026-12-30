<?php

/**
 * The case map is the maps leaf's, not a component of Dossiq's.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The `case` schema whitelists the `maps` leaf, and no in-app case map
 * component or Leaflet import is left under `src/`.
 *
 * @spec openspec/specs/case-map-via-maps-leaf/spec.md
 */
final class CaseMapComesFromTheMapsLeafTest extends TestCase {

	/**
	 * The maps leaf is whitelisted on the case schema, so it can place its card on the case.
	 *
	 * @return void
	 */
	public function testTheCaseSchemaWhitelistsTheMapsLeaf(): void {
		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/dossiq_register.json'), true);
		$linked   = $register['components']['schemas']['case']['configuration']['linkedTypes'];

		self::assertContains(needle: 'maps', haystack: $linked);
	}//end testTheCaseSchemaWhitelistsTheMapsLeaf()

	/**
	 * No `CaseMap` component and no Leaflet import is mounted by the app itself.
	 *
	 * @return void
	 */
	public function testNoInAppCaseMapOrLeafletComponentExists(): void {
		$hits  = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if (in_array($file->getExtension(), ['vue', 'js'], true) === false) {
				continue;
			}

			if (str_starts_with($file->getFilename(), 'CaseMap') === true) {
				$hits[] = $file->getFilename();
				continue;
			}

			if (preg_match('/from\s+[\'"]leaflet|require\([\'"]leaflet/', (string)file_get_contents($file->getPathname())) === 1) {
				$hits[] = $file->getFilename() . ' imports leaflet';
			}
		}

		self::assertSame(expected: [], actual: $hits);
	}//end testNoInAppCaseMapOrLeafletComponentExists()
}//end class
