<?php

/**
 * CaseAssignmentController edge-case unit tests
 *
 * The failure paths: a claim whose pre-read refuses or throws, a gesture
 * that throws something other than a refusal, and a refusal code the
 * controller does not know.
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
 * @spec openspec/specs/case-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use LogicException;
use OCA\Dossiq\Controller\CaseAssignmentController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAssignmentServiceInterface;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge cases of the claim/release/state endpoints.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseAssignmentController::class)]
class CaseAssignmentControllerEdgesTest extends TestCase {

	/**
	 * The assignment service.
	 *
	 * @var CaseAssignmentServiceInterface&MockObject
	 */
	private CaseAssignmentServiceInterface&MockObject $assignment;

	/**
	 * The guard.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface&MockObject $guard;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Wire mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->assignment = $this->createMock(CaseAssignmentServiceInterface::class);
		$this->guard = $this->createMock(CaseAccessQuestionInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the controller with a signed-in user.
	 *
	 * @return CaseAssignmentController
	 */
	private function controller(): CaseAssignmentController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new CaseAssignmentController(
			request: $this->createMock(IRequest::class),
			assignment: $this->assignment,
			caseAccessGuard: $this->guard,
			userSession: $session,
			l10n: $l10n,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * A claim whose pre-read refuses answers that refusal and never claims.
	 *
	 * @return void
	 */
	public function testClaimPreReadRefusal(): void {
		$this->assignment->expects($this->once())->method('state')
			->with('case-1', 'behandelaar')
			->willThrowException(new RuntimeException('case_not_found'));
		$this->assignment->expects($this->never())->method('claim');
		$this->logger->expects($this->once())->method('info')
			->with('CaseAssignmentController: the gesture was refused', ['code' => 'case_not_found', 'caseId' => 'case-1']);

		$response = $this->controller()->claim(caseId: 'case-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'This case could not be found.', 'code' => 'case_not_found'], $response->getData());
		$this->assertArrayNotHasKey('Deprecation', $response->getHeaders());
	}//end testClaimPreReadRefusal()

	/**
	 * A claim whose pre-read fails unexpectedly answers 500 and logs it.
	 *
	 * @return void
	 */
	public function testClaimPreReadFailure(): void {
		$this->assignment->method('state')->willThrowException(new LogicException('boom'));
		$this->assignment->expects($this->never())->method('claim');
		$this->logger->expects($this->once())->method('error')
			->with('CaseAssignmentController: could not read the assignment', ['exception' => 'boom', 'caseId' => 'case-2']);

		$response = $this->controller()->claim(caseId: 'case-2');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'The case could not be read.'], $response->getData());
	}//end testClaimPreReadFailure()

	/**
	 * A gesture failing with a non-refusal answers 500 and logs it.
	 *
	 * @return void
	 */
	public function testGestureFailure(): void {
		$this->assignment->method('state')->willThrowException(new LogicException('kapot'));
		$this->logger->expects($this->once())->method('error')
			->with('CaseAssignmentController: the gesture failed', ['exception' => 'kapot', 'caseId' => 'case-3']);

		$response = $this->controller()->state(caseId: 'case-3');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'The assignment could not be changed.'], $response->getData());
	}//end testGestureFailure()

	/**
	 * A release failing with a non-refusal is still marked deprecated.
	 *
	 * @return void
	 */
	public function testReleaseFailureKeepsDeprecationHeaders(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->assignment->method('release')->willThrowException(new LogicException('x'));

		$response = $this->controller()->release(caseId: 'case-4');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame('true', $response->getHeaders()['Deprecation']);
		$this->assertSame('x-openregister-action.release', $response->getHeaders()['X-Dossiq-Successor']);
	}//end testReleaseFailureKeepsDeprecationHeaders()

	/**
	 * An unknown refusal code answers 400 with the generic sentence and the code.
	 *
	 * @return void
	 */
	public function testUnknownRefusalCode(): void {
		$this->assignment->method('state')->willThrowException(new RuntimeException('weird_rule'));

		$response = $this->controller()->state(caseId: 'case-5');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'The assignment could not be changed.', 'code' => 'weird_rule'], $response->getData());
	}//end testUnknownRefusalCode()
	/**
	 * Releasing a case nobody holds answers 409 not_assigned, with deprecation headers.
	 *
	 * @return void
	 */
	public function testReleaseNotAssigned(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->assignment->expects($this->once())->method('release')
			->with('case-6', 'behandelaar')
			->willThrowException(new RuntimeException('not_assigned'));

		$response = $this->controller()->release(caseId: 'case-6');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => 'Nobody is handling this case.', 'code' => 'not_assigned'], $response->getData());
		$this->assertSame('true', $response->getHeaders()['Deprecation']);
	}//end testReleaseNotAssigned()
}//end class
