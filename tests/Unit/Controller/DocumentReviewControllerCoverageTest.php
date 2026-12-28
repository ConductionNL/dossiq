<?php

/**
 * DocumentReviewController refusal sentence coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 * @spec openspec/specs/document-review/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\DocumentReviewController;
use OCA\Dossiq\Controller\Support\ReviewCaseCaller;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\BatchSelectionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewBatchesInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewSummaryInterface;
use OCA\Dossiq\Kernel\Contracts\ReviewWritesInterface;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each refusal rule of a batch write is answered with its own translated sentence.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\ReviewCaseCaller::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\DocumentReviewController::class)]
class DocumentReviewControllerCoverageTest extends TestCase {

	/**
	 * The rules and the sentence each one answers with.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function rules(): array {
		return [
			'assignee without access' => [
				'review-batch-assignee-no-access',
				'This reviewer is not in the staff group yet. Ask an administrator to add them to dossiq-medewerkers.',
			],
			'unknown assignee'        => ['review-batch-assignee-unknown', 'Choose the reviewer of the batch.'],
			'empty batch'             => ['review-batch-empty', 'Put at least one document in the batch.'],
			'foreign document'        => ['review-batch-document-unknown', 'A batch only holds documents of this case.'],
			'pages required'          => ['review-pages-required', 'Name the pages that were displayed.'],
			'batch store unavailable' => ['review-batch-unavailable', 'The Review batch cannot be stored, so nothing was assigned.'],
			'any other rule'          => ['something-else', 'The review cannot be stored, so nothing was marked.'],
		];
	}//end rules()

	/**
	 * A refused selection answers the rule, its sentence and its status.
	 *
	 * @param string $rule     The refused rule.
	 * @param string $sentence The sentence expected.
	 *
	 * @return void
	 */
	#[DataProvider('rules')]
	public function testRefusedBatchAnswersTheRulesSentence(string $rule, string $sentence): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:'.$text);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('reviewer-a');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsHandle')->willReturn(true);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default = null): mixed => $default);

		$selection = $this->createMock(originalClassName: BatchSelectionInterface::class);
		$selection->expects($this->once())->method('select')->with('case-1', [], [])->willThrowException(
			new RefusedException(rule: $rule, sentence: 'untranslated', status: RefusedException::STATUS_UNPROCESSABLE)
		);
		$batches = $this->createMock(originalClassName: ReviewBatchesInterface::class);
		$batches->expects($this->never())->method('create');

		$controller = new DocumentReviewController(
			request: $request,
			writes: $this->createMock(originalClassName: ReviewWritesInterface::class),
			summary: $this->createMock(originalClassName: ReviewSummaryInterface::class),
			batches: $batches,
			selection: $selection,
			caller: new ReviewCaseCaller(userSession: $session, accessGuard: $guard, l10n: $l10n),
			l10n: $l10n
		);

		$response = $controller->createBatch(id: 'case-1');

		$this->assertSame(expected: RefusedException::STATUS_UNPROCESSABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => $rule, 'message' => 'T:'.$sentence], actual: $response->getData());
	}//end testRefusedBatchAnswersTheRulesSentence()
}//end class
