<?php

/**
 * CaseCompletenessController not-found and failure tests.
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
 * @spec openspec/specs/semantic-case-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseCompletenessController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCompletenessInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Dossiq\Controller\CaseCompletenessController::class)]
class CaseCompletenessControllerCoverageTest extends TestCase {

	/**
	 * The completeness service.
	 *
	 * @var CaseCompletenessInterface&MockObject
	 */
	private CaseCompletenessInterface&MockObject $completeness;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller under test, with a reader allowed to read the case.
	 *
	 * @var CaseCompletenessController
	 */
	private CaseCompletenessController $controller;

	/**
	 * Builds the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->completeness = $this->createMock(originalClassName: CaseCompletenessInterface::class);
		$this->logger       = $this->createMock(originalClassName: LoggerInterface::class);
		$session            = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$access = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$access->method('allowsRead')->willReturn(true);
		$this->controller = new CaseCompletenessController(
			request: $this->createMock(originalClassName: IRequest::class),
			caseAccess: $access,
			completeness: $this->completeness,
			userSession: $session,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * A case the service cannot find answers 404.
	 *
	 * @return void
	 */
	public function testUnknownCaseIs404(): void {
		$this->completeness->expects($this->once())->method('forCase')->with('c-1')->willReturn(null);

		$response = $this->controller->show(caseId: 'c-1');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Case not found.'], actual: $response->getData());
	}//end testUnknownCaseIs404()

	/**
	 * A failing read is logged and answers 503.
	 *
	 * @return void
	 */
	public function testFailingReadIs503(): void {
		$this->completeness->method('forCase')->willThrowException(new RuntimeException('store down'));
		$this->logger->expects($this->once())->method('error')->with(
			'Dossiq: completeness of case c-2 could not be read: store down',
			['app' => 'dossiq']
		);

		$response = $this->controller->show(caseId: 'c-2');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'The completeness could not be read.'], actual: $response->getData());
	}//end testFailingReadIs503()
}//end class
