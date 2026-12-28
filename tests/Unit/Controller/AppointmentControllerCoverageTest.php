<?php

/**
 * AppointmentController index() Coverage Tests
 *
 * Pins the list endpoint: an anonymous caller gets 401, a missing caseId 400,
 * a caller the per-case read guard refuses 403 (appointments carry citizen
 * contact details), and a cleared caller the service's appointments for
 * exactly the requested case.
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
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\AppointmentController;
use OCA\Dossiq\Kernel\Contracts\AppointmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Coverage tests for AppointmentController::index().
 */
#[CoversClass(\OCA\Dossiq\Controller\AppointmentController::class)]
class AppointmentControllerCoverageTest extends TestCase {

	/**
	 * The IRequest mock handed to the controller.
	 *
	 * @var IRequest|MockObject
	 */
	private IRequest $request;

	/**
	 * The appointment backend.
	 *
	 * @var AppointmentServiceInterface|MockObject
	 */
	private AppointmentServiceInterface $appointmentService;

	/**
	 * The user session.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The per-case authorization guard.
	 *
	 * @var CaseAccessQuestionInterface|MockObject
	 */
	private CaseAccessQuestionInterface $caseAccessGuard;

	/**
	 * The controller under test.
	 *
	 * @var AppointmentController
	 */
	private AppointmentController $controller;

	/**
	 * Build the controller with all collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(originalClassName: IRequest::class);
		$this->appointmentService = $this->createMock(originalClassName: AppointmentServiceInterface::class);
		$this->userSession = $this->createMock(originalClassName: IUserSession::class);
		$this->caseAccessGuard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);

		$this->controller = new AppointmentController(
			request: $this->request,
			appointmentService: $this->appointmentService,
			userSession: $this->userSession,
			caseAccessGuard: $this->caseAccessGuard,
		);
	}//end setUp()

	/**
	 * Put a user in the session.
	 *
	 * @return IUser|MockObject The session user.
	 */
	private function signIn(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('handler');
		$this->userSession->method('getUser')->willReturn($user);

		return $user;
	}//end signIn()

	/**
	 * Serve the given caseId from the request.
	 *
	 * @param mixed $caseId The caseId param value.
	 *
	 * @return void
	 */
	private function withCaseId(mixed $caseId): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($caseId): mixed {
				if ($key === 'caseId') {
					return $caseId;
				}

				return $default;
			}
		);
	}//end withCaseId()

	/**
	 * Anonymous callers get 401 and the service is never asked.
	 *
	 * @return void
	 */
	public function testIndexRefusesAnonymousCaller(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->appointmentService->expects($this->never())->method('getAppointmentsForCase');

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'Not authenticated'], $response->getData());
	}//end testIndexRefusesAnonymousCaller()

	/**
	 * A missing caseId is a 400 and the guard is never consulted.
	 *
	 * @return void
	 */
	public function testIndexRequiresCaseId(): void {
		$this->signIn();
		$this->withCaseId(null);
		$this->caseAccessGuard->expects($this->never())->method('allowsRead');

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'caseId required'], $response->getData());
	}//end testIndexRequiresCaseId()

	/**
	 * A caller the read guard refuses gets 403 and no appointments.
	 *
	 * @return void
	 */
	public function testIndexRefusesWhenReadGuardDenies(): void {
		$user = $this->signIn();
		$this->withCaseId('case-1');
		$this->caseAccessGuard->expects($this->once())->method('allowsRead')
			->with('case-1', $user)
			->willReturn(false);
		$this->appointmentService->expects($this->never())->method('getAppointmentsForCase');

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['success' => false, 'error' => 'Not authorized'], $response->getData());
	}//end testIndexRefusesWhenReadGuardDenies()

	/**
	 * A cleared caller receives the service's appointments for the requested case.
	 *
	 * @return void
	 */
	public function testIndexReturnsAppointmentsForClearedCaller(): void {
		$user = $this->signIn();
		$this->withCaseId('case-1');
		$this->caseAccessGuard->method('allowsRead')->with('case-1', $user)->willReturn(true);
		$appointments = [['id' => 'apt-1'], ['id' => 'apt-2']];
		$this->appointmentService->expects($this->once())->method('getAppointmentsForCase')
			->with('case-1')
			->willReturn($appointments);

		$response = $this->controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['success' => true, 'appointments' => $appointments], $response->getData());
	}//end testIndexReturnsAppointmentsForClearedCaller()
}//end class
