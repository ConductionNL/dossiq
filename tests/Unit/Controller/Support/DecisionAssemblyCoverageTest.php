<?php

/**
 * Coverage of DecisionAssembly: the assembled decision, its linked letter and the unseen-pages refusal
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DecisionAssembly;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\DecisionLetterInterface;
use OCA\Dossiq\Kernel\Contracts\AssessedDecisionInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The decision assembly's answers when it succeeds and when unseen pages refuse it.
 *
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\DecisionAssembly::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class DecisionAssemblyCoverageTest extends TestCase {

	/**
	 * An assembled decision is answered as is when no letters can be linked here.
	 *
	 * @return void
	 */
	public function testWithoutLettersTheDecisionIsAnsweredAsIs(): void {
		$decisions = $this->createMock(originalClassName: AssessedDecisionInterface::class);
		$decisions->expects($this->once())->method('assembleDecision')
			->with('c-1', ['outcome' => 'granted'], '')
			->willReturn(['id' => 'd-1']);
		$assembly = new DecisionAssembly(
			decisionService: $decisions,
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$response = $assembly->assemble(id: 'c-1', choice: ['decisionData' => ['outcome' => 'granted'], 'letter' => '']);

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['id' => 'd-1'], actual: $response->getData());
	}//end testWithoutLettersTheDecisionIsAnsweredAsIs()

	/**
	 * The chosen letter is checked on the case first, and the decision answers the letter it was linked to.
	 *
	 * @return void
	 */
	public function testTheChosenLetterIsCheckedAndLinked(): void {
		$decisions = $this->createMock(originalClassName: AssessedDecisionInterface::class);
		$decisions->method('assembleDecision')->with('c-1', [], 'doc-9')->willReturn(['id' => 'd-1']);
		$letters = $this->createMock(originalClassName: DecisionLetterInterface::class);
		$letters->expects($this->once())->method('assertOnCase')->with('c-1', 'doc-9');
		$letters->expects($this->once())->method('linkDecision')->with(['id' => 'd-1'], 'doc-9')->willReturn('doc-9');
		$assembly = new DecisionAssembly(
			decisionService: $decisions,
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			letters: $letters
		);

		$response = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => 'doc-9']);

		self::assertSame(expected: ['id' => 'd-1', 'letter' => 'doc-9'], actual: $response->getData());
	}//end testTheChosenLetterIsCheckedAndLinked()

	/**
	 * A letter that is not on the case is a 422 and no decision is assembled.
	 *
	 * @return void
	 */
	public function testALetterNotOnTheCaseIsRefusedBeforeAssembly(): void {
		$decisions = $this->createMock(originalClassName: AssessedDecisionInterface::class);
		$decisions->expects($this->never())->method('assembleDecision');
		$letters = $this->createMock(originalClassName: DecisionLetterInterface::class);
		$letters->method('assertOnCase')->willThrowException(new \InvalidArgumentException('letter not on case'));
		$assembly = new DecisionAssembly(
			decisionService: $decisions,
			l10n: $this->createMock(originalClassName: IL10N::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			letters: $letters
		);

		$response = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => 'doc-x']);

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'letter not on case'], actual: $response->getData());
	}//end testALetterNotOnTheCaseIsRefusedBeforeAssembly()

	/**
	 * A decision waiting for unseen pages answers the rule, the sentence and those pages with the refusal's status.
	 *
	 * @return void
	 */
	public function testUnseenPagesRefuseWithThePagesNamed(): void {
		$decisions = $this->createMock(originalClassName: AssessedDecisionInterface::class);
		$decisions->method('assembleDecision')->willThrowException(
			new RefusedException(rule: 'pages-unseen', sentence: 'Pages unseen.', status: Http::STATUS_CONFLICT)
		);
		$decisions->expects($this->once())->method('unseenPages')->with('c-1')->willReturn([['document' => 'doc-1', 'page' => 3]]);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$assembly = new DecisionAssembly(decisionService: $decisions, l10n: $l10n, logger: $logger);

		$response = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => '']);

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(
			expected: [
				'error' => 'pages-unseen',
				'message' => 'The decision waits until every required page has been seen.',
				'unseen' => [['document' => 'doc-1', 'page' => 3]],
			],
			actual: $response->getData()
		);
	}//end testUnseenPagesRefuseWithThePagesNamed()

	/**
	 * A failed assembly is logged with the case and answered as a 500 carrying the failure.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedWithTheCase(): void {
		$decisions = $this->createMock(originalClassName: AssessedDecisionInterface::class);
		$decisions->method('assembleDecision')->willThrowException(new \RuntimeException('store down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('WOO besluit assembly failed: store down', ['app' => 'dossiq', 'caseId' => 'c-1']);
		$assembly = new DecisionAssembly(decisionService: $decisions, l10n: $this->createMock(originalClassName: IL10N::class), logger: $logger);

		$response = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => '']);

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'store down'], actual: $response->getData());
	}//end testAFailureIsLoggedWithTheCase()
	/**
	 * A case decided already answers the core's rule and sentence with 409, without the unseen pages.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T11
	 */
	public function testADecidedCaseAnswersTheCoresSentence(): void {
		$decisions = $this->createMock(originalClassName: AssessedDecisionInterface::class);
		$decisions->method('assembleDecision')->willThrowException(
			new RefusedException(rule: 'decision-document-transition', sentence: 'A decision cannot move from approved to approved.', status: Http::STATUS_CONFLICT)
		);
		$decisions->expects($this->never())->method('unseenPages');
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$assembly = new DecisionAssembly(decisionService: $decisions, l10n: $l10n, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$response = $assembly->assemble(id: 'c-1', choice: ['decisionData' => [], 'letter' => '']);

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(
			expected: ['error' => 'decision-document-transition', 'message' => 'A decision cannot move from approved to approved.'],
			actual: $response->getData()
		);
	}//end testADecidedCaseAnswersTheCoresSentence()
}//end class
