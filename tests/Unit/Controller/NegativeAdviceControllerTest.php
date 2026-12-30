<?php

/**
 * Unit tests for NegativeAdviceController, behind a REAL ConsultationAccessGuard.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\NegativeAdviceController;
use OCA\Dossiq\Service\Access\CaseAccessQuestion;
use OCA\Dossiq\Service\Consultation\ConsultationAccess;
use OCA\Dossiq\Service\Consultation\ConsultationAccessGuard;
use OCA\Dossiq\Service\Consultation\NegativeAdviceAcknowledgement;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Who may take note of a negative advice, and how refusals answer.
 */
#[CoversClass(NegativeAdviceController::class)]
#[UsesClass(ConsultationAccessGuard::class)]
#[UsesClass(ConsultationAccess::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
final class NegativeAdviceControllerTest extends TestCase {

	/**
	 * The acknowledgement service.
	 *
	 * @var NegativeAdviceAcknowledgement&MockObject
	 */
	private NegativeAdviceAcknowledgement&MockObject $negativeAdvice;

	/**
	 * The consultation service the guard reads.
	 *
	 * @var ConsultationService&MockObject
	 */
	private ConsultationService&MockObject $consultationService;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * The consultation every test reads.
	 *
	 * @var array<string,mixed>
	 */
	private array $consultation = ['id' => 'c-1', 'applicant' => 'anna', 'assignee' => 'bert', 'status' => 'open'];

	/**
	 * Wire the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->negativeAdvice      = $this->createMock(NegativeAdviceAcknowledgement::class);
		$this->consultationService = $this->createMock(ConsultationService::class);
		$this->userSession         = $this->createMock(IUserSession::class);
		$this->groupManager        = $this->createMock(IGroupManager::class);
		$this->groupManager->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$this->consultationService->method('getConsultation')->willReturnCallback(
			fn (string $consultationId): ?array => ($consultationId === 'c-1' ? $this->consultation : null)
		);
	}//end setUp()

	/**
	 * The controller behind a real guard.
	 *
	 * @return NegativeAdviceController
	 */
	private function controller(): NegativeAdviceController {
		$request = $this->createMock(IRequest::class);

		return new NegativeAdviceController(
			appName: 'dossiq',
			request: $request,
			negativeAdvice: $this->negativeAdvice,
			accessGuard: new ConsultationAccessGuard(
				request: $request,
				consultationService: $this->consultationService,
				userSession: $this->userSession,
				groupManager: $this->groupManager,
				caseAccess: $this->createMock(CaseAccessQuestion::class),
				serviceAccount: $this->createMock(BackgroundServiceAccount::class),
			),
		);
	}//end controller()

	/**
	 * Sign a user in, or nobody.
	 *
	 * @param string|null $uid The user, or null.
	 *
	 * @return void
	 */
	private function signIn(?string $uid): void {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->userSession->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Nobody signed in is answered 401 on every route.
	 *
	 * @return void
	 */
	public function testEveryRouteNeedsASignedInUser(): void {
		$this->signIn(null);
		$this->negativeAdvice->expects(self::never())->method('acknowledge');
		$this->negativeAdvice->expects(self::never())->method('pending');
		$controller = $this->controller();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->acknowledge(id: 'c-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->onCase(caseId: 'case-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $controller->acknowledgeOnCase(caseId: 'case-1')->getStatus());
	}//end testEveryRouteNeedsASignedInUser()

	/**
	 * The caller who takes note of a negative advice is the one recorded; a refusal answers 400.
	 *
	 * @return void
	 */
	public function testAcknowledgeNegativeAdviceRecordsTheCaller(): void {
		$this->signIn('anna');
		$this->negativeAdvice->expects(self::once())->method('acknowledge')
			->with(consultationId: 'c-1', userId: 'anna')
			->willReturn(['id' => 'c-1', 'negativeAdviceAcknowledgedBy' => 'anna']);

		$response = $this->controller()->acknowledge(id: 'c-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('anna', $response->getData()['negativeAdviceAcknowledgedBy']);
	}//end testAcknowledgeNegativeAdviceRecordsTheCaller()

	/**
	 * A request with nothing to acknowledge is refused, and a stranger never reaches the service.
	 *
	 * @return void
	 */
	public function testAcknowledgeNegativeAdviceRefusals(): void {
		$this->signIn('carla');
		$this->negativeAdvice->expects(self::never())->method('acknowledge');
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->acknowledge(id: 'c-1')->getStatus());

		$this->setUp();
		$this->signIn('anna');
		$this->negativeAdvice->method('acknowledge')
			->willThrowException(new RuntimeException('No negative advice awaits acknowledgement'));
		$response = $this->controller()->acknowledge(id: 'c-1');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'No negative advice awaits acknowledgement'], $response->getData());
	}//end testAcknowledgeNegativeAdviceRefusals()

	/**
	 * The case page learns which advisory bodies advised against, and from nobody when nothing waits.
	 *
	 * @return void
	 */
	public function testNegativeAdviceOnCaseNamesTheAdvisoryBodies(): void {
		$this->signIn('anna');
		$this->negativeAdvice->method('pending')->with(caseId: 'case-1')->willReturn(
			[
				['id' => 'c-1', 'adviceAuthority' => 'Brandweer'],
				['id' => 'c-9', 'adviceAuthority' => 'Welstand'],
			]
		);

		$response = $this->controller()->onCase(caseId: 'case-1');

		// c-9 is a request the caller may not reach, so its advisory body is not named.
		self::assertSame(['count' => 1, 'advisors' => 'Brandweer'], $response->getData());
	}//end testNegativeAdviceOnCaseNamesTheAdvisoryBodies()

	/**
	 * A signed-in user without access to the request learns nothing about a waiting advice on the case.
	 *
	 * @return void
	 */
	public function testAStrangerLearnsNothingAboutAWaitingAdvice(): void {
		$this->signIn('carla');
		$this->negativeAdvice->method('pending')->willReturn([['id' => 'c-1', 'adviceAuthority' => 'Brandweer']]);
		$this->negativeAdvice->expects(self::never())->method('acknowledge');

		self::assertSame(['count' => 0, 'advisors' => ''], $this->controller()->onCase(caseId: 'case-1')->getData());
		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->acknowledgeOnCase(caseId: 'case-1')->getStatus());
	}//end testAStrangerLearnsNothingAboutAWaitingAdvice()

	/**
	 * Taking note on the case acknowledges every waiting request as the caller; with none waiting it is refused.
	 *
	 * @return void
	 */
	public function testAcknowledgingOnTheCaseTakesNoteOfEveryWaitingRequest(): void {
		$this->signIn('anna');
		$this->negativeAdvice->method('pending')->willReturn(
			[['id' => 'c-1', 'adviceAuthority' => 'Brandweer']]
		);
		$this->negativeAdvice->expects(self::once())->method('acknowledge')
			->with(consultationId: 'c-1', userId: 'anna')
			->willReturn(['id' => 'c-1', 'negativeAdviceAcknowledgedBy' => 'anna']);

		$response = $this->controller()->acknowledgeOnCase(caseId: 'case-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([['id' => 'c-1', 'negativeAdviceAcknowledgedBy' => 'anna']], $response->getData()['results']);

		$this->setUp();
		$this->signIn('anna');
		$this->negativeAdvice->method('pending')->willReturn([]);
		$this->negativeAdvice->expects(self::never())->method('acknowledge');

		self::assertSame(Http::STATUS_BAD_REQUEST, $this->controller()->acknowledgeOnCase(caseId: 'case-1')->getStatus());
	}//end testAcknowledgingOnTheCaseTakesNoteOfEveryWaitingRequest()
}//end class
