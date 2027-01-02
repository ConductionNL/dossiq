<?php

/**
 * Unit tests for CaseMandates::escalate(): a refused act opens one OpenRegister
 * user task on the case whose candidates are decidiq's holders of the act.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Mandate;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\EngineTaskGatewayInterface;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\Mandate\CaseMandates;
use OCA\Dossiq\Service\Mandate\DecidiqMandates;
use OCA\Dossiq\Service\Mandate\MandateEscalation;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Mandate\CaseMandates
 *
 * @uses \OCA\Dossiq\Exception\RefusedException
 */
class CaseMandatesTest extends TestCase {

	private DecidiqMandates&MockObject $decidiq;

	private MandaatVerifier&MockObject $acts;

	private EngineTaskGatewayInterface&MockObject $tasks;

	protected function setUp(): void {
		parent::setUp();
		$this->decidiq = $this->createMock(DecidiqMandates::class);
		$this->acts    = $this->createMock(MandaatVerifier::class);
		$this->acts->method('actFor')->with(['caseId' => 'case-1', 'decisionType' => 'toekenning'])->willReturn('wmo-toekennen');
		$this->tasks   = $this->createMock(EngineTaskGatewayInterface::class);
	}//end setUp()

	private function mandates(bool $withEngine = true): CaseMandates {
		return new CaseMandates($this->decidiq, $this->acts, $withEngine === true ? $this->tasks : null);
	}//end mandates()

	/**
	 * @param \Closure(): void $call
	 */
	private function assertRefuses(string $rule, int $status, \Closure $call): void {
		try {
			$call();
			$this->fail('Escalated where it should refuse with ' . $rule);
		} catch (RefusedException $e) {
			$this->assertSame($rule, $e->getRule());
			$this->assertSame($status, $e->getStatus());
		}
	}//end assertRefuses()

	public function testTheHoldersBecomeTheTasksCandidates(): void {
		$this->decidiq->expects($this->once())->method('holdersOf')->with('wmo-toekennen', 250000)
			->willReturn(['users' => ['bob'], 'groups' => ['wmo-managers']]);
		$this->tasks->expects($this->once())->method('mirrorImport')
			->with(
				$this->callback(
					static fn (array $task): bool => $task['candidateUsers'] === ['bob']
						&& $task['candidateGroups'] === ['wmo-managers']
						&& $task['status'] === 'available'
						&& $task['requester'] === 'alice'
						&& $task['description'] === 'ceiling_exceeded'
						&& $task['metadata']['dossiq']['mandate']['act'] === 'wmo-toekennen'
						&& ($task['assignee'] ?? null) === null
				),
				'case-1',
				'alice'
			)
			->willReturn('task-9');

		$this->assertSame(
			['taskId' => 'task-9', 'act' => 'wmo-toekennen', 'candidateUsers' => ['bob'], 'candidateGroups' => ['wmo-managers']],
			$this->mandates()->escalate(
				escalation: new MandateEscalation(caseId: 'case-1', decisionType: 'toekenning', reason: 'ceiling_exceeded', amountCents: 250000),
				initiatorId: 'alice'
			)
		);
	}//end testTheHoldersBecomeTheTasksCandidates()

	public function testNobodyHoldingTheActRefusesWithoutATask(): void {
		$this->decidiq->method('holdersOf')->willReturn(['users' => [], 'groups' => []]);
		$this->tasks->expects($this->never())->method('mirrorImport');

		$this->assertRefuses(
			'mandate-no-holder',
			RefusedException::STATUS_REFUSED,
			fn () => $this->mandates()->escalate(escalation: $this->escalation(), initiatorId: 'alice')
		);
	}//end testNobodyHoldingTheActRefusesWithoutATask()

	public function testAnUnreachableDecidiqOrEngineRefusesAsUndetermined(): void {
		$this->decidiq->method('holdersOf')->willReturnOnConsecutiveCalls(null, ['users' => ['bob'], 'groups' => []], ['users' => ['bob'], 'groups' => []]);
		$this->tasks->method('mirrorImport')->willReturn('');

		$this->assertRefuses(
			'mandate-register-unreadable',
			RefusedException::STATUS_INDETERMINATE,
			fn () => $this->mandates()->escalate(escalation: $this->escalation(), initiatorId: 'alice')
		);
		$this->assertRefuses(
			'task-engine-unavailable',
			RefusedException::STATUS_INDETERMINATE,
			fn () => $this->mandates()->escalate(escalation: $this->escalation(), initiatorId: 'alice')
		);
		$this->assertRefuses(
			'task-engine-unavailable',
			RefusedException::STATUS_INDETERMINATE,
			fn () => $this->mandates(false)->escalate(escalation: $this->escalation(), initiatorId: 'alice')
		);
	}//end testAnUnreachableDecidiqOrEngineRefusesAsUndetermined()

	public function testHeldForWithoutADecisionTypeListsEveryAuthorityAsUnilateral(): void {
		$this->decidiq->expects($this->once())->method('heldBy')->with('alice')
			->willReturn([['allocation' => 'a-1', 'acts' => ['wmo-toekennen']], ['allocation' => 'a-2', 'unilateral' => false]]);
		$this->acts->expects($this->never())->method('actFor');

		$this->assertSame(
			[['allocation' => 'a-1', 'acts' => ['wmo-toekennen'], 'unilateral' => true], ['allocation' => 'a-2', 'unilateral' => false]],
			$this->mandates()->heldFor('alice', 'case-1')
		);
	}//end testHeldForWithoutADecisionTypeListsEveryAuthorityAsUnilateral()

	public function testHeldForADecisionTypeKeepsOnlyTheAuthoritiesHoldingItsAct(): void {
		$this->decidiq->method('heldBy')->willReturn(
			[
				['allocation' => 'a-1', 'acts' => ['wmo-toekennen', 'wmo-weigeren']],
				['allocation' => 'a-2', 'acts' => ['wmo-weigeren']],
				['allocation' => 'a-3'],
				['allocation' => 'a-4', 'acts' => 'wmo-toekennen'],
			]
		);

		$this->assertSame(
			['a-1', 'a-4'],
			array_column($this->mandates()->heldFor('alice', 'case-1', 'toekenning'), 'allocation')
		);
	}//end testHeldForADecisionTypeKeepsOnlyTheAuthoritiesHoldingItsAct()

	public function testHeldForAnUnreachableDecidiqRefusesAsUndetermined(): void {
		$this->decidiq->method('heldBy')->willReturn(null);

		try {
			$this->mandates()->heldFor('alice', 'case-1', 'toekenning');
			$this->fail('must refuse');
		} catch (RefusedException $e) {
			$this->assertSame('mandate-register-unreadable', $e->getRule());
			$this->assertSame(RefusedException::STATUS_INDETERMINATE, $e->getStatus());
			$this->assertSame('The mandate register could not be asked, so your mandates cannot be listed right now.', $e->getSentence());
		}
	}//end testHeldForAnUnreachableDecidiqRefusesAsUndetermined()

	/**
	 * The escalation the refusal tests ask for.
	 *
	 * @return MandateEscalation
	 */
	private function escalation(): MandateEscalation {
		return new MandateEscalation(caseId: 'case-1', decisionType: 'toekenning', reason: 'r');
	}//end escalation()
}//end class
