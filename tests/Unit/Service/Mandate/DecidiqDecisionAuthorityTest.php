<?php

/**
 * Unit tests for DecidiqDecisionAuthority: decidiq authorises, refuses or cannot answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Mandate\DecidiqDecisionAuthority;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Mandate\DecidiqDecisionAuthority::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class DecidiqDecisionAuthorityTest extends TestCase {

	/**
	 * @param array{authorised: bool, allocation: string, reason: string}|null $answer
	 */
	private function authority(?array $answer, ?int $expectedCents = null): DecidiqDecisionAuthority {
		$mandates = $this->createMock(DecidiqMandates::class);
		$mandates->expects($this->once())->method('check')->with('jan', 'vergunning-toekennen', $expectedCents)->willReturn($answer);

		return new DecidiqDecisionAuthority($mandates);
	}//end authority()

	/**
	 * An authorised actor passes, asked with the levy in cents, and the allocation is answered.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testAnAuthorisedActorPassesWithTheLevyInCentsAndNamesTheAllocation(): void {
		$allocation = $this->authority(answer: ['authorised' => true, 'allocation' => 'd-1', 'reason' => ''], expectedCents: 1250)
			->assertMayDecide(caseId: 'case-1', act: 'vergunning-toekennen', actor: 'jan', document: ['feeAmount' => 12.5]);
		$this->assertSame(expected: 'd-1', actual: $allocation);
	}//end testAnAuthorisedActorPassesWithTheLevyInCentsAndNamesTheAllocation()

	public function testARefusedActIsForbidden(): void {
		try {
			$this->authority(['authorised' => false, 'allocation' => '', 'reason' => 'over-ceiling'])
				->assertMayDecide('case-1', 'vergunning-toekennen', 'jan', ['feeAmount' => 'not a number']);
			$this->fail('A refused act passed.');
		} catch (RefusedException $e) {
			$this->assertSame('decision-authority-refused', $e->getRule());
			$this->assertSame(RefusedException::STATUS_FORBIDDEN, $e->getStatus());
			$this->assertSame('You do not hold the mandate for this decision.', $e->getSentence());
		}
	}//end testARefusedActIsForbidden()

	public function testADecidiqThatCannotAnswerIsUndetermined(): void {
		try {
			$this->authority(null)->assertMayDecide('case-1', 'vergunning-toekennen', 'jan', []);
			$this->fail('An unanswered check passed.');
		} catch (RefusedException $e) {
			$this->assertSame('decision-authority-unreadable', $e->getRule());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			$this->assertSame('The mandate register could not be asked, so this decision cannot be checked right now.', $e->getSentence());
		}
	}//end testADecidiqThatCannotAnswerIsUndetermined()
}//end class
