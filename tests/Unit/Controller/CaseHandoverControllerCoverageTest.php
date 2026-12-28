<?php

/**
 * The internal handover's other doors: refusals and failures on accept and
 * refuse, a broken hand, and an anonymous outstanding list.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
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

use OCP\AppFramework\OCS\OCSForbiddenException;
use OCA\Dossiq\Controller\CaseHandoverController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\CaseTransferService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every endpoint's refusal and failure branch, and the guard on accept and refuse.
 *
 *
 * @spec openspec/specs/case-management/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseHandoverController::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseCaller::class)]
class CaseHandoverControllerCoverageTest extends TestCase {

	/**
	 * The one door to every case move.
	 *
	 * @var CaseTransferService&MockObject
	 */
	private CaseTransferService $transfers;

	/**
	 * The per-case guard.
	 *
	 * @var CaseAccessQuestion&MockObject
	 */
	private CaseAccessQuestion $guard;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The posted body, per test.
	 *
	 * @var array<string, mixed>
	 */
	private array $body = [];

	/**
	 * A signed-in handler and a guard that allows.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->transfers = $this->createMock(originalClassName: CaseTransferService::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestion::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');
		$this->userSession->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * A handover that breaks is logged and answered as a 500, not leaked.
	 *
	 * @return void
	 */
	public function testAHandoverThatBreaksIsLoggedAndAnsweredAsFailed(): void {
		$this->guard->method('assertAllowsHandle');
		$this->body = ['team' => 'toezicht', 'reason' => 'handhaving'];
		$this->transfers->method('handToTeam')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects(self::once())
			->method('error')
			->with('CaseHandoverController: hand failed', ['exception' => 'db down']);

		$response = $this->controller()->hand(caseId: 'case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(
			['message' => 'The handover could not be completed.', 'error' => 'handover-failed'],
			$response->getData()
		);
	}//end testAHandoverThatBreaksIsLoggedAndAnsweredAsFailed()

	/**
	 * A caller the guard refuses cannot accept a handover.
	 *
	 * @return void
	 */
	public function testACallerWithoutCaseAccessCannotAccept(): void {
		$this->guard->method('assertAllowsHandle')->willThrowException(new OCSForbiddenException());
		$this->transfers->expects(self::never())->method('acceptHandover');

		$response = $this->controller()->accept(caseId: 'case-1', transferId: 't-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('case-access-denied', $response->getData()['error']);
	}//end testACallerWithoutCaseAccessCannotAccept()

	/**
	 * A refused accept keeps its rule and status.
	 *
	 * @return void
	 */
	public function testARefusedAcceptKeepsItsRule(): void {
		$this->guard->method('assertAllowsHandle');
		$this->transfers->method('acceptHandover')->willThrowException(
			new RefusedException(rule: 'already-settled', sentence: '', status: RefusedException::STATUS_REFUSED)
		);

		$response = $this->controller()->accept(caseId: 'case-1', transferId: 't-1');

		self::assertSame(RefusedException::STATUS_REFUSED, $response->getStatus());
		self::assertSame('already-settled', $response->getData()['error']);
	}//end testARefusedAcceptKeepsItsRule()

	/**
	 * An accept that breaks is answered as failed.
	 *
	 * @return void
	 */
	public function testAnAcceptThatBreaksIsAnsweredAsFailed(): void {
		$this->guard->method('assertAllowsHandle');
		$this->transfers->method('acceptHandover')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects(self::once())->method('error')->with('CaseHandoverController: accept failed', self::anything());

		$response = $this->controller()->accept(caseId: 'case-1', transferId: 't-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('handover-failed', $response->getData()['error']);
	}//end testAnAcceptThatBreaksIsAnsweredAsFailed()

	/**
	 * A caller the guard refuses cannot send a handover back.
	 *
	 * @return void
	 */
	public function testACallerWithoutCaseAccessCannotRefuse(): void {
		$this->guard->method('assertAllowsHandle')->willThrowException(new OCSForbiddenException());
		$this->body = ['reason' => 'niet van ons'];
		$this->transfers->expects(self::never())->method('refuseHandover');

		$response = $this->controller()->refuse(caseId: 'case-1', transferId: 't-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('case-access-denied', $response->getData()['error']);
	}//end testACallerWithoutCaseAccessCannotRefuse()

	/**
	 * A refused send-back keeps its rule and status.
	 *
	 * @return void
	 */
	public function testARefusedSendBackKeepsItsRule(): void {
		$this->guard->method('assertAllowsHandle');
		$this->body = ['reason' => 'niet van ons'];
		$this->transfers->method('refuseHandover')->willThrowException(
			new RefusedException(rule: 'already-settled', sentence: '', status: RefusedException::STATUS_REFUSED)
		);

		$response = $this->controller()->refuse(caseId: 'case-1', transferId: 't-1');

		self::assertSame(RefusedException::STATUS_REFUSED, $response->getStatus());
		self::assertSame('already-settled', $response->getData()['error']);
	}//end testARefusedSendBackKeepsItsRule()

	/**
	 * A send-back that breaks is answered as failed.
	 *
	 * @return void
	 */
	public function testASendBackThatBreaksIsAnsweredAsFailed(): void {
		$this->guard->method('assertAllowsHandle');
		$this->body = ['reason' => 'niet van ons'];
		$this->transfers->method('refuseHandover')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects(self::once())->method('error')->with('CaseHandoverController: refuse failed', self::anything());

		$response = $this->controller()->refuse(caseId: 'case-1', transferId: 't-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('handover-failed', $response->getData()['error']);
	}//end testASendBackThatBreaksIsAnsweredAsFailed()

	/**
	 * An anonymous caller sees no outstanding list.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerSeesNoOutstandingList(): void {
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);
		$this->transfers->expects(self::never())->method('outstandingHandovers');

		$response = $this->controller()->outstanding(team: 'toezicht');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('case-access-denied', $response->getData()['error']);
	}//end testAnAnonymousCallerSeesNoOutstandingList()

	/**
	 * The controller under test, built from the doubles as they now stand.
	 *
	 * @return CaseHandoverController The controller.
	 */
	private function controller(): CaseHandoverController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->body[$key] ?? $default)
		);

		return new CaseHandoverController(
			request: $request,
			transfers: $this->transfers,
			accessGuard: $this->guard,
			groups: $this->createMock(originalClassName: IGroupManager::class),
			userSession: $this->userSession,
			logger: $this->logger,
		);
	}//end controller()
}//end class
