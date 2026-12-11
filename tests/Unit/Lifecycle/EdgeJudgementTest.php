<?php

/**
 * Unit tests for EdgeJudgement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Lifecycle\EdgeJudgement;
use OCA\Dossiq\Service\Transitions\GuardFailedException;
use PHPUnit\Framework\TestCase;

/**
 * EdgeJudgement tells a failed guard from a refused rule and throws its own refusal.
 */
class EdgeJudgementTest extends TestCase {

	/**
	 * No refusal: nothing thrown, no failed guard.
	 */
	public function testAllowedJudgementThrowsNothing(): void {
		$judgement = new EdgeJudgement(refusal: null, evaluatedGuards: [['type' => 'checklist', 'passed' => true]]);

		$judgement->assertAllowed();

		$this->assertFalse($judgement->guardsFailed());
	}

	/**
	 * A failed guard is thrown as itself and reads as a guard failure.
	 */
	public function testFailedGuardIsThrownAsItself(): void {
		$refusal = new GuardFailedException(failedGuards: [['type' => 'requiredField', 'passed' => false]]);
		$judgement = new EdgeJudgement(refusal: $refusal);

		$this->assertTrue($judgement->guardsFailed());
		try {
			$judgement->assertAllowed();
			$this->fail('A refused judgement must throw');
		} catch (GuardFailedException $thrown) {
			$this->assertSame($refusal, $thrown);
		}
	}

	/**
	 * A refused rule is not a guard failure.
	 */
	public function testRefusedRuleIsNotAGuardFailure(): void {
		$judgement = new EdgeJudgement(refusal: new RefusedException(rule: 'r', sentence: 's', status: RefusedException::STATUS_REFUSED));

		$this->assertFalse($judgement->guardsFailed());
		$this->expectException(RefusedException::class);
		$judgement->assertAllowed();
	}
}
