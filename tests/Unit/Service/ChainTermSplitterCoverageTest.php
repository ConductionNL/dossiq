<?php

/**
 * A chain where some steps declare a share and some do not.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\ChainTermSplitter;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * REQ-TERM-065: undeclared steps share what the declared ones leave.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\ChainTermSplitter::class)]
class ChainTermSplitterCoverageTest extends TestCase {

	/**
	 * The undeclared steps divide what is left under a hundred equally.
	 *
	 * @return void
	 */
	public function testUndeclaredStepsShareWhatIsLeft(): void {
		self::assertSame(expected: [60, 20, 20], actual: (new ChainTermSplitter())->split(termDays: 100, shares: [60, 0, 0]));
	}//end testUndeclaredStepsShareWhatIsLeft()

	/**
	 * An undeclared step sits where it is declared, between declared ones.
	 *
	 * @return void
	 */
	public function testAnUndeclaredStepKeepsItsPlace(): void {
		self::assertSame(expected: [20, 50, 30], actual: (new ChainTermSplitter())->split(termDays: 100, shares: [20, 0, 30]));
	}//end testAnUndeclaredStepKeepsItsPlace()

	/**
	 * A negative share counts as undeclared.
	 *
	 * @return void
	 */
	public function testANegativeShareIsUndeclared(): void {
		self::assertSame(expected: [40, 60], actual: (new ChainTermSplitter())->split(termDays: 100, shares: [40, -5]));
	}//end testANegativeShareIsUndeclared()

	/**
	 * Declared shares that claim the whole hundred leave the undeclared step a sliver, not nothing.
	 *
	 * @return void
	 */
	public function testAFullyClaimedChainLeavesASliver(): void {
		// Weights 100 and 0.01: the first step gets floor(100/100.01 * 1000) = 999, the last the remaining day.
		self::assertSame(expected: [999, 1], actual: (new ChainTermSplitter())->split(termDays: 1000, shares: [100, 0]));
	}//end testAFullyClaimedChainLeavesASliver()

	/**
	 * Recomputing a mixed chain splits what is left over the steps ahead with the same rule.
	 *
	 * @return void
	 */
	public function testRecomputingAMixedChain(): void {
		self::assertSame(
			expected: ['remainingDays' => 70, 'steps' => [42, 28], 'exhausted' => false],
			actual: (new ChainTermSplitter())->recompute(termDays: 100, shares: [30, 60, 0], consumed: [30])
		);
	}//end testRecomputingAMixedChain()
}//end class
