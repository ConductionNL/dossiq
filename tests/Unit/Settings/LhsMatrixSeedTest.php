<?php

/**
 * LHS matrix seed test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enforcement-lhs/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The shipped national enforcement matrix answers every classification with one intervention.
 */
class LhsMatrixSeedTest extends TestCase {

	/**
	 * The cells of the shipped matrix.
	 *
	 * @return array<int, array<string, string>> The matrix cells.
	 */
	private function cells(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/packages/lhs-matrix/seed/matrix.json';
		$seed = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $seed['rows'][0]['cells'];
	}//end cells()

	/**
	 * Every severity, behaviour and actor type pair has exactly one cell, so a lookup never has two answers.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md
	 */
	public function testEveryClassificationHasExactlyOneIntervention(): void {
		$seen = [];
		foreach ($this->cells() as $cell) {
			$key = $cell['severity'].'|'.$cell['behaviour'].'|'.$cell['actorType'];
			$this->assertArrayNotHasKey(key: $key, array: $seen, message: 'Two cells answer '.$key);
			$this->assertNotSame(expected: '', actual: $cell['intervention']);
			$seen[$key] = $cell['intervention'];
		}

		$this->assertCount(expectedCount: 3 * 4 * 4, haystack: $seen);
	}//end testEveryClassificationHasExactlyOneIntervention()

	/**
	 * An indifferent party with a considerable violation gets a penalty-payment order when it is a company or a government body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md
	 */
	public function testAConsiderableViolationByAnIndifferentCompanyGetsAPenaltyPaymentOrder(): void {
		$answers = [];
		foreach ($this->cells() as $cell) {
			if ($cell['severity'] === 'aanzienlijk' && $cell['behaviour'] === 'onverschillig') {
				$answers[$cell['actorType']] = $cell['intervention'];
			}
		}

		$this->assertSame(
			expected: [
				'burger' => 'herstelactie',
				'bedrijf' => 'last_under_penaltypayment',
				'overheid' => 'last_under_penaltypayment',
				'recidivist' => 'last_plus_pv',
			],
			actual: $answers
		);
	}//end testAConsiderableViolationByAnIndifferentCompanyGetsAPenaltyPaymentOrder()
}//end class
