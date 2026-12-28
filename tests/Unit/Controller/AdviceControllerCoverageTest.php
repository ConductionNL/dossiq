<?php

/**
 * AdviceController status-transition endpoint tests.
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
 * @spec openspec/specs/advice-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AdviceController;
use OCA\Dossiq\Kernel\Contracts\AdviceServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Tests\Support\ConnectionRequest;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Controller\AdviceController::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\AdviceWrites::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\JsonRequestBody::class)]
class AdviceControllerCoverageTest extends TestCase {

	/**
	 * The advice service.
	 *
	 * @var AdviceServiceInterface&MockObject
	 */
	private AdviceServiceInterface&MockObject $adviceService;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * Creates the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->adviceService = $this->createMock(originalClassName: AdviceServiceInterface::class);
		$this->session       = $this->createMock(originalClassName: IUserSession::class);
	}//end setUp()

	/**
	 * The controller over a request whose raw body is the given JSON.
	 *
	 * @param string $body The raw body.
	 *
	 * @return AdviceController The controller.
	 */
	private function controller(string $body): AdviceController {
		$request = new class($body) extends ConnectionRequest {
			/**
			 * Constructor.
			 *
			 * @param string $body The raw body.
			 */
			public function __construct(private readonly string $body) {
				parent::__construct();
			}//end __construct()

			/**
			 * The raw body.
			 *
			 * @return string
			 */
			public function getContent(): string {
				return $this->body;
			}//end getContent()
		};

		return new AdviceController(
			appName: 'dossiq',
			request: $request,
			adviceService: $this->adviceService,
			userSession: $this->session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			caseAccessGuard: $this->createMock(originalClassName: CaseAccessQuestionInterface::class),
		);
	}//end controller()

	/**
	 * Without a session the transition is refused with 401.
	 *
	 * @return void
	 */
	public function testUnauthenticatedIs401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->adviceService->expects($this->never())->method('transitionStatus');

		$response = $this->controller(body: '{"to":"received"}')->transitionStatus(id: 'a-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testUnauthenticatedIs401()

	/**
	 * A body without a target status is refused with 400.
	 *
	 * @return void
	 */
	public function testMissingToIs400(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->adviceService->expects($this->never())->method('transitionStatus');

		$response = $this->controller(body: '{"adviceDocument":"12"}')->transitionStatus(id: 'a-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'to status is required'], actual: $response->getData());
	}//end testMissingToIs400()

	/**
	 * A target status is handed to the service with the whole body.
	 *
	 * @return void
	 */
	public function testTransitionIsDelegated(): void {
		$this->session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->adviceService->expects($this->once())->method('transitionStatus')
			->with('a-1', 'received', ['to' => 'received', 'adviceDocument' => '12'])
			->willReturn(['id' => 'a-1', 'status' => 'received']);

		$response = $this->controller(body: '{"to":"received","adviceDocument":"12"}')->transitionStatus(id: 'a-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'a-1', 'status' => 'received'], actual: $response->getData());
	}//end testTransitionIsDelegated()
}//end class
