<?php

/**
 * Unit tests for CaseBeschikkingChainController: the case's beschikkingen in
 * issue order for a reader of the case; 401 anonymous and 403 without read
 * access, neither reading anything; a failed read is a generic 500.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/beschikking-chain-on-the-case/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseBeschikkingChainController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Service\Beschikking\BeschikkingRepository;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\Dossiq\Controller\CaseBeschikkingChainController
 * @uses \OCA\Dossiq\Service\Beschikking\BeschikkingChain
 */
class CaseBeschikkingChainControllerTest extends TestCase {

	private BeschikkingRepository&MockObject $repository;

	private IUserSession&MockObject $userSession;

	private CaseAccessGuardInterface&MockObject $guard;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->repository = $this->createMock(BeschikkingRepository::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->guard = $this->createMock(CaseAccessGuardInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function controller(): CaseBeschikkingChainController {
		return new CaseBeschikkingChainController(
			appName: 'dossiq',
			request: $this->createMock(IRequest::class),
			repository: $this->repository,
			userSession: $this->userSession,
			accessGuard: $this->guard,
			logger: $this->logger,
		);
	}//end controller()

	public function testAReaderOfTheCaseGetsItsChainInIssueOrder(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->guard->expects(self::once())->method('hasCaseReadAccess')->with('case-1', $user)->willReturn(true);
		$this->repository->expects(self::once())->method('findByCase')->with('case-1')->willReturn(
			[
				['id' => 'b2', 'reference' => 'B-2', 'decisionType' => 'amendment', 'currentStatus' => 'signed', 'supersedes' => 'b1', '@self' => ['created' => '2026-02-01']],
				['id' => 'b1', 'reference' => 'B-1', 'currentStatus' => 'sent', 'supersededBy' => 'b2', '@self' => ['created' => '2026-01-01']],
			]
		);

		$response = $this->controller()->index('case-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		$results = $response->getData()['results'];
		self::assertSame(['b1', 'b2'], array_column($results, 'id'));
		self::assertSame(['replaced', 'in-force'], array_column($results, 'state'));
		self::assertSame('B-2', $results[0]['replacedBy']);
	}//end testAReaderOfTheCaseGetsItsChainInIssueOrder()

	public function testAnAnonymousCallerIsRefused(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->repository->expects(self::never())->method('findByCase');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->index('case-1')->getStatus());
	}//end testAnAnonymousCallerIsRefused()

	public function testACallerWhoMayNotReadTheCaseIsRefused(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->guard->method('hasCaseReadAccess')->willReturn(false);
		$this->repository->expects(self::never())->method('findByCase');

		$response = $this->controller()->index('case-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'You may not read this case'], $response->getData());
	}//end testACallerWhoMayNotReadTheCaseIsRefused()

	public function testAFailedReadIsAGeneric500(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->guard->method('hasCaseReadAccess')->willReturn(true);
		$this->repository->method('findByCase')->willThrowException(new RuntimeException('down'));
		$this->logger->expects(self::once())->method('error');

		$response = $this->controller()->index('case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'Could not complete the request'], $response->getData());
	}//end testAFailedReadIsAGeneric500()
}//end class
