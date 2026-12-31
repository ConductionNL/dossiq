<?php

/**
 * RecallController edge-case unit tests
 *
 * The session and access refusals of every route, a judgement without an
 * in/out-of-scope answer, and the sentence each refusal rule answers with.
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
 * @spec openspec/specs/document-review/spec.md#requirement-the-recall-is-estimated-from-an-elusion-sample-with-its-uncertainty-req-wrs-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\RecallController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\RecallSamplesInterface;
use OCA\Dossiq\Kernel\Contracts\StoppingRulesInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Edge cases of the recall controller.
 */
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\RecallController::class)]
class RecallControllerEdgesTest extends TestCase {

	/** @var IRequest&MockObject */
	private IRequest $request;

	/** @var StoppingRulesInterface&MockObject */
	private StoppingRulesInterface $rules;

	/** @var RecallSamplesInterface&MockObject */
	private RecallSamplesInterface $samples;

	/** @var CaseAccessQuestionInterface&MockObject */
	private CaseAccessQuestionInterface $caseAccess;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	private RecallController $controller;

	/**
	 * Build the controller; IL10N::t answers its input.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->rules = $this->createMock(StoppingRulesInterface::class);
		$this->samples = $this->createMock(RecallSamplesInterface::class);
		$this->caseAccess = $this->createMock(CaseAccessQuestionInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new RecallController(
			$this->request,
			$this->rules,
			$this->samples,
			$this->caseAccess,
			$this->userSession,
			$l10n,
		);
	}//end setUp()

	/**
	 * Sign in a user and let the access guard answer $allowed.
	 *
	 * @param bool $allowed Whether the guard allows.
	 *
	 * @return void
	 */
	private function signIn(bool $allowed = true): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->caseAccess->method('allowsHandle')->willReturn($allowed);
		$this->caseAccess->method('allowsRead')->willReturn($allowed);
	}//end signIn()

	/**
	 * Reading without a session answers 401 and reads nothing.
	 *
	 * @return void
	 */
	public function testRecallWithoutSessionIs401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->rules->expects($this->never())->method('forCase');

		$response = $this->controller->recall('case-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'not-authenticated'], $response->getData());
	}//end testRecallWithoutSessionIs401()

	/**
	 * Judging without a session answers 401.
	 *
	 * @return void
	 */
	public function testJudgeWithoutSessionIs401(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->samples->expects($this->never())->method('judge');

		$response = $this->controller->judge('case-1', 's-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'not-authenticated'], $response->getData());
	}//end testJudgeWithoutSessionIs401()

	/**
	 * Judging without mutation access answers 403.
	 *
	 * @return void
	 */
	public function testJudgeWithoutAccessIs403(): void {
		$this->signIn(allowed: false);
		$this->samples->expects($this->never())->method('judge');

		$response = $this->controller->judge('case-1', 's-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(
			['error' => 'no-case-access', 'message' => 'You do not have access to this case'],
			$response->getData()
		);
	}//end testJudgeWithoutAccessIs403()

	/**
	 * A judgement that is neither in nor out of scope answers 422.
	 *
	 * @return void
	 */
	public function testJudgeWithoutVerdictIs422(): void {
		$this->signIn();
		$this->request->method('getParam')->willReturnMap([['inScope', 'missing', 'maybe']]);
		$this->samples->expects($this->never())->method('judge');

		$response = $this->controller->judge('case-1', 's-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(
			['error' => 'review-recall-judgement-required', 'message' => 'Judge the document in scope or out of scope.'],
			$response->getData()
		);
	}//end testJudgeWithoutVerdictIs422()

	/**
	 * A judgement that names no verdict at all answers 422; it is not recorded as out of scope.
	 *
	 * @return void
	 */
	public function testJudgeWithNoVerdictGivenIs422(): void {
		$this->signIn();
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);
		$this->samples->expects($this->never())->method('judge');

		$response = $this->controller->judge('case-1', 's-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('review-recall-judgement-required', $response->getData()['error']);
	}//end testJudgeWithNoVerdictGivenIs422()

	/**
	 * Sentence per refusal rule.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refusalSentences(): array {
		return [
			'out of range' => ['review-stopping-rule-out-of-range', 'Choose a target between 0.5 and 0.99 and a confidence of 0.90, 0.95 or 0.99.'],
			'locked' => ['review-stopping-rule-locked', 'A stopping rule is declared before review. Once a document is marked, it cannot change.'],
			'rule unavailable' => ['review-stopping-rule-unavailable', 'The stopping rule cannot be stored, so nothing was declared.'],
			'assignee unknown' => ['review-recall-assignee-unknown', 'Choose the reviewer of the sample.'],
			'assignee no access' => ['review-batch-assignee-no-access', 'This reviewer is not in the staff group yet. Ask an administrator to add them to dossiq-medewerkers.'],
			'size' => ['review-recall-size', 'Choose a sample size between 1 and the number of documents set aside or not yet marked.'],
			'document unknown' => ['review-recall-document-unknown', 'Only a sampled document can be judged in the sample.'],
			'sample closed' => ['review-recall-sample-closed', 'Every document of this sample is judged and its estimate is recorded.'],
			'sample unknown' => ['review-recall-sample-unknown', 'This sample is not one of this case.'],
			'judgement required' => ['review-recall-judgement-required', 'Judge the document in scope or out of scope.'],
			'met not recorded' => ['review-stopping-rule-met-not-recorded', 'That the stopping rule was met cannot be recorded, so the last judgement was not stored.'],
			'default' => ['something-else', 'The Recall sample cannot be stored, so nothing was drawn or judged.'],
		];
	}//end refusalSentences()

	/**
	 * Every refusal rule answers its own sentence with the refusal's status.
	 *
	 * @param string $rule     The rule.
	 * @param string $sentence The expected sentence.
	 *
	 * @return void
	 */
	#[DataProvider('refusalSentences')]
	public function testRefusalAnswersItsSentence(string $rule, string $sentence): void {
		$this->signIn();
		$this->request->method('getParam')->willReturnMap([
			['inScope', 'missing', 'true'],
			['documentRef', '', 'doc-1'],
		]);
		$this->samples->expects($this->once())
			->method('judge')
			->with('case-1', 's-1', ['documentRef' => 'doc-1', 'inScope' => true], 'alice')
			->willThrowException(new RefusedException(rule: $rule, sentence: 'ignored', status: Http::STATUS_CONFLICT));

		$response = $this->controller->judge('case-1', 's-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => $rule, 'message' => $sentence], $response->getData());
	}//end testRefusalAnswersItsSentence()
}//end class
