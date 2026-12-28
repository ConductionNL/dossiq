<?php

/**
 * Unit tests for PaymentFirstRule.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CasePaymentReaderInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeReaderInterface;
use OCA\Dossiq\Service\Money\CasePaymentState;
use OCA\Dossiq\Service\Money\UnpaidCaseGate;
use OCA\Dossiq\Service\Transitions\PaymentFirstRule;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The engine's own transition route refuses a move the payment rule holds.
 *
 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
 */
#[CoversClass(\OCA\Dossiq\Service\Transitions\PaymentFirstRule::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\Money\UnpaidCaseGate::class)]
#[UsesClass(\OCA\Dossiq\Service\Money\CasePaymentState::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\CaseTypeOfCase::class)]
class PaymentFirstRuleTest extends TestCase {
	/**
	 * The rule over a case type that does or does not require payment, and a live state.
	 *
	 * @param bool|null $required The case type's flag; null when the case type cannot be read.
	 * @param array<string, mixed> $state What the live payment read answers.
	 * @param bool $expectRead Whether shillinq must be asked at all.
	 *
	 * @return PaymentFirstRule
	 */
	private function rule(?bool $required, array $state, bool $expectRead=true): PaymentFirstRule {
		$declared = null;
		if ($required !== null) {
			$declared = ['paymentRequiredBeforeHandling' => $required];
		}

		$caseTypes = $this->createMock(originalClassName: CaseTypeReaderInterface::class);
		$caseTypes->method('paymentRule')->with('type-1')->willReturn($declared);

		$reads = $this->never();
		if ($expectRead === true) {
			$reads = $this->atMost(allowedInvocations: 1);
		}

		$payments = $this->createMock(originalClassName: CasePaymentReaderInterface::class);
		$payments->expects($reads)->method('stateOf')->with('case-1')->willReturn($state);

		return new PaymentFirstRule(
			caseTypes: $caseTypes,
			unpaidCases: new UnpaidCaseGate(states: new CasePaymentState()),
			payments: $payments,
		);
	}//end rule()

	/**
	 * An outstanding payment on a case type that requires it first is refused, naming the rule.
	 *
	 * @return void
	 */
	public function testAnOutstandingPaymentIsRefusedNamingTheRule(): void {
		$rule = $this->rule(required: true, state: ['paymentState' => 'outstanding']);

		try {
			$rule->assertSettled(case: ['caseType' => 'type-1'], caseId: 'case-1');
			$this->fail(message: 'an unpaid case moved on');
		} catch (RefusedException $e) {
			$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $e->getStatus());
			$this->assertStringContainsString(needle: 'settled first', haystack: $e->getSentence());
		}
	}//end testAnOutstandingPaymentIsRefusedNamingTheRule()

	/**
	 * A case type named as an extended object is read the same as a uuid.
	 *
	 * @return void
	 */
	public function testAnExtendedCaseTypeIsReadToo(): void {
		$this->expectException(exception: RefusedException::class);

		$this->rule(required: true, state: ['paymentState' => 'outstanding'])
			->assertSettled(case: ['caseType' => ['id' => 'type-1']], caseId: 'case-1');
	}//end testAnExtendedCaseTypeIsReadToo()

	/**
	 * A payment state that could not be read does not open the gate: the move is
	 * refused, and the refusal says the record could not be read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	public function testAnUnreadableStateDoesNotOpenTheGate(): void {
		foreach ([['paymentState' => 'stale'], []] as $state) {
			try {
				$this->rule(required: true, state: $state)->assertSettled(case: ['caseType' => 'type-1'], caseId: 'case-1');
				$this->fail(message: 'a case whose payment could not be read moved on');
			} catch (RefusedException $e) {
				$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $e->getStatus());
				$this->assertStringContainsString(needle: 'payment record could not be read', haystack: $e->getSentence());
			}
		}
	}//end testAnUnreadableStateDoesNotOpenTheGate()

	/**
	 * A paid case proceeds.
	 *
	 * @return void
	 */
	public function testAPaidCaseProceeds(): void {
		$this->rule(required: true, state: ['paymentState' => 'paid'])
			->assertSettled(case: ['caseType' => 'type-1'], caseId: 'case-1');
		$this->addToAssertionCount(count: 1);
	}//end testAPaidCaseProceeds()

	/**
	 * A case type with no payment rule never asks shillinq and proceeds.
	 *
	 * @return void
	 */
	public function testNoRuleAsksNothing(): void {
		$this->rule(required: false, state: [], expectRead: false)
			->assertSettled(case: ['caseType' => 'type-1'], caseId: 'case-1');
		$this->rule(required: null, state: [], expectRead: false)
			->assertSettled(case: ['caseType' => 'type-1'], caseId: 'case-1');
		$this->addToAssertionCount(count: 2);
	}//end testNoRuleAsksNothing()
}//end class
