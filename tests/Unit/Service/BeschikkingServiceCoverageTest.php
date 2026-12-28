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
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentSteps;
use OCA\Dossiq\Service\DecisionDocument\TemplateEngineAdapterInterface;
use OCA\Dossiq\Service\DecisionMoves;
use OCA\Dossiq\Service\DocumentSeries\DocumentSeriesNumberer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The guards of the beschikking lifecycle, with every collaborator doubled.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\BeschikkingService::class)]
#[UsesClass(\OCA\Dossiq\Service\DecisionDocument\SuccessorRequest::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Exception\InvalidTransitionException::class)]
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
	 * The approval on the decision-document core.
	 *
	 * @var DecisionDocumentSteps&MockObject
	 */
	private DecisionDocumentSteps $approval;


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
		$this->approval = $this->createMock(originalClassName: DecisionDocumentSteps::class);

		$this->service = new BeschikkingService(
			stateMachine: $this->moves,
			sending: $this->createMock(originalClassName: DecisionDocumentSending::class),
			signatureRequest: $this->createMock(originalClassName: DecisionSignatureRequest::class),
			archive: $this->createMock(originalClassName: DecisionDocumentArchive::class),
			templateAdapter: $this->templates,
			repository: $this->repository,
			approval: $this->approval,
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
		$this->moves->expects($this->once())->method('requireMove')
			->with(decisionId: 'dec-1', nextStatus: 'approved-mandate')
			->willThrowException(new \OCA\Dossiq\Exception\InvalidTransitionException(allowedNext: ['approved']));
		$this->repository->expects($this->never())->method('save');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('invalid_transition');

		$this->service->akkoord(decisionId: 'dec-1', approvedBy: 'alice');
	}//end testAnApprovalTheLifecycleRefusesIsAnInvalidTransition()

	/**
	 * Approval is the core's: what it answers is saved and the stored status is logged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T08
	 */
	public function testApprovalSavesWhatTheCoreApprovedAndLogsItsStatus(): void {
		$stored = ['id' => 'dec-1', 'caseId' => 'case-1', 'currentStatus' => 'draft'];
		$approved = ['currentStatus' => 'approved-mandate', 'mandateGranted' => ['mandateSchemeId' => 'deleg-1']] + $stored;
		$this->repository->method('requireBeschikking')->willReturn($stored);
		$this->moves->method('allowsMove')->willReturn(true);
		$this->approval->expects($this->once())->method('approve')->with(decision: $stored, approvedBy: 'alice')->willReturn($approved);
		$this->repository->expects($this->once())->method('save')->with(decision: $approved)->willReturnArgument(0);
		$this->moves->expects($this->once())->method('logTransition')->with('dec-1', 'draft', 'approved-mandate', $this->anything());

		$this->assertSame(expected: $approved, actual: $this->service->akkoord(decisionId: 'dec-1', approvedBy: 'alice'));
	}//end testApprovalSavesWhatTheCoreApprovedAndLogsItsStatus()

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
