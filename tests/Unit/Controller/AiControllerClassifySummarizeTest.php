<?php

/**
 * AiController classify, summarize and routing unit tests
 *
 * Each endpoint refuses an anonymous caller, refuses a request without its
 * required parameters, and otherwise hands the parameters and the caller's
 * uid to the AI service and answers its result.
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
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AiController;
use OCA\Dossiq\Kernel\Contracts\AiAuditServiceInterface;
use OCA\Dossiq\Kernel\Contracts\AiServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for AiController::classify(), summarize() and suggestRouting().
 */
#[CoversClass(\OCA\Dossiq\Controller\AiController::class)]
class AiControllerClassifySummarizeTest extends TestCase {

	/**
	 * The AI service mock.
	 *
	 * @var AiServiceInterface&MockObject
	 */
	private AiServiceInterface $aiService;

	/**
	 * The user session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The controller under test, over the given request parameters.
	 *
	 * @param array<string, mixed> $params   The request parameters.
	 * @param bool                 $signedIn Whether a user is signed in.
	 *
	 * @return AiController
	 */
	private function controller(array $params, bool $signedIn = true): AiController {
		$this->aiService = $this->createMock(AiServiceInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('lars');
		}

		$this->userSession->method('getUser')->willReturn($user);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (array_key_exists($key, $params) === true ? $params[$key] : $default)
		);

		return new AiController(
			request: $request,
			aiService: $this->aiService,
			auditService: $this->createMock(AiAuditServiceInterface::class),
			userSession: $this->userSession,
			logger: $this->createMock(LoggerInterface::class),
			caseAccessGuard: $this->createMock(CaseAccessQuestionInterface::class),
		);
	}//end controller()

	/**
	 * Classify hands the case, the document and the caller to the service.
	 *
	 * @return void
	 */
	public function testClassifyAnswersTheServiceResult(): void {
		$controller = $this->controller(['caseId' => 'case-1', 'documentId' => 'doc-9']);
		$this->aiService->expects($this->once())->method('classifyDocument')
			->with('case-1', 'doc-9', 'lars')->willReturn(['category' => 'besluit', 'confidence' => 0.9]);

		$response = $controller->classify();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['category' => 'besluit', 'confidence' => 0.9], $response->getData());
	}//end testClassifyAnswersTheServiceResult()

	/**
	 * Classify needs both ids and a signed-in caller.
	 *
	 * @return void
	 */
	public function testClassifyRefusesMissingParametersAndAnonymousCallers(): void {
		foreach ([['caseId' => 'case-1'], ['documentId' => 'doc-9'], ['caseId' => '', 'documentId' => 'doc-9']] as $params) {
			$controller = $this->controller($params);
			$this->aiService->expects($this->never())->method('classifyDocument');
			$response = $controller->classify();
			self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
			self::assertSame(['error' => 'caseId and documentId are required'], $response->getData());
		}

		$controller = $this->controller(['caseId' => 'case-1', 'documentId' => 'doc-9'], signedIn: false);
		$this->aiService->expects($this->never())->method('classifyDocument');
		$response = $controller->classify();
		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		self::assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testClassifyRefusesMissingParametersAndAnonymousCallers()

	/**
	 * Summarize defaults to the case type and passes an optional document.
	 *
	 * @return void
	 */
	public function testSummarizeDefaultsToTheCaseAndPassesTheDocument(): void {
		$controller = $this->controller(['caseId' => 'case-1']);
		$this->aiService->expects($this->once())->method('summarize')
			->with('case-1', 'case', null, 'lars')->willReturn(['summary' => 'Kort']);
		self::assertSame(['summary' => 'Kort'], $controller->summarize()->getData());

		$controller = $this->controller(['caseId' => 'case-1', 'type' => 'document', 'documentId' => 'doc-9']);
		$this->aiService->expects($this->once())->method('summarize')
			->with('case-1', 'document', 'doc-9', 'lars')->willReturn(['summary' => 'Doc']);
		self::assertSame(['summary' => 'Doc'], $controller->summarize()->getData());
	}//end testSummarizeDefaultsToTheCaseAndPassesTheDocument()

	/**
	 * Summarize refuses a missing case, an unknown type and an anonymous caller.
	 *
	 * @return void
	 */
	public function testSummarizeRefusals(): void {
		$controller = $this->controller(['type' => 'case']);
		$this->aiService->expects($this->never())->method('summarize');
		$response = $controller->summarize();
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'caseId is required'], $response->getData());

		$controller = $this->controller(['caseId' => 'case-1', 'type' => 'poem']);
		$this->aiService->expects($this->never())->method('summarize');
		$response = $controller->summarize();
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'type must be one of: case, document, timeline'], $response->getData());

		$controller = $this->controller(['caseId' => 'case-1'], signedIn: false);
		$this->aiService->expects($this->never())->method('summarize');
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->summarize()->getStatus());
	}//end testSummarizeRefusals()

	/**
	 * Routing suggestions go to the service for the case and the caller, and need a case.
	 *
	 * @return void
	 */
	public function testSuggestRoutingAnswersTheServiceAndNeedsACase(): void {
		$controller = $this->controller(['caseId' => 'case-1']);
		$this->aiService->expects($this->once())->method('suggestRouting')
			->with('case-1', 'lars')->willReturn(['team' => 'Vergunningen']);
		self::assertSame(['team' => 'Vergunningen'], $controller->suggestRouting()->getData());

		$controller = $this->controller([]);
		$this->aiService->expects($this->never())->method('suggestRouting');
		$response = $controller->suggestRouting();
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'caseId is required'], $response->getData());
	}//end testSuggestRoutingAnswersTheServiceAndNeedsACase()
}//end class
