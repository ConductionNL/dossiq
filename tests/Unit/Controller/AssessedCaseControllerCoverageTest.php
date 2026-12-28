<?php

/**
 * AssessedCaseController sign-in and reviewed-span tests.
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
 * @spec openspec/changes/archive/2026-07-16-woo-llm-anonymisation/tasks.md#task-2-4
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\Support\AssessmentActs;
use OCA\Dossiq\Controller\Support\CaseChangeGate;
use OCA\Dossiq\Controller\Support\DecisionAssembly;
use OCA\Dossiq\Controller\Support\PublicationActs;
use OCA\Dossiq\Controller\Support\RedactionAssistActs;
use OCA\Dossiq\Controller\Support\TermExtensionActs;
use OCA\Dossiq\Controller\AssessedCaseController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Signed out, extending and deciding are refused; a reviewer's edited spans reach the review.
 */
#[CoversClass(\OCA\Dossiq\Controller\AssessedCaseController::class)]
class AssessedCaseControllerCoverageTest extends TestCase {

	/**
	 * The redaction acts.
	 *
	 * @var RedactionAssistActs&MockObject
	 */
	private RedactionAssistActs $redactions;

	/**
	 * The controller for `$user`, with `$params` on the request.
	 *
	 * @param IUser|null           $user   The signed-in user.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return AssessedCaseController
	 */
	private function controller(?IUser $user, array $params = []): AssessedCaseController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$this->redactions = $this->createMock(originalClassName: RedactionAssistActs::class);

		return new AssessedCaseController(
			appName: 'dossiq',
			request: $request,
			userSession: $session,
			changeGate: $this->createMock(originalClassName: CaseChangeGate::class),
			assessments: $this->createMock(originalClassName: AssessmentActs::class),
			termExtension: $this->createMock(originalClassName: TermExtensionActs::class),
			decisions: $this->createMock(originalClassName: DecisionAssembly::class),
			publications: $this->createMock(originalClassName: PublicationActs::class),
			redactions: $this->redactions,
		);
	}//end controller()

	/**
	 * A signed-out caller can neither extend the deadline nor create a decision.
	 *
	 * @return void
	 */
	public function testASignedOutCallerIsRefused(): void {
		$controller = $this->controller(user: null);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->extendDeadline(id: 'case-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->createDecision(id: 'case-1')->getStatus());
	}//end testASignedOutCallerIsRefused()

	/**
	 * The spans a reviewer edited are handed to the review with the decision.
	 *
	 * @return void
	 */
	public function testEditedSpansReachTheReview(): void {
		$spans = [['start' => 4, 'end' => 9]];
		$controller = $this->controller(user: $this->createMock(originalClassName: IUser::class), params: ['decision' => 'approve', 'spans' => $spans]);
		$answer = new JSONResponse(['status' => 'approved']);
		$this->redactions->expects($this->once())
			->method('review')
			->with(['caseId' => 'case-1', 'documentRef' => 'doc-1'], $this->anything(), ['decision' => 'approve', 'spans' => $spans])
			->willReturn($answer);

		$this->assertSame(expected: $answer, actual: $controller->reviewRedactionProposal(id: 'case-1', documentRef: 'doc-1'));
	}//end testEditedSpansReachTheReview()
}//end class
