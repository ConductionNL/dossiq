<?php

/**
 * SigningConclusionRecorder coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Signing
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
 * @spec openspec/specs/libresign-besluit-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Signing;

use OCA\Dossiq\Service\DecisionLifecycleService;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Service\Signing\SigningConclusion;
use OCA\Dossiq\Service\CaseDocuments\RestrictedDocumentReaders;
use OCA\Dossiq\Service\Signing\SigningConclusionRecorder;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Dossiq\Tests\Support\BuildsDecisionDocumentSteps;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A conclusion for another request, one that ends unsigned, and one signed without a readers service.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Signing\SigningConclusionRecorder::class)]
#[UsesClass(\OCA\Dossiq\Service\Signing\SigningConclusion::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentStatuses::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentValidator::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionDocumentMove::class)]
class SigningConclusionRecorderCoverageTest extends TestCase {
	use BuildsDecisionDocumentSteps;


	/**
	 * The repository.
	 *
	 * @var DecisionDocumentRepository&MockObject
	 */
	private DecisionDocumentRepository $repository;

	/**
	 * The state machine.
	 *
	 * @var DecisionMoves&MockObject
	 */
	private DecisionMoves $moves;

	/**
	 * Set up a decision whose signing request req-1 is pending.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository = $this->createMock(DecisionDocumentRepository::class);
		$this->repository->method('find')->with('decision-1')->willReturn(
			[
				'id'               => 'decision-1',
				'currentStatus'    => 'approved',
				'compositeContent' => ['fileId' => '41'],
				'signing'          => [
					'state'       => DecisionLifecycleService::SIGNING_REQUESTED,
					'requestId'   => 'req-1',
					'signatory'   => 'mandated-officer',
					'level'       => 'QES',
					'tspProvider' => 'LibreSign',
				],
			]
		);
		$this->moves = $this->createMock(DecisionMoves::class);
	}//end setUp()

	/**
	 * The recorder without a readers service.
	 *
	 * @return SigningConclusionRecorder
	 */
	private function recorder(): SigningConclusionRecorder {
		return new SigningConclusionRecorder(repository: $this->repository, steps: $this->decisionDocumentSteps(moves: $this->moves));
	}//end recorder()

	/**
	 * A conclusion for another request changes nothing.
	 *
	 * @return void
	 */
	public function testOtherRequestIsIgnored(): void {
		$this->repository->expects($this->never())->method('save');

		$conclusion = new SigningConclusion(decisionId: 'decision-1', requestId: 'req-2', status: 'signed');

		$this->assertFalse(condition: $this->recorder()->record(conclusion: $conclusion));
	}//end testOtherRequestIsIgnored()

	/**
	 * A request that ends unsigned is stored as not concluded, the decision stays where it was.
	 *
	 * @return void
	 */
	public function testUnsignedEndIsNotConcluded(): void {
		$saved = null;
		$this->repository->expects($this->once())->method('save')->willReturnCallback(
			static function (array $decision) use (&$saved): array {
				$saved = $decision;
				return $decision;
			}
		);
		// The core would allow the move: only the outcome keeps the decision unsigned.
		$this->moves->method('allowsMove')->willReturn(true);
		$this->moves->expects($this->never())->method('logTransition');

		$conclusion = new SigningConclusion(decisionId: 'decision-1', requestId: 'req-1', status: 'declined');

		$this->assertTrue(condition: $this->recorder()->record(conclusion: $conclusion));
		$this->assertSame(expected: SigningConclusionRecorder::SIGNING_NOT_CONCLUDED, actual: $saved['signing']['state']);
		$this->assertSame(expected: 'declined', actual: $saved['signing']['outcome']);
		$this->assertSame(expected: 'approved', actual: $saved['currentStatus']);
	}//end testUnsignedEndIsNotConcluded()

	/**
	 * A signed copy without a readers service is stored and logged, with no access inheritance asked.
	 *
	 * @return void
	 */
	public function testSignedWithoutReadersIsStoredAndLogged(): void {
		$this->moves->method('allowsMove')->willReturn(true);
		$saved = null;
		$this->repository->expects($this->once())->method('save')->willReturnCallback(
			static function (array $decision) use (&$saved): array {
				$saved = $decision;
				return $decision;
			}
		);
		$this->moves->expects($this->once())->method('logTransition')->with(
			'decision-1',
			'approved',
			'signed',
			$this->callback(static fn (array $metadata): bool => $metadata['actor'] === 'mandated-officer'
				&& $metadata['evidenceMaterial']['signingRequestId'] === 'req-1')
		);

		$conclusion = new SigningConclusion(
			decisionId: 'decision-1',
			requestId: 'req-1',
			status: 'signed',
			signedDocumentRef: '77',
			signedAt: '2026-12-07T10:00:00+00:00'
		);
		$this->assertTrue(condition: $this->recorder()->record(conclusion: $conclusion));
		$this->assertSame(expected: 'signed', actual: $saved['currentStatus']);
		$this->assertSame(expected: '77', actual: $saved['compositeContent']['fileId']);
		$this->assertSame(expected: 'gekwalificeerde-elektronische-handtekening', actual: $saved['signature']['kind']);
		$this->assertSame(expected: SigningConclusionRecorder::SIGNING_CONCLUDED, actual: $saved['signing']['state']);
		$this->assertSame(expected: 'signed', actual: $saved['signing']['outcome']);
	}//end testSignedWithoutReadersIsStoredAndLogged()

	/**
	 * The signed version inherits the original's access exception, made by the signatory.
	 *
	 * @return void
	 */
	public function testTheSignedVersionInheritsTheAccessExceptionFromTheSignatory(): void {
		$this->moves->method('allowsMove')->willReturn(true);
		$readers = $this->createMock(RestrictedDocumentReaders::class);
		$readers->expects($this->once())->method('inheritFromId')->with('41', 77, 'mandated-officer')->willReturn(true);
		$recorder = new SigningConclusionRecorder(
			repository: $this->repository,
			steps: $this->decisionDocumentSteps(moves: $this->moves),
			readers: $readers
		);

		$conclusion = new SigningConclusion(decisionId: 'decision-1', requestId: 'req-1', status: 'signed', signedDocumentRef: '77');

		$this->assertTrue(condition: $recorder->record(conclusion: $conclusion));
	}//end testTheSignedVersionInheritsTheAccessExceptionFromTheSignatory()

	/**
	 * A signature the decision-document core does not allow is recorded as not concluded, and nothing is signed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testASignatureTheCoreRefusesIsNotConcluded(): void {
		$repository = $this->createMock(DecisionDocumentRepository::class);
		$repository->method('find')->willReturn(
			[
				'id' => 'decision-2',
				'currentStatus' => 'draft',
				'signing' => ['state' => DecisionLifecycleService::SIGNING_REQUESTED, 'requestId' => 'req-2', 'signatory' => 'officer', 'level' => 'SES'],
			]
		);
		$saved = null;
		$repository->expects($this->once())->method('save')->willReturnCallback(
			static function (array $decision) use (&$saved): array {
				$saved = $decision;
				return $decision;
			}
		);
		$this->moves->method('allowsMove')->willReturn(true);
		$this->moves->expects($this->never())->method('logTransition');
		$recorder = new SigningConclusionRecorder(repository: $repository, steps: $this->decisionDocumentSteps(moves: $this->moves));

		$conclusion = new SigningConclusion(decisionId: 'decision-2', requestId: 'req-2', status: 'signed', signedDocumentRef: '78');

		$this->assertTrue(condition: $recorder->record(conclusion: $conclusion));
		$this->assertSame(expected: SigningConclusionRecorder::SIGNING_NOT_CONCLUDED, actual: $saved['signing']['state']);
		$this->assertSame(expected: 'draft', actual: $saved['currentStatus']);
		$this->assertArrayNotHasKey(key: 'signature', array: $saved, message: 'A refused signature is not written.');
	}//end testASignatureTheCoreRefusesIsNotConcluded()

	/**
	 * A beschikking approved under mandate signs: the core reads `approved-mandate` as approved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testABeschikkingApprovedUnderMandateSigns(): void {
		$repository = $this->createMock(DecisionDocumentRepository::class);
		$repository->method('find')->willReturn(
			[
				'id' => 'decision-3',
				'currentStatus' => 'approved-mandate',
				'compositeContent' => ['fileId' => '50'],
				'signing' => ['state' => DecisionLifecycleService::SIGNING_REQUESTED, 'requestId' => 'req-3', 'signatory' => 'officer', 'level' => 'AdES'],
			]
		);
		$repository->method('save')->willReturnArgument(0);
		$this->moves->method('allowsMove')->willReturn(true);
		$this->moves->expects($this->once())->method('logTransition')->with('decision-3', 'approved-mandate', 'signed', $this->anything());
		$recorder = new SigningConclusionRecorder(repository: $repository, steps: $this->decisionDocumentSteps(moves: $this->moves));

		$conclusion = new SigningConclusion(decisionId: 'decision-3', requestId: 'req-3', status: 'signed', signedDocumentRef: '51');
		$this->assertTrue(condition: $recorder->record(conclusion: $conclusion));
	}//end testABeschikkingApprovedUnderMandateSigns()
}//end class
