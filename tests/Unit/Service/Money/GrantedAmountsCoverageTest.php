<?php

/**
 * GrantedAmounts coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Money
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
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\GrantedAmounts;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The granted amount of one execution and the running sum over several.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Money\GrantedAmounts::class)]
class GrantedAmountsCoverageTest extends TestCase {

	/**
	 * An execution's own decision names its amount.
	 *
	 * @return void
	 */
	public function testOfExecutionReadsItsOwnDecision(): void {
		$amounts = new GrantedAmounts();

		$this->assertSame(
			expected: 250.0,
			actual: $amounts->ofExecution(execution: ['subsidyDecision' => 'd2'], granted: ['d1' => 100.0, 'd2' => 250.0])
		);
	}//end testOfExecutionReadsItsOwnDecision()

	/**
	 * Without its own decision, the application's only decision counts.
	 *
	 * @return void
	 */
	public function testOfExecutionFallsBackToTheOnlyDecision(): void {
		$amounts = new GrantedAmounts();

		$this->assertSame(expected: 75.5, actual: $amounts->ofExecution(execution: [], granted: ['d1' => 75.5]));
	}//end testOfExecutionFallsBackToTheOnlyDecision()

	/**
	 * With several decisions and none of its own, the amount is unknown.
	 *
	 * @return void
	 */
	public function testOfExecutionIsNullWhenAmbiguous(): void {
		$amounts = new GrantedAmounts();

		$this->assertNull(actual: $amounts->ofExecution(execution: ['subsidyDecision' => 'x'], granted: ['d1' => 1.0, 'd2' => 2.0]));
		$this->assertNull(actual: $amounts->ofExecution(execution: [], granted: []));
	}//end testOfExecutionIsNullWhenAmbiguous()

	/**
	 * The sum adds the granted executions and skips the rest.
	 *
	 * @return void
	 */
	public function testAddSumsOnlyGrantedExecutions(): void {
		$amounts = new GrantedAmounts();
		$granted = ['d1' => 100.0, 'd2' => 50.0];

		$sum = $amounts->add(
			sum: null,
			executions: [['subsidyDecision' => 'd1'], ['subsidyDecision' => 'none'], ['subsidyDecision' => 'd2']],
			granted: $granted
		);

		$this->assertSame(expected: 150.0, actual: $sum);
		$this->assertSame(
			expected: 160.0,
			actual: $amounts->add(sum: 10.0, executions: [['subsidyDecision' => 'd1'], ['subsidyDecision' => 'd2']], granted: $granted)
		);
	}//end testAddSumsOnlyGrantedExecutions()

	/**
	 * The sum stays as it was while nothing is granted.
	 *
	 * @return void
	 */
	public function testAddKeepsTheSumWhenNothingIsGranted(): void {
		$amounts = new GrantedAmounts();

		$this->assertNull(actual: $amounts->add(sum: null, executions: [['subsidyDecision' => 'x']], granted: []));
		$this->assertSame(expected: 5.0, actual: $amounts->add(sum: 5.0, executions: [], granted: ['d1' => 1.0]));
	}//end testAddKeepsTheSumWhenNothingIsGranted()
}//end class
