<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The route that imposes a recovery the settlement proposed.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\GrantRecoveryController;
use OCA\Dossiq\Service\Grant\TerugvorderingService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * POST /api/subsidies/terugvorderingen/{recoveryId}/opleggen.
 *
 * @covers \OCA\Dossiq\Controller\GrantRecoveryController
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class GrantRecoveryControllerTest extends TestCase {

	/**
	 * The recovery service mock.
	 *
	 * @var TerugvorderingService&MockObject
	 */
	private TerugvorderingService $recoveries;

	/**
	 * The session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * Mock the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->recoveries = $this->createMock(originalClassName: TerugvorderingService::class);
		$this->session    = $this->createMock(originalClassName: IUserSession::class);
	}//end setUp()

	/**
	 * Build the controller.
	 *
	 * @return GrantRecoveryController
	 */
	private function controller(): GrantRecoveryController {
		return new GrantRecoveryController(
			request: $this->createMock(originalClassName: IRequest::class),
			recoveryService: $this->recoveries,
			userSession: $this->session,
		);
	}//end controller()

	/**
	 * Sign sofie in.
	 *
	 * @return void
	 */
	private function signIn(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'sofie');
		$this->session->method('getUser')->willReturn(value: $user);
	}//end signIn()

	/**
	 * The routed recovery is imposed and answered as stored.
	 *
	 * @return void
	 */
	public function testItImposesTheRoutedRecovery(): void {
		$this->signIn();
		$imposed = ['id' => 'r-1', 'status' => 'opgelegd', 'managerGoedgekeurd' => true];
		$this->recoveries->expects(matcher: $this->once())->method('impose')->with('r-1')->willReturn(value: $imposed);

		$response = $this->controller()->impose(recoveryId: 'r-1');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $imposed, actual: $response->getData());
	}//end testItImposesTheRoutedRecovery()

	/**
	 * A refusal is answered as 400 with the service's sentence.
	 *
	 * @return void
	 */
	public function testARefusalIsA400WithItsSentence(): void {
		$this->signIn();
		$this->recoveries->method('impose')->willThrowException(
			exception: new OCSBadRequestException(message: 'Alleen een concept-terugvordering kan worden opgelegd')
		);

		$response = $this->controller()->impose(recoveryId: 'r-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Alleen een concept-terugvordering kan worden opgelegd'], actual: $response->getData());
	}//end testARefusalIsA400WithItsSentence()

	/**
	 * A caller without a session gets 401 and nothing is imposed.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->session->method('getUser')->willReturn(value: null);
		$this->recoveries->expects(matcher: $this->never())->method('impose');

		$response = $this->controller()->impose(recoveryId: 'r-1');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Authenticatie vereist'], actual: $response->getData());
	}//end testAnAnonymousCallerIsRefused()
}//end class
