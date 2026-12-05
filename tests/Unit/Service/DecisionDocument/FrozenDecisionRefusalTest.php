<?php

/**
 * FrozenDecisionRefusal recognises the register's freeze by its structured fields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\FrozenDecisionRefusal;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FrozenDecisionRefusalTest extends TestCase {

	public function testAContentEditInAFrozenStateIsTheFreeze(): void {
		$refusal = new HookStoppedException('signed', ['code' => 'state-field-read-only', 'field' => 'rationale', 'state' => 'signed']);
		$this->assertTrue((new FrozenDecisionRefusal())->isFreeze(refusal: $refusal));
	}//end testAContentEditInAFrozenStateIsTheFreeze()

	public function testAnotherStoppedHookIsNot(): void {
		$refusal = new HookStoppedException('no', ['code' => 'lifecycle-invalid-transition']);
		$this->assertFalse((new FrozenDecisionRefusal())->isFreeze(refusal: $refusal));
	}//end testAnotherStoppedHookIsNot()

	public function testASecondSuccessorPointerIsTheFreeze(): void {
		$refusal = new WriteRuleRefusedException('Cannot change immutable property: supersededBy', [['property' => 'supersededBy', 'rule' => 'immutable', 'message' => 'x']]);
		$this->assertTrue((new FrozenDecisionRefusal())->isFreeze(refusal: $refusal));
	}//end testASecondSuccessorPointerIsTheFreeze()

	public function testAnotherWriteRuleIsNot(): void {
		$readOnly = new WriteRuleRefusedException('m', [['property' => 'supersededBy', 'rule' => 'readOnly', 'message' => 'x']]);
		$otherField = new WriteRuleRefusedException('m', [['property' => 'caseNumber', 'rule' => 'immutable', 'message' => 'x']]);
		$this->assertFalse((new FrozenDecisionRefusal())->isFreeze(refusal: $readOnly));
		$this->assertFalse((new FrozenDecisionRefusal())->isFreeze(refusal: $otherField));
	}//end testAnotherWriteRuleIsNot()

	public function testAnyOtherFailureIsNot(): void {
		$this->assertFalse((new FrozenDecisionRefusal())->isFreeze(refusal: new RuntimeException('state-field-read-only')));
	}//end testAnyOtherFailureIsNot()
}//end class
