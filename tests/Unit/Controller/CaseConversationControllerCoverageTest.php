<?php

/**
 * CaseConversationController availability and refusal tests.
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseConversationController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCaptureServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseConversationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MajorCaseDeclarationInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The instance availability and the refusals of start and declare-major.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseConversationController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\TranslatesRefusals::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseConversationControllerCoverageTest extends TestCase {

	/**
	 * Conversations.
	 *
	 * @var CaseConversationServiceInterface&MockObject
	 */
	private CaseConversationServiceInterface $conversations;

	/**
	 * Major declarations.
	 *
	 * @var MajorCaseDeclarationInterface&MockObject
	 */
	private MajorCaseDeclarationInterface $major;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Wire the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->conversations = $this->createMock(originalClassName: CaseConversationServiceInterface::class);
		$this->major = $this->createMock(originalClassName: MajorCaseDeclarationInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller with the given session user and an allowing guard.
	 *
	 * @param IUser|null $user The session user.
	 *
	 * @return CaseConversationController
	 */
	private function controller(?IUser $user): CaseConversationController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsHandle')->willReturn(true);

		return new CaseConversationController(
			request: $this->createMock(originalClassName: IRequest::class),
			conversations: $this->conversations,
			major: $this->major,
			captures: $this->createMock(originalClassName: CaseCaptureServiceInterface::class),
			caseAccessGuard: $guard,
			userSession: $session,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * A user with uid 'jan'.
	 *
	 * @return IUser
	 */
	private function jan(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');

		return $user;
	}//end jan()

	/**
	 * Availability is 401 for an anonymous caller and the service's answer otherwise.
	 *
	 * @return void
	 */
	public function testAvailability(): void {
		$this->conversations->expects($this->once())
			->method('availability')
			->willReturn(['available' => false, 'reason' => 'no_talk']);

		$anonymous = $this->controller(user: null)->availability();
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $anonymous->getStatus());
		$this->assertSame(expected: ['message' => 'unauthenticated'], actual: $anonymous->getData());

		$signedIn = $this->controller(user: $this->jan())->availability();
		$this->assertSame(expected: Http::STATUS_OK, actual: $signedIn->getStatus());
		$this->assertSame(expected: ['available' => false, 'reason' => 'no_talk'], actual: $signedIn->getData());
	}//end testAvailability()

	/**
	 * A refused start answers with the refusal's own status and rule, and is logged.
	 *
	 * @return void
	 */
	public function testStartRefusalAnswersItsStatus(): void {
		$this->conversations->expects($this->once())
			->method('startConversation')
			->with('case-1', 'Overleg', 'jan')
			->willThrowException(new RefusedException(rule: 'case-closed', sentence: ''));
		$this->logger->expects($this->once())
			->method('info')
			->with('CaseConversationController: start a conversation refused', $this->anything());

		$response = $this->controller(user: $this->jan())->start(caseId: 'case-1', subject: 'Overleg');

		$this->assertSame(expected: RefusedException::STATUS_REFUSED, actual: $response->getStatus());
		$this->assertSame(expected: 'case-closed', actual: $response->getData()['error']);
		$this->assertSame(expected: 'case_closed', actual: $response->getData()['code']);
	}//end testStartRefusalAnswersItsStatus()

	/**
	 * A refused major declaration answers with the refusal's own status, and is logged.
	 *
	 * @return void
	 */
	public function testDeclareMajorRefusalAnswersItsStatus(): void {
		$this->major->expects($this->once())
			->method('declareMajor')
			->with('case-1', 'jan')
			->willThrowException(new RefusedException(rule: 'not-handler', sentence: '', status: RefusedException::STATUS_FORBIDDEN));
		$this->logger->expects($this->once())
			->method('info')
			->with('CaseConversationController: declare a case major refused', $this->anything());

		$response = $this->controller(user: $this->jan())->declareMajor(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: 'not-handler', actual: $response->getData()['error']);
	}//end testDeclareMajorRefusalAnswersItsStatus()
}//end class
