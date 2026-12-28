<?php

/**
 * RetentionClocksController not-found and failure tests.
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

use OCA\Dossiq\Controller\RetentionClocksController;
use OCA\Dossiq\Controller\Support\CaseAccessRefusal;
use OCA\Dossiq\Controller\Support\LiveCaseRetentionClocks;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use OCA\Dossiq\Service\Recycle\RetentionClocks;
use OCP\AppFramework\Http;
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
 * A case that is gone answers 404; a failing read answers 500 and is logged.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseAccessRefusal::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\LiveCaseRetentionClocks::class)]
#[CoversClass(\OCA\Dossiq\Controller\RetentionClocksController::class)]
class RetentionClocksControllerCoverageTest extends TestCase {

	/**
	 * The recycle service.
	 *
	 * @var CaseRecycleService&MockObject
	 */
	private CaseRecycleService $recycle;

	/**
	 * The clocks.
	 *
	 * @var RetentionClocks&MockObject
	 */
	private RetentionClocks $clocks;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The controller under test, with read access granted.
	 *
	 * @var RetentionClocksController
	 */
	private RetentionClocksController $controller;

	/**
	 * Build the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->recycle = $this->createMock(originalClassName: CaseRecycleService::class);
		$this->clocks = $this->createMock(originalClassName: RetentionClocks::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$guard = $this->createMock(originalClassName: CaseAccessQuestion::class);
		$guard->method('allowsRead')->willReturn(true);

		$this->controller = new RetentionClocksController(
			request: $this->createMock(originalClassName: IRequest::class),
			access: new CaseAccessRefusal(userSession: $session, guard: $guard),
			clocks: new LiveCaseRetentionClocks(recycle: $this->recycle, clocks: $this->clocks),
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A case that is no longer live answers 404 and its clocks are never computed.
	 *
	 * @return void
	 */
	public function testAGoneCaseAnswersNotFound(): void {
		$this->recycle->method('liveCase')->willReturn(null);
		$this->clocks->expects($this->never())->method('clocksFor');

		$response = $this->controller->clocks(caseId: 'case-gone');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: 'case_not_found', actual: $response->getData()['code']);
	}//end testAGoneCaseAnswersNotFound()

	/**
	 * A failing read answers 500 with a fixed message and logs the cause.
	 *
	 * @return void
	 */
	public function testAFailingReadAnswersServerErrorAndLogs(): void {
		$this->recycle->method('liveCase')->willThrowException(new RuntimeException('register offline'));
		$this->logger->expects($this->once())
			->method('error')
			->with('Dossiq: could not read the retention clocks: register offline');

		$response = $this->controller->clocks(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Could not read the retention clocks'], actual: $response->getData());
	}//end testAFailingReadAnswersServerErrorAndLogs()
}//end class
