<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The New case form offers only the current version of a case type.
 *
 * The `case.caseType` picker is scoped by `x-relation-filter`. A version that
 * another version superseded keeps `isDraft: false` (its running cases still
 * need it), so the draft clause alone would offer both Evenementenvergunning 1
 * and 2 under the same name; `supersededBy IS NULL` is what leaves one.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md#evenementenvergunning-is-offered-once
 */
class CaseTypePickerOffersCurrentVersionTest extends TestCase {

	/**
	 * Repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The `x-relation-filter` the shipped register gives `case.caseType`.
	 *
	 * @return array<string, mixed> The filter.
	 */
	private function pickerFilter(): array {
		$register = json_decode((string)file_get_contents(self::ROOT . '/lib/Settings/dossiq_register.json'), true);
		$schemas  = (array)(((array)((array)$register)['components'] ?? [])['schemas'] ?? []);
		$this->assertArrayHasKey(key: 'case', array: $schemas, message: 'The case schema is gone, so this test is asserting nothing');

		$caseType = (array)(((array)($schemas['case']['properties'] ?? []))['caseType'] ?? []);
		$this->assertArrayHasKey(key: 'x-relation-filter', array: $caseType, message: 'case.caseType lost its picker filter');

		return (array)$caseType['x-relation-filter'];
	}//end pickerFilter()

	/**
	 * Whether a case type row passes the filter's version clauses, read the way
	 * OpenRegister reads them: a scalar is an equality, "IS NULL" asks for no value.
	 *
	 * @param array<string, mixed> $filter  The picker filter.
	 * @param array<string, mixed> $caseType The case type row.
	 *
	 * @return bool True when the picker would offer it.
	 */
	private function offered(array $filter, array $caseType): bool {
		foreach (['isDraft', 'supersededBy'] as $field) {
			$clause = $filter[$field];
			$value  = $caseType[$field] ?? null;
			if ($clause === 'IS NULL') {
				if ($value !== null && $value !== '') {
					return false;
				}

				continue;
			}

			if ($value !== $clause) {
				return false;
			}
		}

		return true;
	}//end offered()

	/**
	 * The picker leaves out drafts and every superseded version.
	 *
	 * @return void
	 */
	public function testThePickerDeclaresTheCurrentVersionRule(): void {
		$filter = $this->pickerFilter();

		self::assertSame(expected: false, actual: $filter['isDraft'] ?? null, message: 'a draft case type must not be offered');
		self::assertSame(expected: 'IS NULL', actual: $filter['supersededBy'] ?? null, message: 'a superseded version must not be offered');
	}//end testThePickerDeclaresTheCurrentVersionRule()

	/**
	 * Evenementenvergunning 1, superseded by 2, is not offered; 2 is, once.
	 *
	 * @return void
	 */
	public function testEvenementenvergunningIsOfferedOnce(): void {
		$filter   = $this->pickerFilter();
		$versions = [
			['id' => 'ev-1', 'title' => 'Evenementenvergunning', 'version' => 1, 'isDraft' => false, 'supersededBy' => 'ev-2'],
			['id' => 'ev-2', 'title' => 'Evenementenvergunning', 'version' => 2, 'isDraft' => false, 'supersededBy' => null],
			['id' => 'ev-3', 'title' => 'Evenementenvergunning', 'version' => 3, 'isDraft' => true, 'supersededBy' => null],
		];

		$offered = array_values(array_filter($versions, fn (array $row): bool => $this->offered(filter: $filter, caseType: $row)));

		self::assertSame(expected: ['ev-2'], actual: array_column($offered, 'id'));
	}//end testEvenementenvergunningIsOfferedOnce()
}//end class
