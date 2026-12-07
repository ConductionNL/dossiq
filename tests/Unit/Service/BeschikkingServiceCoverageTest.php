<?php

/**
 * BeschikkingService guard and delegation tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\BeschikkingService;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentArchive;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSending;
use OCA\Dossiq\Service\DecisionDocument\DecisionSignatureRequest;
use OCA\Dossiq\Service\DecisionDocument\MandaatVerifier;
use OCA\Dossiq\Service\DecisionDocument\TemplateEngineAdapterInterface;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The guards of the beschikking lifecycle, with every collaborator doubled.
 *
 * @covers \OCA\Dossiq\Service\BeschikkingService
 * @uses   \OCA\Dossiq\Service\DecisionDocument\SuccessorRequest
 * @uses   \OCA\Dossiq\Exception\RefusedException
 */
class BeschikkingServiceCoverageTest extends TestCase {

	/**
	 * The state machine.
	 *
	 * @var DecisionMoves&MockObject
	 */
	private DecisionMoves $moves;

	/**
	 * The template adapter.
	 *
	 * @var TemplateEngineAdapterInterface&MockObject
	 */
	private TemplateEngineAdapterInterface $templates;

	/**
	 * The repository.
	 *
	 * @var DecisionDocumentRepository&MockObject
	 */
	private DecisionDocumentRepository $repository;

	/**
	 * The mandate verifier.
	 *
	 * @var MandaatVerifier&MockObject
	 */
	private MandaatVerifier $mandates;

	/**
	 * The service under test.
	 *
	 * @var BeschikkingService
	 */
	private BeschikkingService $service;

	/**
	 * Build the service on doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->moves = $this->createMock(originalClassName: DecisionMoves::class);
		$this->templates = $this->createMock(originalClassName: TemplateEngineAdapterInterface::class);
		$this->repository = $this->createMock(originalClassName: DecisionDocumentRepository::class);
		$this->mandates = $this->createMock(originalClassName: MandaatVerifier::class);

		$this->service = new BeschikkingService(
			stateMachine: $this->moves,
			sending: $this->createMock(originalClassName: DecisionDocumentSending::class),
			signatureRequest: $this->createMock(originalClassName: DecisionSignatureRequest::class),
			archive: $this->createMock(originalClassName: DecisionDocumentArchive::class),
			templateAdapter: $this->templates,
			repository: $this->repository,
			mandateVerifier: $this->mandates,
			remedy: $this->createMock(originalClassName: CaseRemedy::class),
			numberer: $this->createMock(originalClassName: DocumentSeriesNumberer::class),
		);
	}//end setUp()

	/**
	 * A beschikking without a case is refused before anything is resolved or written.
	 *
	 * @return void
	 */
	public function testComposeWithoutACaseIsRefused(): void {
		$this->templates->expects($this->never())->method('resolveVersion');
		$this->repository->expects($this->never())->method('save');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('zaakId_required');

		$this->service->compose(caseId: '');
	}//end testComposeWithoutACaseIsRefused()

	/**
	 * A renderer failure that is not an unknown template passes through unchanged.
	 *
	 * @return void
	 */
	public function testARendererFailureOtherThanAnUnknownTemplateIsRethrown(): void {
		$failure = new RuntimeException('filinq_unreachable');
		$this->templates->expects($this->once())->method('resolveVersion')
			->with('tpl-x', $this->isType('string'))
			->willThrowException($failure);
		$this->repository->expects($this->never())->method('save');

		try {
			$this->service->compose(caseId: 'case-1', templateId: 'tpl-x');
			$this->fail('The renderer failure must pass through.');
		} catch (RefusedException $e) {
			$this->fail('A renderer failure is not an unknown template.');
		} catch (RuntimeException $e) {
			$this->assertSame($failure, $e);
		}
	}//end testARendererFailureOtherThanAnUnknownTemplateIsRethrown()

	/**
	 * Approval the lifecycle does not allow is refused and writes nothing.
	 *
	 * @return void
	 */
	public function testAnApprovalTheLifecycleRefusesIsAnInvalidTransition(): void {
		$this->repository->method('requireBeschikking')->willReturn(['id' => 'dec-1', 'currentStatus' => 'sent']);
		$this->moves->expects($this->once())->method('allowsMove')
			->with(decisionId: 'dec-1', nextStatus: 'approved-mandate')
			->willReturn(false);
		$this->repository->expects($this->never())->method('save');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');

		$this->service->akkoord(decisionId: 'dec-1', approvedBy: 'alice');
	}//end testAnApprovalTheLifecycleRefusesIsAnInvalidTransition()

	/**
	 * Verifying a mandate hands every argument to the verifier and returns its answer.
	 *
	 * @return void
	 */
	public function testVerifyMandaatDelegatesToTheVerifier(): void {
		$regeling = ['levels' => ['teamleider' => 1000]];
		$this->mandates->expects($this->exactly(2))->method('verifyMandaat')
			->with(
				regeling: $regeling,
				level: 'teamleider',
				amount: 500.0,
				decisionType: 'toekenning',
				caseType: 'subsidie',
			)
			->willReturnOnConsecutiveCalls(true, false);

		$this->assertTrue($this->service->verifyMandaat(regeling: $regeling, level: 'teamleider', amount: 500.0, decisionType: 'toekenning', caseType: 'subsidie'));
		$this->assertFalse($this->service->verifyMandaat(regeling: $regeling, level: 'teamleider', amount: 500.0, decisionType: 'toekenning', caseType: 'subsidie'));
	}//end testVerifyMandaatDelegatesToTheVerifier()

	/**
	 * A second successor whose successor carries no number names the successor's id.
	 *
	 * @return void
	 */
	public function testASecondSuccessorWithoutANumberIsNamedByItsId(): void {
		$this->repository->method('requireBeschikking')->willReturn(['id' => 'dec-1', 'currentStatus' => 'sent', 'supersededBy' => ' dec-2 ']);
		$this->moves->method('isImmutable')->willReturn(true);
		$this->repository->expects($this->once())->method('find')->with(decisionId: 'dec-2')->willReturn(['id' => 'dec-2', 'reference' => '  ']);
		$this->repository->expects($this->never())->method('save');

		try {
			$this->service->issueSuccessor(originalId: 'dec-1', kind: 'amendment');
			$this->fail('A second successor must be refused.');
		} catch (RefusedException $e) {
			$this->assertSame('already-superseded', $e->getRule());
			$this->assertSame('This beschikking has already been replaced by dec-2. Correct that beschikking instead.', $e->getSentence());
		}
	}//end testASecondSuccessorWithoutANumberIsNamedByItsId()
}//end class
