<?php

/**
 * Unit tests for asking filinq to sign a beschikking.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\DecisionDocument
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionDocument\DecisionSignatureRequest;
use OCA\Dossiq\Service\BeschikkingService;
use OCA\Dossiq\Service\People\CoordinatorRequirement;
use OCA\Dossiq\Service\Signing\DocumentSigningRequester;
use OCA\Dossiq\Service\DecisionMoves;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Pins the refusals before filinq is asked, the seat check before the request, and the waiting record.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DecisionDocument\DecisionSignatureRequest::class)]
class DecisionSignatureRequestTest extends TestCase {

	/**
	 * The state-machine guard.
	 *
	 * @var DecisionMoves&MockObject
	 */
	private DecisionMoves&MockObject $stateMachine;

	/**
	 * Beschikking persistence.
	 *
	 * @var DecisionDocumentRepository&MockObject
	 */
	private DecisionDocumentRepository&MockObject $repository;

	/**
	 * The seat a case type may insist on.
	 *
	 * @var CoordinatorRequirement&MockObject
	 */
	private CoordinatorRequirement&MockObject $coordinator;

	/**
	 * Filinq's side of the request.
	 *
	 * @var DocumentSigningRequester&MockObject
	 */
	private DocumentSigningRequester&MockObject $requester;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stateMachine = $this->createMock(originalClassName: DecisionMoves::class);
		$this->repository = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$this->coordinator = $this->createMock(originalClassName: CoordinatorRequirement::class);
		$this->requester = $this->createMock(originalClassName: DocumentSigningRequester::class);
	}//end setUp()

	/**
	 * The request under test.
	 *
	 * @return DecisionSignatureRequest
	 */
	private function request(): DecisionSignatureRequest {
		return new DecisionSignatureRequest(
			stateMachine: $this->stateMachine,
			repository: $this->repository,
			coordinator: $this->coordinator,
			signingRequester: $this->requester,
		);
	}//end request()

	/**
	 * Store a beschikking and say whether its status may move to signed.
	 *
	 * @param array<string, mixed> $decision    The stored beschikking.
	 * @param boolean              $mayBeSigned Whether the state machine allows the move.
	 *
	 * @return void
	 */
	private function stored(array $decision, bool $mayBeSigned=true): void {
		$this->repository->method('requireBeschikking')->willReturn($decision);
		$this->stateMachine->method('allowsMove')->willReturn($mayBeSigned);
	}//end stored()

	/**
	 * The service keeps the waiting state as an alias of the request's own.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheConstantAsAnAlias(): void {
		$this->assertSame(expected: DecisionSignatureRequest::REQUESTED, actual: BeschikkingService::SIGNING_REQUESTED);
		$this->assertSame(expected: 'requested', actual: DecisionSignatureRequest::REQUESTED);
	}//end testTheServiceKeepsTheConstantAsAnAlias()

	/**
	 * A status that may not be signed is refused before the seat or filinq is asked.
	 *
	 * @return void
	 */
	public function testAStatusThatMayNotBeSignedIsRefusedBeforeFilinqIsAsked(): void {
		$this->stored(decision: ['currentStatus' => 'draft'], mayBeSigned: false);
		$this->requester->expects($this->never())->method('request');
		$this->coordinator->expects($this->never())->method('requireSeatFilled');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'invalid_transition');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testAStatusThatMayNotBeSignedIsRefusedBeforeFilinqIsAsked()

	/**
	 * A request that is still open is refused before filinq is asked again.
	 *
	 * @return void
	 */
	public function testAnOpenRequestIsRefusedBeforeFilinqIsAskedAgain(): void {
		$this->stored(decision: ['currentStatus' => 'approved-mandate', 'signing' => ['state' => 'requested']]);
		$this->requester->expects($this->never())->method('request');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'signing_in_progress');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testAnOpenRequestIsRefusedBeforeFilinqIsAskedAgain()

	/**
	 * The coordinator's seat is checked for the case before the signature is asked for.
	 *
	 * @return void
	 */
	public function testTheSeatIsCheckedBeforeTheSignatureIsAskedFor(): void {
		$this->stored(decision: ['currentStatus' => 'approved-mandate', 'caseId' => 'case-9']);
		$this->coordinator->expects($this->once())->method('requireSeatFilled')->with('case-9')
			->willThrowException(new RuntimeException(message: 'coordinator_required'));
		$this->requester->expects($this->never())->method('request');

		$this->expectExceptionMessage(message: 'coordinator_required');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testTheSeatIsCheckedBeforeTheSignatureIsAskedFor()

	/**
	 * A request filinq did not take is refused and nothing is saved.
	 *
	 * @return void
	 */
	public function testARequestFilinqDidNotTakeIsRefusedWithoutASave(): void {
		$this->stored(decision: ['currentStatus' => 'approved-mandate']);
		$this->requester->method('request')->willReturn(['requested' => false, 'requestId' => '', 'reason' => 'absent', 'level' => 'QES']);
		$this->repository->expects($this->never())->method('save');

		$this->expectExceptionMessage(message: 'signing_unavailable');
		$this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');
	}//end testARequestFilinqDidNotTakeIsRefusedWithoutASave()

	/**
	 * A request filinq took is recorded on the beschikking, whose status does not move.
	 *
	 * @return void
	 */
	public function testATakenRequestIsRecordedOnTheBeschikking(): void {
		$this->stored(
			decision: ['currentStatus' => 'approved-mandate', 'reference' => 'B-2026-000123', 'compositeContent' => ['fileId' => '77']]
		);
		$this->requester->expects($this->once())->method('request')
			->with('b-1', 'B-2026-000123', '77', ['anna'])
			->willReturn(['requested' => true, 'requestId' => 'sr-1', 'reason' => '', 'level' => 'QES']);
		$this->repository->method('save')->willReturnArgument(0);

		$saved = $this->request()->request(decisionId: 'b-1', tspProvider: 'tsp', signatory: 'anna');

		$this->assertSame(expected: 'approved-mandate', actual: $saved['currentStatus']);
		$this->assertSame(expected: 'requested', actual: $saved['signing']['state']);
		$this->assertSame(expected: 'sr-1', actual: $saved['signing']['requestId']);
		$this->assertSame(expected: 'QES', actual: $saved['signing']['level']);
		$this->assertSame(expected: 'tsp', actual: $saved['signing']['tspProvider']);
		$this->assertSame(expected: 'anna', actual: $saved['signing']['signatory']);
		$this->assertNotSame(expected: '', actual: $saved['signing']['requestedAt']);
	}//end testATakenRequestIsRecordedOnTheBeschikking()
}//end class
