<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Starter;

use OCA\Dossiq\Service\Starter\ShippedAdoptionTarget;
use PHPUnit\Framework\TestCase;

/**
 * The target hands the adopter its row under the keys the adopter reads.
 *
 * @spec openspec/changes/starter-content-and-templates/specs/case-type-seed-data/spec.md
 */
final class ShippedAdoptionTargetTest extends TestCase {
	/**
	 * Every value sits under its own key of the row.
	 *
	 * @return void
	 */
	public function testTheRowCarriesEachValueUnderItsKey(): void {
		$target = new ShippedAdoptionTarget(
			targetSchema: 'caseType',
			objectsKey: 'case_type_schema',
			targetObject: 'ct-1',
			set: 'municipal-roles',
			newShipped: ['title' => 'Bezwaar'],
		);

		$this->assertSame(
			expected: [
				'targetSchema' => 'caseType',
				'objectsKey' => 'case_type_schema',
				'targetObject' => 'ct-1',
				'set' => 'municipal-roles',
				'newShipped' => ['title' => 'Bezwaar'],
			],
			actual: $target->toRow()
		);
	}//end testTheRowCarriesEachValueUnderItsKey()
}//end class
