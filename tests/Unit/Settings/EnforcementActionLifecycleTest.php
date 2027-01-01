<?php

/**
 * Enforcement action lifecycle test
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enforcement-lhs/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The enforcement action schema declares the lifecycle the spec names.
 */
class EnforcementActionLifecycleTest extends TestCase {

	/**
	 * The lifecycle the register declares on the enforcement action schema.
	 *
	 * @return array<string, mixed> The lifecycle declaration.
	 */
	private function lifecycle(): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/dossiq_register.json';
		$register = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $register['components']['schemas']['enforcementAction']['configuration']['x-openregister-lifecycle'];
	}//end lifecycle()

	/**
	 * A new action starts as imposed, moves to forfeited and then to executed, or is withdrawn from either.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md
	 */
	public function testAnActionFollowsTheImposedForfeitedExecutedOrWithdrawnLifecycle(): void {
		$lifecycle = $this->lifecycle();
		$this->assertSame(expected: 'status', actual: $lifecycle['field']);
		$this->assertSame(expected: 'opgelegd', actual: $lifecycle['initial']);
		$this->assertSame(expected: ['geeffectueerd', 'withdrawn'], actual: $lifecycle['final']);

		$edges = [];
		foreach ($lifecycle['transitions'] as $transition) {
			foreach ($transition['from'] as $from) {
				$edges[] = $from.' -> '.$transition['to'];
			}
		}

		sort($edges);
		$this->assertSame(
			expected: ['opgelegd -> verbeurd', 'opgelegd -> withdrawn', 'verbeurd -> geeffectueerd', 'verbeurd -> withdrawn'],
			actual: $edges
		);
	}//end testAnActionFollowsTheImposedForfeitedExecutedOrWithdrawnLifecycle()

	/**
	 * No transition leaves a final status, so an executed or withdrawn action stays as it is.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enforcement-lhs/spec.md
	 */
	public function testNoTransitionLeavesAFinalStatus(): void {
		$lifecycle = $this->lifecycle();
		foreach ($lifecycle['transitions'] as $name => $transition) {
			foreach ($transition['from'] as $from) {
				$this->assertNotContains(needle: $from, haystack: $lifecycle['final'], message: $name.' leaves the final status '.$from);
			}
		}
	}//end testNoTransitionLeavesAFinalStatus()
}//end class
