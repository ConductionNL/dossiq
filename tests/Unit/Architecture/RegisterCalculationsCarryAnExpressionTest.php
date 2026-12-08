<?php

/**
 * Structural guard: every calculation a register overlay declares computes something.
 *
 * A field the app writes itself (a reference, an outcome) belongs under the
 * schema's `properties`. Declared under `x-openregister-calculations` without an
 * expression, OpenRegister treats it as a derived value with nothing to derive,
 * and the field the app writes is not a stored property of the schema.
 * supplierContract's `decisionRef` and `decisionOutcome` (DOSSIQ-FIXES batch 12,
 * #6041) landed there by a misplaced brace; this test keeps that from coming back.
 *
 * An overlay entry may also patch a calculation the base register already
 * declares (for example `{"fallback": true}` on case.deadline): that entry needs
 * no expression of its own.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Every calculation in the register overlays has an expression or patches a declared one.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md#requirement-req-pdcd-008-a-contract-asks-decidiq-for-its-renewal-or-termination
 */
class RegisterCalculationsCarryAnExpressionTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * Read one register JSON file as an array.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $path): array {
		$decoded = json_decode((string) file_get_contents($path), true);
		$this->assertIsArray($decoded, $path . ' is not valid JSON');
		return $decoded;
	}//end read()

	/**
	 * The calculations of each schema in one register file.
	 *
	 * @param array<string, mixed> $register The decoded register.
	 *
	 * @return array<string, array<string, mixed>> Schema name => calculations.
	 */
	private function calculationsOf(array $register): array {
		$found = [];
		foreach (($register['components']['schemas'] ?? []) as $name => $schema) {
			$calculations = $schema['configuration']['x-openregister-calculations'] ?? [];
			if (is_array($calculations) === true && $calculations !== []) {
				$found[(string) $name] = $calculations;
			}
		}
		return $found;
	}//end calculationsOf()

	/**
	 * Every overlay calculation has an expression, or patches one the base register declares.
	 *
	 * @return void
	 */
	public function testEveryOverlayCalculationComputesSomething(): void {
		$base  = $this->calculationsOf(register: $this->read(path: $this->root() . '/lib/Settings/dossiq_register.json'));
		$files = glob($this->root() . '/lib/Settings/register.d/*.json');
		$this->assertNotEmpty($files);

		$bare = [];
		foreach ($files as $file) {
			foreach ($this->calculationsOf(register: $this->read(path: $file)) as $schema => $calculations) {
				foreach ($calculations as $field => $calculation) {
					if (is_array($calculation) === true && array_key_exists('expression', $calculation) === true) {
						continue;
					}
					if (isset($base[$schema][$field]) === true) {
						continue;
					}
					$bare[] = basename($file) . ': ' . $schema . '.' . $field;
				}
			}
		}

		$this->assertSame([], $bare, 'Calculations without an expression (a field the app writes belongs under properties)');
	}//end testEveryOverlayCalculationComputesSomething()

	/**
	 * A contract stores the decision it asked decidiq for as properties, not calculations.
	 *
	 * @return void
	 */
	public function testContractDecisionFieldsAreProperties(): void {
		$overlay  = $this->read(path: $this->root() . '/lib/Settings/register.d/99-procurement-names-labels-and-search.json');
		$contract = $overlay['components']['schemas']['supplierContract'];

		$this->assertArrayHasKey('decisionRef', $contract['properties']);
		$this->assertArrayHasKey('decisionOutcome', $contract['properties']);
		$this->assertSame(['approved', 'rejected', 'withdrawn'], $contract['properties']['decisionOutcome']['enum']);
		$this->assertSame(['supplierName'], array_keys($contract['configuration']['x-openregister-calculations']));
	}//end testContractDecisionFieldsAreProperties()
}//end class
