<?php

/**
 * CaseSessionController failure-path and malformed-body tests.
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
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseSessionController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SessionServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Store failures, malformed bodies and an empty session id.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseSessionController::class)]
class CaseSessionControllerCoverageTest extends TestCase {

	/**
	 * The session service.
	 *
	 * @var SessionServiceInterface&MockObject
	 */
	private SessionServiceInterface $sessions;

	/**
	 * Wire a service double; a fresh controller per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->sessions = $this->createMock(originalClassName: SessionServiceInterface::class);
	}//end setUp()

	/**
	 * A controller for a handler 'pieter' with the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return CaseSessionController
	 */
	private function controller(array $params = []): CaseSessionController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$access = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$access->method('allowsHandle')->willReturn(true);

		return new CaseSessionController(
			appName: 'dossiq',
			request: $request,
			sessions: $this->sessions,
			userSession: $session,
			caseAccess: $access,
		);
	}//end controller()

	/**
	 * The case holds session 's-1'.
	 *
	 * @return void
	 */
	private function holdsSession(): void {
		$this->sessions->method('sessionsFor')->with('case-1')->willReturn(['sessions' => [['@self' => ['id' => 's-1']]]]);
	}//end holdsSession()

	/**
	 * A failing minutes write answers 503.
	 *
	 * @return void
	 */
	public function testMinutesFailureIsUnavailable(): void {
		$this->holdsSession();
		$this->sessions->expects($this->once())
			->method('addMinutes')
			->with('s-1', ['minutesSummary' => 'Gehoord'])
			->willThrowException(new RuntimeException('down'));

		$response = $this->controller(params: ['minutesSummary' => ' Gehoord '])->minutes(caseId: 'case-1', sessionId: 's-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The minutes could not be recorded. Try again later.', actual: $response->getData()['message']);
	}//end testMinutesFailureIsUnavailable()

	/**
	 * An empty session id is no session of the case: 404 and the store is not read.
	 *
	 * @return void
	 */
	public function testEmptySessionIdIsNotFound(): void {
		$this->sessions->expects($this->never())->method('sessionsFor');
		$this->sessions->expects($this->never())->method('addMinutes');

		$response = $this->controller()->minutes(caseId: 'case-1', sessionId: '  ');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: 'This case holds no such session.', actual: $response->getData()['message']);
	}//end testEmptySessionIdIsNotFound()

	/**
	 * Attendance entries that are not a list answer 400 before anything is read.
	 *
	 * @return void
	 */
	public function testAttendanceEntriesMustBeAList(): void {
		$this->sessions->expects($this->never())->method('recordAttendance');

		$response = $this->controller(params: ['entries' => 'pieter'])->attendance(caseId: 'case-1', sessionId: 's-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'Send the attendance entries as a list.', actual: $response->getData()['message']);
	}//end testAttendanceEntriesMustBeAList()

	/**
	 * A failing attendance write answers 503.
	 *
	 * @return void
	 */
	public function testAttendanceFailureIsUnavailable(): void {
		$this->holdsSession();
		$this->sessions->expects($this->once())
			->method('recordAttendance')
			->with('s-1', [['party' => 'p-1']])
			->willThrowException(new RuntimeException('down'));

		$response = $this->controller(params: ['entries' => ['x' => ['party' => 'p-1']]])->attendance(caseId: 'case-1', sessionId: 's-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The attendance could not be recorded. Try again later.', actual: $response->getData()['message']);
	}//end testAttendanceFailureIsUnavailable()

	/**
	 * A waiver payload that is not an object answers 400 before anything is written.
	 *
	 * @return void
	 */
	public function testWaivePayloadMustBeAnObject(): void {
		$this->sessions->expects($this->never())->method('waive');

		$response = $this->controller(params: ['payload' => 'x'])->waive(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: 'Send the payload as an object.', actual: $response->getData()['message']);
	}//end testWaivePayloadMustBeAnObject()

	/**
	 * A failing waiver write answers 503.
	 *
	 * @return void
	 */
	public function testWaiveFailureIsUnavailable(): void {
		$this->sessions->expects($this->once())
			->method('waive')
			->with('case-1', 'hoorgesprek', 'pieter', 'Afgezien', [])
			->willThrowException(new RuntimeException('down'));

		$response = $this->controller(params: ['sessionKey' => 'hoorgesprek', 'reason' => 'Afgezien'])->waive(caseId: 'case-1');

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(expected: 'The waiver could not be recorded. Try again later.', actual: $response->getData()['message']);
	}//end testWaiveFailureIsUnavailable()
}//end class
