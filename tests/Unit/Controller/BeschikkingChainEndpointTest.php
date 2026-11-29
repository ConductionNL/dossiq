<?php

/**
 * Unit tests for BeschikkingController::chain(): the case's beschikkingen in
 * issue order for a reader of the case; 401 anonymous and 403 without read
 * access, neither reaching the service; a failed read is a generic 500.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\BeschikkingController;
use OCA\Dossiq\Kernel\Contracts\BeschikkingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Dossiq\Controller\BeschikkingController
 */
class BeschikkingChainEndpointTest extends TestCase {

	private BeschikkingServiceInterface&MockObject $service;

	private IUserSession&MockObject $userSession;

	private CaseAccessGuardInterface&MockObject $guard;

	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(BeschikkingServiceInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->guard = $this->createMock(CaseAccessGuardInterface::class);
	}//end setUp()

	private function controller(): BeschikkingController {
		return new BeschikkingController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			decisionService: $this->service,
			userSession: $this->userSession,
			logger: $this->createMock(LoggerInterface::class),
			accessGuard: $this->guard,
		);
	}//end controller()

	public function testAReaderOfTheCaseGetsItsChain(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->guard->expects(self::once())->method('hasCaseReadAccess')->with('case-1', $user)->willReturn(true);
		$rows = [['id' => 'b1', 'reference' => 'B-2026-000123', 'state' => 'in-force']];
		$this->service->expects(self::once())->method('chainOf')->with('case-1')->willReturn($rows);

		$response = $this->controller()->chain('case-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['results' => $rows], $response->getData());
	}//end testAReaderOfTheCaseGetsItsChain()

	public function testAnAnonymousCallerIsRefused(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->service->expects(self::never())->method('chainOf');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->chain('case-1')->getStatus());
	}//end testAnAnonymousCallerIsRefused()

	public function testACallerWhoMayNotReadTheCaseIsRefused(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->guard->method('hasCaseReadAccess')->willReturn(false);
		$this->service->expects(self::never())->method('chainOf');

		$response = $this->controller()->chain('case-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'You may not read this case'], $response->getData());
	}//end testACallerWhoMayNotReadTheCaseIsRefused()

	public function testAFailedReadIsAGeneric500(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->guard->method('hasCaseReadAccess')->willReturn(true);
		$this->service->method('chainOf')->willThrowException(new \RuntimeException('down'));

		$response = $this->controller()->chain('case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Could not complete the request'], $response->getData());
	}//end testAFailedReadIsAGeneric500()
}//end class
