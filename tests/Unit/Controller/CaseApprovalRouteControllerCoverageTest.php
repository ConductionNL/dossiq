<?php

/**
 * CaseApprovalRouteController read-path and sign-in tests.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseApprovalRouteController;
use OCA\Dossiq\Kernel\Contracts\CaseApprovalRouteInterface;
use OCA\Dossiq\Kernel\Contracts\ReadableObjectsInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers show() and the anonymous record() that CaseApprovalRouteControllerTest leaves out.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseApprovalRouteController::class)]
class CaseApprovalRouteControllerCoverageTest extends TestCase {

	/**
	 * The route service.
	 *
	 * @var CaseApprovalRouteInterface&MockObject
	 */
	private CaseApprovalRouteInterface&MockObject $route;

	/**
	 * The reader.
	 *
	 * @var ReadableObjectsInterface&MockObject
	 */
	private ReadableObjectsInterface&MockObject $readable;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->route = $this->createMock(originalClassName: CaseApprovalRouteInterface::class);
		$this->readable = $this->createMock(originalClassName: ReadableObjectsInterface::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return CaseApprovalRouteController
	 */
	private function controller(): CaseApprovalRouteController {
		return new CaseApprovalRouteController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			route: $this->route,
			readable: $this->readable,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * Without a caller both endpoints answer 401 and never touch the route.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsAskedToSignIn(): void {
		$this->readable->method('hasCaller')->willReturn(false);
		$this->readable->expects($this->never())->method('findsAsCaller');
		$this->route->expects($this->never())->method('forCase');
		$this->route->expects($this->never())->method('record');

		$show = $this->controller()->show(caseId: 'case-1');
		$record = $this->controller()->record(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $show->getStatus());
		$this->assertSame(expected: ['error' => 'Sign in to read this case.'], actual: $show->getData());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $record->getStatus());
	}//end testAnonymousCallerIsAskedToSignIn()

	/**
	 * A readable case answers its route, read by the trimmed id.
	 *
	 * @return void
	 */
	public function testShowAnswersTheRoute(): void {
		$this->readable->method('hasCaller')->willReturn(true);
		$this->readable->expects($this->once())->method('findsAsCaller')->with('case', ' case-1 ')->willReturn(true);
		$this->route->expects($this->once())->method('forCase')->with('case-1')->willReturn(['stages' => [['name' => 'Teamleider']]]);

		$response = $this->controller()->show(caseId: ' case-1 ');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['stages' => [['name' => 'Teamleider']]], actual: $response->getData());
	}//end testShowAnswersTheRoute()

	/**
	 * A case the caller cannot read answers 404 without reading the route.
	 *
	 * @return void
	 */
	public function testShowUnreadableCaseIsNotFound(): void {
		$this->readable->method('hasCaller')->willReturn(true);
		$this->readable->method('findsAsCaller')->willReturn(false);
		$this->route->expects($this->never())->method('forCase');

		$response = $this->controller()->show(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Case not found'], actual: $response->getData());
	}//end testShowUnreadableCaseIsNotFound()

	/**
	 * A route that cannot be read answers 503.
	 *
	 * @return void
	 */
	public function testShowUnreachableRouteAnswers503(): void {
		$this->readable->method('hasCaller')->willReturn(true);
		$this->readable->method('findsAsCaller')->willReturn(true);
		$this->route->method('forCase')->willThrowException(new RuntimeException('decidiq down'));

		$response = $this->controller()->show(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The sign-off route could not be read. Try again later.'], actual: $response->getData());
	}//end testShowUnreachableRouteAnswers503()
}//end class
