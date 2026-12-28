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
use OCA\Dossiq\Controller\Support\AdminOrRecoveryHandler;
use OCA\Dossiq\Controller\Support\RecoveryCaseHandler;
use OCA\Dossiq\Controller\Support\RecoveryImposeGuard;
use OCA\Dossiq\Service\Grant\TerugvorderingService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\OwningCaseResolverInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * POST /api/subsidies/terugvorderingen/{recoveryId}/opleggen.
 *
 *
 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
 */
#[CoversClass(\OCA\Dossiq\Controller\GrantRecoveryController::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\RecoveryImposeGuard::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\AdminOrRecoveryHandler::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\RecoveryCaseHandler::class)]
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
	 * Whether the caller handles the case of the recovery.
	 *
	 * @var boolean
	 */
	private bool $handles = true;

	/**
	 * Whether the caller is an admin.
	 *
	 * @var boolean
	 */
	private bool $admin = false;

	/**
	 * The case of the recovery, null when none is found.
	 *
	 * @var string|null
	 */
	private ?string $caseId = 'case-1';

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
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (): bool => $this->admin);
		$access = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$access->method('allowsUserToHandle')->willReturnCallback(fn (): bool => $this->handles);
		$resolver = $this->createMock(originalClassName: OwningCaseResolverInterface::class);
		$resolver->method('resolveAlong')->willReturnCallback(fn (): ?string => $this->caseId);

		return new GrantRecoveryController(
			request: $this->createMock(originalClassName: IRequest::class),
			recoveryService: $this->recoveries,
			imposeGuard: new RecoveryImposeGuard(
				userSession: $this->session,
				mayImpose: new AdminOrRecoveryHandler(
					handler: new RecoveryCaseHandler(caseAccess: $access, owningCase: $resolver),
					groupManager: $groups,
				),
			),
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
	 * A caller who neither handles the case nor is an admin gets 403 and nothing is imposed.
	 *
	 * @return void
	 */
	public function testACallerOutsideTheCaseIsForbidden(): void {
		$this->signIn();
		$this->recoveries->expects(matcher: $this->never())->method('impose');

		$this->handles = false;
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->impose(recoveryId: 'r-1')->getStatus());

		$this->handles = true;
		$this->caseId  = null;
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->impose(recoveryId: 'r-1')->getStatus());
	}//end testACallerOutsideTheCaseIsForbidden()

	/**
	 * An admin may impose a recovery without handling its case.
	 *
	 * @return void
	 */
	public function testAnAdminMayImpose(): void {
		$this->signIn();
		$this->admin   = true;
		$this->handles = false;
		$this->recoveries->expects(matcher: $this->once())->method('impose')->willReturn(value: ['id' => 'r-1']);

		$this->assertSame(expected: Http::STATUS_OK, actual: $this->controller()->impose(recoveryId: 'r-1')->getStatus());
	}//end testAnAdminMayImpose()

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
