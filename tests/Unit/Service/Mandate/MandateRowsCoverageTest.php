<?php

/**
 * Unit tests for the organisation and day filters over mandate rows.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Mandate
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
 * @spec openspec/specs/case-types/spec.md#requirement-the-overview-reads-decisions-from-the-mandate-register
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Service\Mandate\MandateRows;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers anyActiveFor (with every organisation shape) and validOn.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Mandate\MandateRows::class)]
class MandateRowsCoverageTest extends TestCase {

	/**
	 * An active, in-force row of the organisation counts; the `@self` organisation wins over the field.
	 *
	 * @return void
	 */
	public function testAnActiveRowOfTheOrganisationCounts(): void {
		$rows = new MandateRows();
		$scope = ['organisation' => 'org-1', 'dateStr' => '2026-06-01'];

		self::assertTrue(condition: $rows->anyActiveFor(rows: [['status' => 'active', 'organisation' => 'org-1']], scope: $scope));
		self::assertTrue(condition: $rows->anyActiveFor(rows: [['status' => 'active', '@self' => ['organisation' => 'org-1'], 'organisation' => 'org-2']], scope: $scope));
		self::assertFalse(condition: $rows->anyActiveFor(rows: [['status' => 'active', '@self' => ['organisation' => 'org-2'], 'organisation' => 'org-1']], scope: $scope));
	}//end testAnActiveRowOfTheOrganisationCounts()

	/**
	 * An object-shaped organisation is read by its uuid, else its id.
	 *
	 * @return void
	 */
	public function testAnObjectOrganisationIsReadByUuidThenId(): void {
		$rows = new MandateRows();
		$scope = ['organisation' => 'org-1', 'dateStr' => '2026-06-01'];

		self::assertTrue(condition: $rows->anyActiveFor(rows: [['status' => 'active', 'organisation' => ['uuid' => 'org-1', 'id' => 'x']]], scope: $scope));
		self::assertTrue(condition: $rows->anyActiveFor(rows: [['status' => 'active', 'organisation' => ['id' => 'org-1']]], scope: $scope));
		self::assertTrue(condition: $rows->anyActiveFor(rows: [['status' => 'active', 'organisation' => ['name' => 'org-1']]], scope: ['organisation' => '', 'dateStr' => '2026-06-01']));
	}//end testAnObjectOrganisationIsReadByUuidThenId()

	/**
	 * A non-scalar organisation reads as '' and so matches only an empty organisation.
	 *
	 * @return void
	 */
	public function testANonScalarOrganisationReadsAsEmpty(): void {
		$rows = new MandateRows();
		$row = ['status' => 'active', 'organisation' => ['uuid' => ['nested']]];

		self::assertFalse(condition: $rows->anyActiveFor(rows: [$row], scope: ['organisation' => 'org-1', 'dateStr' => '2026-06-01']));
		self::assertTrue(condition: $rows->anyActiveFor(rows: [$row], scope: ['organisation' => '', 'dateStr' => '2026-06-01']));
	}//end testANonScalarOrganisationReadsAsEmpty()

	/**
	 * An inactive, foreign or lapsed row does not count, nor does no row at all.
	 *
	 * @return void
	 */
	public function testInactiveForeignOrLapsedRowsDoNotCount(): void {
		$rows = new MandateRows();
		$scope = ['organisation' => 'org-1', 'dateStr' => '2026-06-01'];

		self::assertFalse(condition: $rows->anyActiveFor(rows: [], scope: $scope));
		self::assertFalse(condition: $rows->anyActiveFor(rows: [['status' => 'draft', 'organisation' => 'org-1']], scope: $scope));
		self::assertFalse(condition: $rows->anyActiveFor(rows: [['organisation' => 'org-1']], scope: $scope));
		self::assertFalse(condition: $rows->anyActiveFor(rows: [['status' => 'active', 'organisation' => 'org-2']], scope: $scope));
		self::assertFalse(condition: $rows->anyActiveFor(rows: [['status' => 'active', 'organisation' => 'org-1', 'validUntil' => '2026-05-31']], scope: $scope));
		self::assertTrue(
			condition: $rows->anyActiveFor(
				rows: [['status' => 'draft', 'organisation' => 'org-1'], ['status' => 'active', 'organisation' => 'org-1', 'validFrom' => '2026-06-01']],
				scope: $scope
			)
		);
	}//end testInactiveForeignOrLapsedRowsDoNotCount()

	/**
	 * validOn keeps only the rows in force on the day, in their order.
	 *
	 * @return void
	 */
	public function testValidOnKeepsTheRowsInForce(): void {
		$rows = new MandateRows();
		$input = [
			['id' => 'a', 'validFrom' => '2026-01-01'],
			['id' => 'b', 'validFrom' => '2026-07-01'],
			['id' => 'c', 'validUntil' => '2026-05-31'],
			['id' => 'd'],
		];

		self::assertSame(expected: [['id' => 'a', 'validFrom' => '2026-01-01'], ['id' => 'd']], actual: $rows->validOn(rows: $input, dateStr: '2026-06-01'));
		self::assertSame(expected: [], actual: $rows->validOn(rows: [], dateStr: '2026-06-01'));
	}//end testValidOnKeepsTheRowsInForce()
}//end class
