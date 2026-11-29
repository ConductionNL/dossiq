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

use OCA\Dossiq\Controller\SubsidieController;
use OCA\Dossiq\Kernel\Contracts\SubsidieServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TussenrapportageServiceInterface;
use OCA\Dossiq\Kernel\Contracts\VaststellingServiceInterface;
use OCA\Dossiq\Service\Subsidie\BeschikkingService;
use OCA\Dossiq\Service\Subsidie\TerugvorderingService;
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
 * @covers \OCA\Dossiq\Controller\SubsidieController
 *
 * @spec openspec/changes/grant-cases-from-application-to-settlement/tasks.md#1.2
 */
class SubsidieControllerImposeRecoveryTest extends TestCase {

	/**
	 * @var TerugvorderingService&MockObject
	 */
	private TerugvorderingService $recoveries;

	/**
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		$this->recoveries = $this->createMock(TerugvorderingService::class);
		$this->session    = $this->createMock(IUserSession::class);
	}//end setUp()

	/**
	 * @return SubsidieController
	 */
	private function controller(): SubsidieController {
		return new SubsidieController(
			request: $this->createMock(IRequest::class),
			subsidyService: $this->createMock(SubsidieServiceInterface::class),
			decisionService: $this->createMock(BeschikkingService::class),
			tussenrapportage: $this->createMock(TussenrapportageServiceInterface::class),
			determinationService: $this->createMock(VaststellingServiceInterface::class),
			recoveryService: $this->recoveries,
			userSession: $this->session,
		);
	}//end controller()

	/**
	 * @return void
	 */
	private function signIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sofie');
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * The routed recovery is imposed and answered as stored.
	 *
	 * @return void
	 */
	public function testItImposesTheRoutedRecovery(): void {
		$this->signIn();
		$imposed = ['id' => 'r-1', 'status' => 'opgelegd', 'managerGoedgekeurd' => true];
		$this->recoveries->expects($this->once())->method('impose')->with('r-1')->willReturn($imposed);

		$response = $this->controller()->imposeTerugvordering(recoveryId: 'r-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($imposed, $response->getData());
	}//end testItImposesTheRoutedRecovery()

	/**
	 * A refusal is answered as 400 with the service's sentence.
	 *
	 * @return void
	 */
	public function testARefusalIsA400WithItsSentence(): void {
		$this->signIn();
		$this->recoveries->method('impose')->willThrowException(new OCSBadRequestException('Alleen een concept-terugvordering kan worden opgelegd'));

		$response = $this->controller()->imposeTerugvordering(recoveryId: 'r-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Alleen een concept-terugvordering kan worden opgelegd'], $response->getData());
	}//end testARefusalIsA400WithItsSentence()

	/**
	 * A caller without a session gets 401 and nothing is imposed.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->recoveries->expects($this->never())->method('impose');

		$response = $this->controller()->imposeTerugvordering(recoveryId: 'r-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authenticatie vereist'], $response->getData());
	}//end testAnAnonymousCallerIsRefused()
}//end class
