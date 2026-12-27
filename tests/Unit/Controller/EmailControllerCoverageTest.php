<?php

/**
 * EmailController coverage tests
 *
 * The template preview and a JSON body that does not decode to an object.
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

use OCA\Dossiq\Controller\EmailController;
use OCA\Dossiq\Kernel\Contracts\CaseEmailServiceInterface;
use OCA\Dossiq\Tests\Support\PhpInputStream;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Coverage tests for EmailController.
 */
#[CoversClass(\OCA\Dossiq\Controller\EmailController::class)]
class EmailControllerCoverageTest extends TestCase {

	/**
	 * @var CaseEmailServiceInterface&MockObject
	 */
	private CaseEmailServiceInterface $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(originalClassName: CaseEmailServiceInterface::class);
	}//end setUp()

	/**
	 * A controller whose session holds a user, or none.
	 *
	 * @param bool $loggedIn Whether a user is logged in.
	 *
	 * @return EmailController
	 */
	private function controller(bool $loggedIn = true): EmailController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(
			$loggedIn === true ? $this->createMock(originalClassName: IUser::class) : null
		);

		return new EmailController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			emailService: $this->service,
			userSession: $session
		);
	}//end controller()

	/**
	 * Preview renders the posted body against an empty variable map.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function testPreviewResolvesThePostedBody(): void {
		$this->service->expects($this->once())
			->method('resolveVariables')
			->with('Hallo {naam}', [])
			->willReturn('Hallo ');
		$this->service->expects($this->once())
			->method('findUnresolvedVariables')
			->with('Hallo {naam}', [])
			->willReturn(['naam']);

		$controller = $this->controller();
		$response = PhpInputStream::with(
			(string)json_encode(['body' => 'Hallo {naam}']),
			static fn (): JSONResponse => $controller->preview('case-1')
		);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['resolved' => 'Hallo ', 'unresolved' => ['naam']],
			actual: $response->getData()
		);
	}//end testPreviewResolvesThePostedBody()

	/**
	 * Preview without a user is a 401 and touches no template.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function testPreviewWithoutAUserIs401(): void {
		$this->service->expects($this->never())->method('resolveVariables');

		$response = $this->controller(loggedIn: false)->preview('case-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testPreviewWithoutAUserIs401()

	/**
	 * A body that is valid JSON but not an object reads as empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function testANonObjectBodyReadsAsEmpty(): void {
		$this->service->expects($this->once())
			->method('resolveVariables')
			->with('', [])
			->willReturn('');
		$this->service->method('findUnresolvedVariables')->willReturn([]);

		$controller = $this->controller();
		$response = PhpInputStream::with(
			'"just a string"',
			static fn (): JSONResponse => $controller->preview('case-1')
		);

		$this->assertSame(expected: ['resolved' => '', 'unresolved' => []], actual: $response->getData());
	}//end testANonObjectBodyReadsAsEmpty()
}//end class
