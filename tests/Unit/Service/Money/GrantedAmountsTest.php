<?php

/**
 * Granted amounts: an execution's amount comes from its subsidy decision, or from the only grant there is.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Money;

use OCA\Dossiq\Service\Money\GrantedAmounts;
use PHPUnit\Framework\TestCase;

class GrantedAmountsTest extends TestCase {

	public function testTheAmountOfTheExecutionsDecisionIsUsed(): void {
		$amounts = new GrantedAmounts();

		$this->assertSame(250.0, $amounts->ofExecution(['subsidyDecision' => 'd2'], ['d1' => 100.0, 'd2' => 250.0]));
	}

	public function testASingleGrantAppliesToAnExecutionWithoutAMatchingDecision(): void {
		$amounts = new GrantedAmounts();

		$this->assertSame(100.0, $amounts->ofExecution(['subsidyDecision' => 'other'], ['d1' => 100.0]));
		$this->assertSame(100.0, $amounts->ofExecution([], ['d1' => 100.0]));
	}

	public function testSeveralGrantsWithoutAMatchGiveNoAmount(): void {
		$amounts = new GrantedAmounts();

		$this->assertNull($amounts->ofExecution(['subsidyDecision' => 'other'], ['d1' => 100.0, 'd2' => 250.0]));
		$this->assertNull($amounts->ofExecution([], []));
	}

	public function testAddSumsTheKnownAmountsAndKeepsNullWhenNoneIsKnown(): void {
		$amounts = new GrantedAmounts();
		$granted = ['d1' => 100.0, 'd2' => 250.0];

		$this->assertSame(350.0, $amounts->add(null, [['subsidyDecision' => 'd1'], ['subsidyDecision' => 'd2'], ['subsidyDecision' => 'x']], $granted));
		$this->assertSame(450.0, $amounts->add(200.0, [['subsidyDecision' => 'd2']], $granted));
		$this->assertNull($amounts->add(null, [['subsidyDecision' => 'x']], $granted));
		$this->assertSame(7.0, $amounts->add(7.0, [], $granted));
	}
}
