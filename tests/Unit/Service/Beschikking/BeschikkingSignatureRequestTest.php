<?php

/**
 * Unit tests for BeschikkingSignatureRequest: a status that may not be signed
 * and an open request are refused before filinq is asked, the coordinator's
 * seat is checked before the signature is asked for, a request filinq did not
 * take is refused without a save, and a taken request is recorded on the
 * beschikking it waits on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Beschikking;

use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCA\Dossiq\Service\Beschikking\BeschikkingSignatureRequest;
use OCA\Dossiq\Service\BeschikkingService;
use OCA\Dossiq\Service\People\CoordinatorRequirement;
use OCA\Dossiq\Service\Signing\DocumentSigningRequester;
use OCA\Dossiq\Service\StateMachineService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Service\Beschikking\BeschikkingSignatureRequest
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
class BeschikkingSignatureRequestTest extends TestCase {

	private StateMachineService&MockObject $stateMachine;

	private BeschikkingRepository&MockObject $repository;

	private CoordinatorRequirement&MockObject $coordinator;

	private DocumentSigningRequester&MockObject $requester;

	protected function setUp(): void {
		parent::setUp();
		$this->stateMachine = $this->createMock(StateMachineService::class);
		$this->repository = $this->createMock(BeschikkingRepository::class);
		$this->coordinator = $this->createMock(CoordinatorRequirement::class);
		$this->requester = $this->createMock(DocumentSigningRequester::class);
	}//end setUp()

	private function request(): BeschikkingSignatureRequest {
		return new BeschikkingSignatureRequest($this->stateMachine, $this->repository, $this->coordinator, $this->requester);
	}//end request()

	/**
	 * @param array<string, mixed> $decision The stored beschikking.
	 */
	private function stored(array $decision, bool $mayBeSigned = true): void {
		$this->repository->method('requireBeschikking')->willReturn($decision);
		$this->stateMachine->method('validateTransition')->willReturn($mayBeSigned);
	}//end stored()

	public function testTheServiceKeepsTheConstantAsAnAlias(): void {
		$this->assertSame(BeschikkingSignatureRequest::REQUESTED, BeschikkingService::SIGNING_REQUESTED);
		$this->assertSame('requested', BeschikkingSignatureRequest::REQUESTED);
	}//end testTheServiceKeepsTheConstantAsAnAlias()

	public function testAStatusThatMayNotBeSignedIsRefusedBeforeFilinqIsAsked(): void {
		$this->stored(decision: ['currentStatus' => 'draft'], mayBeSigned: false);
		$this->requester->expects($this->never())->method('request');
		$this->coordinator->expects($this->never())->method('requireSeatFilled');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testAStatusThatMayNotBeSignedIsRefusedBeforeFilinqIsAsked()

	public function testAnOpenRequestIsRefusedBeforeFilinqIsAskedAgain(): void {
		$this->stored(decision: ['currentStatus' => 'approved-mandate', 'signing' => ['state' => 'requested']]);
		$this->requester->expects($this->never())->method('request');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('signing_in_progress');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testAnOpenRequestIsRefusedBeforeFilinqIsAskedAgain()

	public function testTheSeatIsCheckedBeforeTheSignatureIsAskedFor(): void {
		$this->stored(decision: ['currentStatus' => 'approved-mandate', 'caseId' => 'case-9']);
		$this->coordinator->expects($this->once())->method('requireSeatFilled')->with('case-9')
			->willThrowException(new RuntimeException('coordinator_required'));
		$this->requester->expects($this->never())->method('request');

		$this->expectExceptionMessage('coordinator_required');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testTheSeatIsCheckedBeforeTheSignatureIsAskedFor()

	public function testARequestFilinqDidNotTakeIsRefusedWithoutASave(): void {
		$this->stored(decision: ['currentStatus' => 'approved-mandate']);
		$this->requester->method('request')->willReturn(['requested' => false, 'requestId' => '', 'reason' => 'absent', 'level' => 'QES']);
		$this->repository->expects($this->never())->method('save');

		$this->expectExceptionMessage('signing_unavailable');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testARequestFilinqDidNotTakeIsRefusedWithoutASave()

	public function testATakenRequestIsRecordedOnTheBeschikking(): void {
		$this->stored(
			decision: ['currentStatus' => 'approved-mandate', 'reference' => 'B-2026-000123', 'compositeContent' => ['fileId' => '77']]
		);
		$this->requester->expects($this->once())->method('request')
			->with('b-1', 'B-2026-000123', '77', ['anna'])
			->willReturn(['requested' => true, 'requestId' => 'sr-1', 'reason' => '', 'level' => 'QES']);
		$this->repository->method('save')->willReturnArgument(0);

		$saved = $this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');

		$this->assertSame('approved-mandate', $saved['currentStatus']);
		$this->assertSame('requested', $saved['signing']['state']);
		$this->assertSame('sr-1', $saved['signing']['requestId']);
		$this->assertSame('QES', $saved['signing']['level']);
		$this->assertSame('tsp', $saved['signing']['tspProvider']);
		$this->assertSame('anna', $saved['signing']['signatory']);
		$this->assertNotSame('', $saved['signing']['requestedAt']);
	}//end testATakenRequestIsRecordedOnTheBeschikking()
}//end class
