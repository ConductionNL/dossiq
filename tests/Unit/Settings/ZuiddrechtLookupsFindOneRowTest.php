<?php

/**
 * Every lookup of the Zuiddrecht set describes one shipped row.
 *
 * OpenRegister's example-set installer refuses an object whose lookup matches
 * more than one row, and with it the whole set. A role type found by name
 * alone matched every "Gemachtigde" the packages ship, one per case type, so
 * the set would not install wherever the vth package was. A lookup has to
 * name a business key that only one shipped row holds.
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
 * @spec openspec/changes/package-examples/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * No lookup of the Zuiddrecht set matches two rows dossiq ships.
 *
 * @spec openspec/changes/package-examples/specs/case-types/spec.md
 */
class ZuiddrechtLookupsFindOneRowTest extends TestCase {
	use ShippedLookupRows;

	/**
	 * A lookup that names a business key two shipped rows share is caught.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/package-examples/specs/case-types/spec.md
	 */
	public function testALookupByASharedNameIsCaught(): void {
		$lookup = ['schema' => 'roleType', 'where' => ['name' => 'Gemachtigde']];
		$set = ['objects' => [['key' => 'gemachtigde', 'register' => 'dossiq', 'lookups' => ['roleType' => $lookup]]]];

		$counts = $this->counts(rows: $this->shippedRows(), set: $set);

		self::assertGreaterThan(
			expected: 1,
			actual: $counts[0]['count'],
			message: 'The packages ship more than one "Gemachtigde" role type; this test reads them wrongly if it finds one or none.'
		);
	}//end testALookupByASharedNameIsCaught()

	/**
	 * Each dossiq lookup of the set matches at most one shipped row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/package-examples/specs/case-types/spec.md
	 */
	public function testNoLookupMatchesTwoShippedRows(): void {
		$set = json_decode((string)file_get_contents(self::SETTINGS . '/example-sets/zuiddrecht.json'), true);
		self::assertIsArray(actual: $set, message: 'The Zuiddrecht set must parse.');

		$counts = $this->counts(rows: $this->shippedRows(), set: $set);
		self::assertNotSame(expected: [], actual: $counts, message: 'The set looks up dossiq rows; finding none means this test reads it wrongly.');
		foreach ($counts as $count) {
			self::assertLessThanOrEqual(
				expected: 1,
				actual: $count['count'],
				message: $count['label'] . ' matches ' . $count['count'] . ' shipped rows; the installer needs exactly one. Add a key only one row holds.'
			);
		}
	}//end testNoLookupMatchesTwoShippedRows()
}//end class
