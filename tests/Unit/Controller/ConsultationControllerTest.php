<?php

/**
 * ConsultationController Unit Tests
 *
 * Tests for the ConsultationController REST API covering authentication guards,
 * consultation listing, creation, and the public token endpoint.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/consultation-management/tasks.md#TASK-CN-04
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\AppInfo\Application;
use OCA\Dossiq\Controller\AdvisoryBodyController;
use OCA\Dossiq\Controller\ConsultationController;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\AdvisoryBodyService;
use OCA\Dossiq\Service\Consultation\ConsultationAccessGuard;
use OCA\Dossiq\Service\ConsultationService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ConsultationController.
 */
#[UsesClass(\OCA\Dossiq\Service\Consultation\ConsultationAccessGuard::class)]
#[CoversClass(\OCA\Dossiq\Controller\ConsultationController::class)]
#[CoversClass(\OCA\Dossiq\Controller\AdvisoryBodyController::class)]
class ConsultationControllerTest extends TestCase {

	/**
	 * Mocked IRequest.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * Mocked ConsultationService.
	 *
	 * @var ConsultationService|MockObject
	 */
	private ConsultationService $consultationService;

	/**
	 * Mocked AdvisoryBodyService.
	 *
	 * @var AdvisoryBodyService|MockObject
	 */
	private AdvisoryBodyService $advisoryBodyService;

	/**
	 * Mocked IUserSession.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession $userSession;

	/**
	 * Mocked IGroupManager.
	 *
	 * @var IGroupManager|MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * Mocked case read check behind the guard's list filter.
	 *
	 * @var CaseAccessQuestion|MockObject
	 */
	private CaseAccessQuestion $caseAccess;

	/**
	 * Controller under test.
	 *
	 * @var ConsultationController
	 */
	private ConsultationController $controller;

	/**
	 * Advisory body controller under test.
	 *
	 * @var AdvisoryBodyController
	 */
	private AdvisoryBodyController $advisoryBodyController;

	/**
	 * Set up test fixtures.
	 *
	 * The access guard is a real collaborator over mocked dependencies, not a
	 * mock: stubbing it would make the authorization assertions below assert
	 * on the stub rather than on the guard's actual rules.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->consultationService = $this->createMock(ConsultationService::class);
		$this->advisoryBodyService = $this->createMock(AdvisoryBodyService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->caseAccess = $this->createMock(CaseAccessQuestion::class);

		$accessGuard = new ConsultationAccessGuard(
			request: $this->request,
			consultationService: $this->consultationService,
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			caseAccess: $this->caseAccess,
			serviceAccount: $this->createMock(\OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount::class),
		);

		$this->controller = new ConsultationController(
			appName: Application::APP_ID,
			request: $this->request,
			consultationService: $this->consultationService,
			accessGuard: $accessGuard,
		);

		$this->advisoryBodyController = new AdvisoryBodyController(
			appName: Application::APP_ID,
			request: $this->request,
			advisoryBodyService: $this->advisoryBodyService,
			userSession: $this->userSession,
		);

	}//end setUp()

	/**
	 * index returns 401 when user is not authenticated.
	 *
	 * @return void
	 */
	public function testIndexReturns401WhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->index(caseId: 'zaak-uuid');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testIndexReturns401WhenNotAuthenticated()

	/**
	 * index returns the list of consultations for the authenticated user.
	 *
	 * @return void
	 */
	public function testIndexReturnsConsultations(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('user1');
		$this->userSession->method('getUser')->willReturn($user);

		$consultations = [
			['id' => 'c1', 'parentCase' => 'zaak-uuid', 'status' => 'open'],
			['id' => 'c2', 'parentCase' => 'zaak-uuid', 'status' => 'in_handling'],
		];
		$this->consultationService->method('getConsultationsForCase')
			->with(caseId: 'zaak-uuid')
			->willReturn($consultations);
		$this->caseAccess->method('allowsRead')->with(caseId: 'zaak-uuid', user: $user)->willReturn(true);

		$response = $this->controller->index(caseId: 'zaak-uuid');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($consultations, $data['results']);

	}//end testIndexReturnsConsultations()

	/**
	 * index lists none of a case's consultations to a caller who may not read the case.
	 *
	 * @return void
	 */
	public function testIndexListsNoneToACallerWhoMayNotReadTheCase(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('outsider');
		$this->userSession->method('getUser')->willReturn($user);
		$this->consultationService->method('getConsultationsForCase')->willReturn([
			['id' => 'c1', 'parentCase' => 'zaak-uuid', 'status' => 'open'],
		]);
		$this->caseAccess->method('allowsRead')->willReturn(false);

		$response = $this->controller->index(caseId: 'zaak-uuid');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['results' => []], $response->getData());

	}//end testIndexListsNoneToACallerWhoMayNotReadTheCase()

	/**
	 * create returns 401 when user is not authenticated.
	 *
	 * @return void
	 */
	public function testCreateReturns401WhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->create();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testCreateReturns401WhenNotAuthenticated()

	/**
	 * listAdvisoryBodies returns 401 when user is not authenticated.
	 *
	 * @return void
	 */
	public function testListAdvisoryBodiesReturns401WhenNotAuthenticated(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->advisoryBodyController->listAdvisoryBodies();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testListAdvisoryBodiesReturns401WhenNotAuthenticated()

}//end class
