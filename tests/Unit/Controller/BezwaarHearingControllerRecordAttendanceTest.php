<?php

/**
 * BezwaarHearingController::recordAttendance() Unit Tests
 *
 * Covers the endpoint that exposes
 * Bezwaar\HearingService::recordAttendance() — the authentication gate, the
 * entries passthrough, the empty/malformed body path, and RuntimeException
 * mapping to 400 (a late correction without a correctionReason).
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
 * @spec openspec/specs/bezwaar-hearing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\BezwaarHearingController;
use OCA\Dossiq\Service\Objection\HearingService;
use OCA\Dossiq\Service\CaseAccessGuard;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCA\Dossiq\Tests\Support\MakesBezwaarAuditTrail;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for BezwaarHearingController::recordAttendance().
 *
 * @covers \OCA\Dossiq\Controller\BezwaarHearingController
 * @uses \OCA\Dossiq\Service\Archival\ReadsConfiguredRows
 * @uses \OCA\Dossiq\Service\Objection\ObjectionAuditTrail
 * @uses \OCA\Dossiq\Service\Objection\HearingMinutesRecorder
 * @uses \OCA\Dossiq\Service\Objection\HearingSchedulePlanner
 * @uses \OCA\Dossiq\Service\Objection\HearingService
 * @uses \OCA\Dossiq\Service\Hearing\HearingPlan
 * @uses \OCA\Dossiq\Service\Hearing\NewSession
 * @uses \OCA\Dossiq\Service\Hearing\SessionPatch
 * @uses \OCA\Dossiq\Service\Hearing\SessionStore
 * @uses \OCA\Dossiq\Service\Hearing\SessionWrites
 * @uses \OCA\Dossiq\Service\Support\ObjectAuditEvents
 */
final class BezwaarHearingControllerRecordAttendanceTest extends TestCase {
	use MakesBezwaarAuditTrail;


	/**
	 * Inbound request.
	 *
	 * @var IRequest|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IRequest $request;

	/**
	 * Bezwaar hearing domain service.
	 *
	 * @var HearingService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private HearingService $hearingService;

	/**
	 * Current user session.
	 *
	 * @var IUserSession|\PHPUnit\Framework\MockObject\MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The controller under test.
	 *
	 * @var BezwaarHearingController
	 */
	private BezwaarHearingController $controller;

	/**
	 * Per-case authorization guard.
	 *
	 * @var CaseAccessGuard|\PHPUnit\Framework\MockObject\MockObject
	 */
	private CaseAccessGuard $caseAccessGuard;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->hearingService = $this->createMock(HearingService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->caseAccessGuard = $this->createMock(CaseAccessGuard::class);

		// Default: the session resolves to a case the caller handles.
		// The authorization tests below override both halves.
		$this->hearingService->method('getCaseIdForSession')->willReturn('case-1');
		$this->caseAccessGuard->method('hasCaseMutationAccess')->willReturn(true);

		$this->controller = new BezwaarHearingController(
			appName: 'dossiq',
			request: $this->request,
			hearingService: $this->hearingService,
			userSession: $this->userSession,
			caseAccessGuard: $this->caseAccessGuard,
		);
	}//end setUp()

	/**
	 * Build a controller with an explicit guard answer and session resolution.
	 *
	 * @param string|null $resolvedCaseId What the session resolves to.
	 * @param bool $mayMutate Whether the caller handles that case.
	 *
	 * @return BezwaarHearingController The controller under test.
	 */
	private function controllerWith(?string $resolvedCaseId, bool $mayMutate): BezwaarHearingController {
		$hearingService = $this->createMock(HearingService::class);
		$hearingService->method('getCaseIdForSession')->willReturn($resolvedCaseId);
		$hearingService->expects($this->never())->method('recordAttendance');

		$guard = $this->createMock(CaseAccessGuard::class);
		$guard->method('hasCaseMutationAccess')->willReturn($mayMutate);

		return new BezwaarHearingController(
			appName: 'dossiq',
			request: $this->request,
			hearingService: $hearingService,
			userSession: $this->userSession,
			caseAccessGuard: $guard,
		);
	}//end controllerWith()

	/**
	 * An authenticated caller who does not handle the parent bezwaar case
	 * cannot append attendance, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function testCallerWithoutCaseAccessIsRejected(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('mallory');
		$this->userSession->method('getUser')->willReturn($user);

		$response = $this->controllerWith(resolvedCaseId: 'case-1', mayMutate: false)
			->recordAttendance(sessionId: 'session-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testCallerWithoutCaseAccessIsRejected()

	/**
	 * A session that cannot be resolved to a case denies, so the endpoint is
	 * not an existence oracle for hearing-session UUIDs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function testUnresolvableSessionIsRejected(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$this->userSession->method('getUser')->willReturn($user);

		$response = $this->controllerWith(resolvedCaseId: null, mayMutate: true)
			->recordAttendance(sessionId: 'does-not-exist');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testUnresolvableSessionIsRejected()

	/**
	 * Mark the session as authenticated.
	 *
	 * @return void
	 */
	private function authenticate(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler');
		$this->userSession->method('getUser')->willReturn($user);
	}//end authenticate()

	/**
	 * An anonymous caller is rejected before the service is consulted.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsRejectedAndServiceNeverRuns(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->hearingService->expects($this->never())->method('recordAttendance');

		$response = $this->controller->recordAttendance(sessionId: 'sess-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testAnonymousCallerIsRejectedAndServiceNeverRuns()

	/**
	 * The entries reach the service and the updated session is returned.
	 *
	 * @return void
	 */
	public function testAppendsAttendanceEntriesAndReturnsUpdatedSession(): void {
		$this->authenticate();

		$entries = [
			['invitee' => 'bezwaarmaker', 'present' => true],
			['invitee' => 'authorisedRepresentative', 'present' => false],
		];
		$this->request->method('getParam')->with('entries')->willReturn($entries);

		$this->hearingService->expects($this->once())
			->method('recordAttendance')
			->with('sess-1', $entries)
			->willReturn(['id' => 'sess-1', 'attendance' => $entries]);

		$response = $this->controller->recordAttendance(sessionId: 'sess-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['id' => 'sess-1', 'attendance' => $entries], $response->getData());
	}//end testAppendsAttendanceEntriesAndReturnsUpdatedSession()

	/**
	 * A missing or non-array body reaches the service as an empty list, which
	 * the service rejects — the endpoint never invents an entry.
	 *
	 * @return void
	 */
	public function testMalformedBodyBecomesAnEmptyEntryList(): void {
		$this->authenticate();
		$this->request->method('getParam')->with('entries')->willReturn('not-an-array');

		$this->hearingService->expects($this->once())
			->method('recordAttendance')
			->with('sess-1', [])
			->willThrowException(new RuntimeException('At least one attendance entry is required'));

		$response = $this->controller->recordAttendance(sessionId: 'sess-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['error' => 'At least one attendance entry is required'],
			$response->getData()
		);
	}//end testMalformedBodyBecomesAnEmptyEntryList()

	/**
	 * A rejected late correction becomes a 400, not a 500.
	 *
	 * @return void
	 */
	public function testRuntimeExceptionBecomesBadRequest(): void {
		$this->authenticate();
		$this->request->method('getParam')->with('entries')
			->willReturn([['invitee' => 'bezwaarmaker', 'present' => true]]);

		$this->hearingService->method('recordAttendance')
			->willThrowException(new RuntimeException('Hearing session not found'));

		$response = $this->controller->recordAttendance(sessionId: 'nope');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Hearing session not found'], $response->getData());
	}//end testRuntimeExceptionBecomesBadRequest()

	/**
	 * A late correction writes an Awb art. 7:7 row with its reason (REQ-BAT-001).
	 *
	 * Through the controller, on the real HearingService and ObjectionAuditTrail.
	 * The hearing was a day ago, so its one-hour grace window has passed.
	 *
	 * @return void
	 */
	public function testALateCorrectionWritesAnAwb77RowWithItsReason(): void {
		$this->startBezwaarStore();
		$this->store->seed('hearingSession', 'session-1', [
			'case' => 'case-1',
			'scheduledDate' => (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM),
			'attendance' => [],
		]);

		$owningCase = $this->createMock(OwningCaseResolver::class);
		$owningCase->method('resolve')->willReturn('case-1');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('handler-1');
		$this->userSession->method('getUser')->willReturn($user);
		$this->request->method('getParam')->with('entries')->willReturn([
			['invitee' => 'person-1', 'present' => true, 'correctionReason' => 'Aanwezigheid was niet geregistreerd'],
		]);

		$controller = new BezwaarHearingController(
			appName: 'dossiq',
			request: $this->request,
			hearingService: $this->realHearingService(trail: $this->bezwaarAuditTrail(uid: 'handler-1'), owningCase: $owningCase),
			userSession: $this->userSession,
			caseAccessGuard: $this->caseAccessGuard,
		);
		$response = $controller->recordAttendance(sessionId: 'session-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$context = $this->rowContext(uuid: 'session-1', action: 'dossiq.bezwaar.attendance-late-correction');
		$this->assertSame('awb-art-7:7', $context['tag']);
		$this->assertSame(
			['invitee' => 'person-1', 'present' => true, 'correctionReason' => 'Aanwezigheid was niet geregistreerd'],
			$context['payload']
		);
		$this->assertArrayNotHasKey('auditTrail', $this->store->row('hearingSession', 'session-1'));
		$this->assertCount(1, $this->store->row('hearingSession', 'session-1')['attendance']);
	}
}
