<?php

/**
 * `GET /api/cases/{caseId}/sessions` answers a reader of the case and
 * `POST` plans a declared session for someone who may change it; both refuse
 * anyone else before the sessions are read or written.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-complaints-are-a-case-type/tasks.md#2.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\CaseSessionController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessGuardInterface;
use OCA\Dossiq\Kernel\Contracts\SessionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-CSS-1 and REQ-CSS-2 behind the case page's Plan a session action.
 *
 * @covers \OCA\Dossiq\Controller\CaseSessionController
 */
class CaseSessionControllerTest extends TestCase {

	/** @var SessionServiceInterface&MockObject */
	private SessionServiceInterface $sessions;

	/** @var CaseAccessGuardInterface&MockObject */
	private CaseAccessGuardInterface $caseAccess;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/** @var array<string, mixed> */
	private array $params = [];

	/**
	 * Doubles for the service, the guard and a signed-in caller 'pieter'.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->sessions   = $this->createMock(originalClassName: SessionServiceInterface::class);
		$this->caseAccess = $this->createMock(originalClassName: CaseAccessGuardInterface::class);
		$this->session    = $this->createMock(originalClassName: IUserSession::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$this->session->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * A reader of the case gets the declared sessions and the ones it holds.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheSessions(): void {
		$answer = ['definitions' => [['key' => 'hoorgesprek', 'label' => 'Hoorgesprek']], 'sessions' => []];
		$this->caseAccess->method('hasCaseReadAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->sessions->expects($this->once())->method('sessionsFor')->with('case-1')->willReturn($answer);

		$response = $this->controller()->index(caseId: ' case-1 ');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: $answer, actual: $response->getData());
	}//end testAReaderGetsTheSessions()

	/**
	 * Someone who may not read the case is refused and nothing is read.
	 *
	 * @return void
	 */
	public function testANonReaderIsRefusedBeforeAnythingIsRead(): void {
		$this->caseAccess->method('hasCaseReadAccess')->willReturn(false);
		$this->sessions->expects($this->never())->method('sessionsFor');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->index(caseId: 'case-1')->getStatus());
	}//end testANonReaderIsRefusedBeforeAnythingIsRead()

	/**
	 * A failing read answers 503 with a sentence.
	 *
	 * @return void
	 */
	public function testAFailingReadAnswersUnavailable(): void {
		$this->caseAccess->method('hasCaseReadAccess')->willReturn(true);
		$this->sessions->method('sessionsFor')->willThrowException(new RuntimeException('down'));

		$response = $this->controller()->index(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The sessions of this case could not be read. Try again later.', actual: $response->getData()['message']);
	}//end testAFailingReadAnswersUnavailable()

	/**
	 * A handler plans a declared session; the caller chairs it and the stored session comes back.
	 *
	 * @return void
	 */
	public function testAHandlerPlansASessionAndChairsIt(): void {
		$this->params = [
			'sessionKey'    => ' hoorgesprek ',
			'scheduledDate' => '2026-12-10T10:00:00+01:00',
			'invitees'      => [['role' => 'Klager', 'name' => 'Sanne de Vries']],
			'payload'       => ['location' => 'Stadhuis, kamer 2'],
		];
		$this->caseAccess->method('hasCaseMutationAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->sessions->expects($this->once())->method('schedule')->with(
			'case-1',
			'hoorgesprek',
			'2026-12-10T10:00:00+01:00',
			'pieter',
			[['role' => 'Klager', 'name' => 'Sanne de Vries']],
			['location' => 'Stadhuis, kamer 2'],
		)->willReturn(['id' => 'session-1', 'status' => 'planned']);

		$response = $this->controller()->create(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'session-1', 'status' => 'planned'], actual: $response->getData());
	}//end testAHandlerPlansASessionAndChairsIt()

	/**
	 * A chairperson named in the body chairs the session.
	 *
	 * @return void
	 */
	public function testANamedChairpersonChairsTheSession(): void {
		$this->params = ['sessionKey' => 'hoorgesprek', 'scheduledDate' => '2026-12-10T10:00:00+01:00', 'chairpersonId' => 'fatma'];
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->sessions->expects($this->once())->method('schedule')
			->with('case-1', 'hoorgesprek', '2026-12-10T10:00:00+01:00', 'fatma', [], [])
			->willReturn(['id' => 'session-1']);

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $this->controller()->create(caseId: 'case-1')->getStatus());
	}//end testANamedChairpersonChairsTheSession()

	/**
	 * Someone who may not change the case is refused and nothing is planned.
	 *
	 * @return void
	 */
	public function testANonHandlerIsRefusedBeforeAnythingIsPlanned(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(false);
		$this->sessions->expects($this->never())->method('schedule');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->create(caseId: 'case-1')->getStatus());
	}//end testANonHandlerIsRefusedBeforeAnythingIsPlanned()

	/**
	 * Without a signed-in user both calls are refused.
	 *
	 * @return void
	 */
	public function testWithoutAUserBothCallsAreRefused(): void {
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->session->method('getUser')->willReturn(null);
		$this->sessions->expects($this->never())->method('sessionsFor');
		$this->sessions->expects($this->never())->method('schedule');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->index(caseId: 'case-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->create(caseId: 'case-1')->getStatus());
	}//end testWithoutAUserBothCallsAreRefused()

	/**
	 * A plan the session's rules refuse answers 400 with the rule's sentence.
	 *
	 * @return void
	 */
	public function testARefusedPlanAnswersItsRule(): void {
		$this->params = ['sessionKey' => 'hoorgesprek', 'scheduledDate' => '2026-11-26T10:00:00+01:00'];
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->sessions->method('schedule')->willThrowException(new InvalidArgumentException('Hoorgesprek needs at least 1 invitee(s).'));

		$response = $this->controller()->create(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'Hoorgesprek needs at least 1 invitee(s).', actual: $response->getData()['message']);
	}//end testARefusedPlanAnswersItsRule()

	/**
	 * Invitees that are not a list are refused before the service is asked.
	 *
	 * @return void
	 */
	public function testInviteesThatAreNotAListAreRefused(): void {
		$this->params = ['sessionKey' => 'hoorgesprek', 'invitees' => 'Klager'];
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->sessions->expects($this->never())->method('schedule');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $this->controller()->create(caseId: 'case-1')->getStatus());
	}//end testInviteesThatAreNotAListAreRefused()

	/**
	 * A register that refuses the write answers 503 with a sentence.
	 *
	 * @return void
	 */
	public function testAFailingWriteAnswersUnavailable(): void {
		$this->params = ['sessionKey' => 'hoorgesprek', 'scheduledDate' => '2026-12-10T10:00:00+01:00'];
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->sessions->method('schedule')->willThrowException(new RuntimeException('down'));

		$response = $this->controller()->create(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The session could not be planned. Try again later.', actual: $response->getData()['message']);
	}//end testAFailingWriteAnswersUnavailable()

	/**
	 * A handler records the minutes of the case's own session.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
	 */
	public function testAHandlerRecordsTheMinutesOfTheCasesSession(): void {
		$this->params = ['minutesSummary' => ' De klager is gehoord. '];
		$this->caseAccess->method('hasCaseMutationAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->sessions->method('sessionsFor')->with('case-1')->willReturn(['definitions' => [], 'sessions' => [['id' => 'session-1']]]);
		$this->sessions->expects($this->once())->method('addMinutes')
			->with('session-1', ['minutesSummary' => 'De klager is gehoord.'])
			->willReturn(['id' => 'session-1', 'status' => 'executed']);

		$response = $this->controller()->minutes(caseId: 'case-1', sessionId: ' session-1 ');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'session-1', 'status' => 'executed'], actual: $response->getData());
	}//end testAHandlerRecordsTheMinutesOfTheCasesSession()

	/**
	 * Minutes for a session of another case, or by someone who may not change the case, write nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
	 */
	public function testMinutesForAnotherCasesSessionOrByANonHandlerWriteNothing(): void {
		$this->sessions->expects($this->never())->method('addMinutes');
		$this->caseAccess->method('hasCaseMutationAccess')->willReturnOnConsecutiveCalls(true, false);
		$this->sessions->method('sessionsFor')->willReturn(['definitions' => [], 'sessions' => [['@self' => ['id' => 'session-9']]]]);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller()->minutes(caseId: 'case-1', sessionId: 'session-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->minutes(caseId: 'case-1', sessionId: 'session-9')->getStatus());
	}//end testMinutesForAnotherCasesSessionOrByANonHandlerWriteNothing()

	/**
	 * Minutes the session's rules refuse answer the rule's sentence.
	 *
	 * @return void
	 */
	public function testRefusedMinutesAnswerTheirRule(): void {
		$this->caseAccess->method('hasCaseMutationAccess')->willReturn(true);
		$this->sessions->method('sessionsFor')->willReturn(['definitions' => [], 'sessions' => [['id' => 'session-1']]]);
		$this->sessions->method('addMinutes')->willThrowException(new InvalidArgumentException('Hoorgesprek needs minutes.'));

		$response = $this->controller()->minutes(caseId: 'case-1', sessionId: 'session-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Hoorgesprek needs minutes.'], actual: $response->getData());
	}//end testRefusedMinutesAnswerTheirRule()

	/**
	 * A handler records the attendance of the case's own session.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	public function testAHandlerRecordsTheAttendanceOfTheCasesSession(): void {
		$entries      = [['invitee' => 'Bezwaarmaker', 'present' => true]];
		$this->params = ['entries' => $entries];
		$this->caseAccess->method('hasCaseMutationAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->sessions->method('sessionsFor')->with('case-1')->willReturn(['definitions' => [], 'sessions' => [['id' => 'session-1']]]);
		$this->sessions->expects($this->once())->method('recordAttendance')
			->with('session-1', $entries)
			->willReturn(['id' => 'session-1', 'attendance' => $entries]);

		$response = $this->controller()->attendance(caseId: 'case-1', sessionId: ' session-1 ');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'session-1', 'attendance' => $entries], actual: $response->getData());
	}//end testAHandlerRecordsTheAttendanceOfTheCasesSession()

	/**
	 * Attendance for another case's session, by a non-handler, or refused by the grace window writes nothing or answers the rule.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	public function testAttendanceIsGuardedAndAnswersItsRule(): void {
		$this->params = ['entries' => [['invitee' => 'Bezwaarmaker', 'present' => false]]];
		$this->caseAccess->method('hasCaseMutationAccess')->willReturnOnConsecutiveCalls(true, false, true);
		$this->sessions->method('sessionsFor')->willReturn(['definitions' => [], 'sessions' => [['@self' => ['id' => 'session-9']]]]);
		$this->sessions->expects($this->once())->method('recordAttendance')
			->willThrowException(new InvalidArgumentException('After the grace window each entry needs a correction reason.'));

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller()->attendance(caseId: 'case-1', sessionId: 'session-1')->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->attendance(caseId: 'case-1', sessionId: 'session-9')->getStatus());
		$late = $this->controller()->attendance(caseId: 'case-1', sessionId: 'session-9');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $late->getStatus());
		$this->assertSame(expected: ['message' => 'After the grace window each entry needs a correction reason.'], actual: $late->getData());
	}//end testAttendanceIsGuardedAndAnswersItsRule()

	/**
	 * A handler records a waiver of a waivable session; the caller records it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	public function testAHandlerRecordsAWaiver(): void {
		$this->params = ['sessionKey' => ' hoorzitting ', 'reason' => ' De bezwaarmaker ziet af van horen. '];
		$this->caseAccess->method('hasCaseMutationAccess')->with('case-1', $this->anything())->willReturn(true);
		$this->sessions->expects($this->once())->method('waive')
			->with('case-1', 'hoorzitting', 'pieter', 'De bezwaarmaker ziet af van horen.', [])
			->willReturn(['id' => 'session-2', 'status' => 'afgezien']);

		$response = $this->controller()->waive(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: ['id' => 'session-2', 'status' => 'afgezien'], actual: $response->getData());
	}//end testAHandlerRecordsAWaiver()

	/**
	 * A waiver the session refuses answers its rule; a non-handler writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	public function testARefusedWaiverAnswersItsRule(): void {
		$this->params = ['sessionKey' => 'hoorgesprek', 'reason' => 'Geen tijd.'];
		$this->caseAccess->method('hasCaseMutationAccess')->willReturnOnConsecutiveCalls(false, true);
		$this->sessions->expects($this->once())->method('waive')
			->willThrowException(new InvalidArgumentException('Hoorgesprek cannot be waived.'));

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller()->waive(caseId: 'case-1')->getStatus());
		$refused = $this->controller()->waive(caseId: 'case-1');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refused->getStatus());
		$this->assertSame(expected: ['message' => 'Hoorgesprek cannot be waived.'], actual: $refused->getData());
	}//end testARefusedWaiverAnswersItsRule()

	/**
	 * The controller over the doubles, its request answering the test's params.
	 *
	 * @return CaseSessionController
	 */
	private function controller(): CaseSessionController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);

		return new CaseSessionController(
			appName: 'dossiq',
			request: $request,
			sessions: $this->sessions,
			userSession: $this->session,
			caseAccess: $this->caseAccess,
		);
	}//end controller()
}//end class
