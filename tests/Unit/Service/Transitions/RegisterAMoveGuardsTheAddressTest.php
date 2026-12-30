<?php

/**
 * Registering a move is refused until the new address is complete.
 *
 * The "Verhuizing inschrijven" transition of the shipped `kvk-verhuizing` flow
 * declares one requiredField guard per address part. The test reads the flow
 * as shipped and runs the real guard over each declared field, so a field
 * dropped from the declaration or a guard that stopped refusing both fail it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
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
 * @spec openspec/specs/case-type-packages/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\RequiredFieldGuard;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
class RegisterAMoveGuardsTheAddressTest extends TestCase {
	/**
	 * The shipped flow of the move.
	 *
	 * @var string
	 */
	private const FLOW = __DIR__.'/../../../../lib/Settings/packages/handelsregister-mutaties/flows/kvk-verhuizing.json';

	/**
	 * The guards of the "Verhuizing inschrijven" transition, as shipped.
	 *
	 * @return array<int, array<string, mixed>> The guard declarations.
	 */
	private function registerGuards(): array {
		$flow        = json_decode(json: (string) file_get_contents(filename: self::FLOW), associative: true);
		$transitions = json_decode(json: (string) $flow['transitions'], associative: true);
		foreach ($transitions as $transition) {
			if (($transition['label']['nl'] ?? '') === 'Verhuizing inschrijven') {
				return $transition['guards'];
			}
		}

		self::fail(message: 'the flow has no "Verhuizing inschrijven" transition');
	}//end registerGuards()

	/**
	 * Every part of the address, and the move's date, is a field the transition requires.
	 *
	 * @return void
	 */
	public function testEveryPartOfTheAddressIsRequired(): void {
		$fields = array_column(array: $this->registerGuards(), column_key: 'field');

		self::assertSame(
			expected: ['nieuweStraatnaam', 'nieuwHuisnummer', 'nieuwePostcode', 'nieuwePlaats', 'datumIngang'],
			actual: $fields
		);
	}//end testEveryPartOfTheAddressIsRequired()

	/**
	 * A case without the postcode is refused by the guard on that field, and a complete case passes them all.
	 *
	 * @return void
	 */
	public function testACaseWithoutThePostcodeIsRefusedAndACompleteOneIsNot(): void {
		$answers = [
			'nieuweStraatnaam' => 'Korenmolenstraat',
			'nieuwHuisnummer'  => '8',
			'nieuwePostcode'   => '3812PL',
			'nieuwePlaats'     => 'Amersfoort',
			'datumIngang'      => '2026-12-01',
		];
		$guard   = new RequiredFieldGuard(l10n: new SourceL10n());

		$refused = [];
		$without = $answers;
		unset($without['nieuwePostcode']);
		foreach ($this->registerGuards() as $declared) {
			$result = $guard->evaluate(guardConfig: $declared, case: $without, userId: 'clerk');
			if ($result->passed === false) {
				$refused[] = $declared['field'];
			}
		}

		self::assertSame(expected: ['nieuwePostcode'], actual: $refused);

		foreach ($this->registerGuards() as $declared) {
			self::assertTrue(condition: $guard->evaluate(guardConfig: $declared, case: $answers, userId: 'clerk')->passed);
		}
	}//end testACaseWithoutThePostcodeIsRefusedAndACompleteOneIsNot()
}//end class
