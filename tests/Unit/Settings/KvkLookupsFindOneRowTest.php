<?php

/**
 * Every lookup of the KvK set finds exactly one shipped row.
 *
 * The KvK set adds cases on the Handelsregister case type packages and ships no
 * procedure of its own, so each case type, status, field, role and result is a
 * lookup. One that matches nothing fails its object on install, one that
 * matches two fails the whole set.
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
 * Each lookup of the KvK set resolves to one row dossiq ships.
 *
 * @spec openspec/changes/package-examples/specs/case-types/spec.md
 */
class KvkLookupsFindOneRowTest extends TestCase {
	use ShippedLookupRows;

	/**
	 * Every lookup of the KvK set matches exactly one shipped row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/package-examples/specs/case-types/spec.md
	 */
	public function testEveryLookupFindsOneRow(): void {
		$set = json_decode((string)file_get_contents(self::SETTINGS . '/example-sets/kvk.json'), true);
		self::assertIsArray(actual: $set, message: 'The KvK set must parse.');

		$counts = $this->counts(rows: $this->shippedRows(), set: $set);
		self::assertGreaterThan(expected: 100, actual: count($counts), message: 'The set looks up too few rows for this to mean anything.');
		foreach ($counts as $count) {
			self::assertSame(
				expected: 1,
				actual: $count['count'],
				message: $count['label'] . ' matches ' . $count['count'] . ' shipped rows; the installer needs exactly one.'
			);
		}
	}//end testEveryLookupFindsOneRow()

	/**
	 * No case of the KvK set writes its deadline: it follows from the start date.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/package-examples/specs/case-types/spec.md
	 */
	public function testNoCaseWritesItsDeadline(): void {
		$set = json_decode((string)file_get_contents(self::SETTINGS . '/example-sets/kvk.json'), true);
		self::assertIsArray(actual: $set, message: 'The KvK set must parse.');

		$cases = array_filter((array)$set['objects'], static fn (array $object): bool => $object['schema'] === 'case');
		self::assertNotSame(expected: [], actual: $cases);
		foreach ($cases as $case) {
			self::assertArrayNotHasKey(key: 'deadline', array: $case['data'], message: $case['key'] . ' writes its deadline.');
		}
	}//end testNoCaseWritesItsDeadline()
}//end class
