<?php

/**
 * Coverage of RedactionAssistActs: the review, a refusal and bad input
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
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\RedactionAssistActs;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\AnonymisationAssistServiceInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The review of a redaction proposal and the answers of the assist calls.
 *
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-5
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\RedactionAssistActs::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
final class RedactionAssistActsCoverageTest extends TestCase {

	/**
	 * The case and the document.
	 *
	 * @var array<string, string>
	 */
	private const DOCUMENT = ['caseId' => 'c-1', 'documentRef' => 'd-1'];

	/**
	 * A review is passed on with the reviewer and the edited spans, and its result is answered.
	 *
	 * @return void
	 */
	public function testAReviewIsPassedOnAndAnswered(): void {
		$spans = [['start' => 0, 'end' => 3]];
		$assist = $this->createMock(originalClassName: AnonymisationAssistServiceInterface::class);
		$assist->expects($this->once())->method('reviewProposal')
			->with('c-1', 'd-1', 'edit', 'reviewer', $spans)
			->willReturn(['status' => 'edited']);

		$response = $this->acts(assist: $assist)
			->review(document: self::DOCUMENT, user: $this->user(), review: ['decision' => 'edit', 'spans' => $spans]);

		self::assertSame(expected: [Http::STATUS_OK, ['status' => 'edited']], actual: [$response->getStatus(), $response->getData()]);
	}//end testAReviewIsPassedOnAndAnswered()

	/**
	 * A review that fails is a 400 that carries the failure, without a log line.
	 *
	 * @return void
	 */
	public function testAFailedReviewIsA400(): void {
		$assist = $this->createMock(originalClassName: AnonymisationAssistServiceInterface::class);
		$assist->method('reviewProposal')->willThrowException(new \RuntimeException('no proposal'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$response = $this->acts(assist: $assist, logger: $logger)
			->review(document: self::DOCUMENT, user: $this->user(), review: ['decision' => 'accept', 'spans' => null]);

		self::assertSame(expected: [Http::STATUS_BAD_REQUEST, ['error' => 'no proposal']], actual: [$response->getStatus(), $response->getData()]);
	}//end testAFailedReviewIsA400()

	/**
	 * A refusal answers its rule, its sentence and its own status.
	 *
	 * @return void
	 */
	public function testARefusalAnswersItsRuleAndStatus(): void {
		$assist = $this->createMock(originalClassName: AnonymisationAssistServiceInterface::class);
		$assist->method('reviewProposal')->willThrowException(
			new RefusedException(rule: 'other-reviewer', sentence: 'Another reviewer holds this.', status: Http::STATUS_FORBIDDEN)
		);

		$response = $this->acts(assist: $assist)
			->review(document: self::DOCUMENT, user: $this->user(), review: ['decision' => 'accept', 'spans' => null]);

		self::assertSame(
			expected: [Http::STATUS_FORBIDDEN, ['error' => 'other-reviewer', 'message' => 'Another reviewer holds this.']],
			actual: [$response->getStatus(), $response->getData()]
		);
	}//end testARefusalAnswersItsRuleAndStatus()

	/**
	 * Bad input to a proposal is a 400 that is not logged as a failure.
	 *
	 * @return void
	 */
	public function testBadInputIsAn400WithoutALog(): void {
		$assist = $this->createMock(originalClassName: AnonymisationAssistServiceInterface::class);
		$assist->expects($this->once())->method('proposeSpans')
			->with('c-1', 'd-1', '', 'reviewer')
			->willThrowException(new \InvalidArgumentException('empty text'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$response = $this->acts(assist: $assist, logger: $logger)->propose(document: self::DOCUMENT, user: $this->user(), text: '');

		self::assertSame(expected: [Http::STATUS_BAD_REQUEST, ['error' => 'empty text']], actual: [$response->getStatus(), $response->getData()]);
	}//end testBadInputIsAn400WithoutALog()

	/**
	 * A failed proposal is logged with the case and the document.
	 *
	 * @return void
	 */
	public function testAFailedProposalIsLoggedWithItsDocument(): void {
		$assist = $this->createMock(originalClassName: AnonymisationAssistServiceInterface::class);
		$assist->method('proposeSpans')->willThrowException(new \RuntimeException('model unavailable'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'WOO redaction proposal failed: model unavailable',
			['app' => 'dossiq', 'caseId' => 'c-1', 'documentRef' => 'd-1']
		);

		$this->acts(assist: $assist, logger: $logger)->propose(document: self::DOCUMENT, user: $this->user(), text: 'Jan');
	}//end testAFailedProposalIsLoggedWithItsDocument()

	/**
	 * The acts over an assist service.
	 *
	 * @param AnonymisationAssistServiceInterface $assist The assist service.
	 * @param LoggerInterface|null                $logger The logger, a mock when null.
	 *
	 * @return RedactionAssistActs
	 */
	private function acts(AnonymisationAssistServiceInterface $assist, ?LoggerInterface $logger=null): RedactionAssistActs {
		return new RedactionAssistActs(
			anonymisationAssist: $assist,
			logger: $logger ?? $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end acts()

	/**
	 * The reviewer.
	 *
	 * @return IUser&MockObject
	 */
	private function user(): IUser&MockObject {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('reviewer');

		return $user;
	}//end user()
}//end class
