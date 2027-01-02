<?php

/**
 * Dossiq CaseSessionController.
 *
 * `GET /api/cases/{caseId}/sessions`: the sessions the case's case type
 * declares (`caseType.sessions[]`) and the sessions the case holds.
 * `POST /api/cases/{caseId}/sessions`: plan one of the declared sessions,
 * keeping its inspection floor and invitee roles. The case page's Plan a
 * session action reads the first and posts the second, whatever the case
 * type calls its session (a hearing, a meeting with the parties, ...).
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-complaints-are-a-case-type/tasks.md#2.3
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\SessionServiceInterface;
use OCA\Dossiq\Service\Session\SessionPlan;
use OCA\Dossiq\Service\Session\SessionWaiver;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;

/**
 * The declared sessions of a case: read them, plan or waive one, and record its attendance and minutes.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
 */
class CaseSessionController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                   $appName     The app name.
	 * @param IRequest                 $request     The request.
	 * @param SessionServiceInterface  $sessions    Reads and plans the sessions.
	 * @param IUserSession             $userSession The user session.
	 * @param CaseAccessQuestionInterface $caseAccess  Per-case authorization guard.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly SessionServiceInterface $sessions,
		private readonly IUserSession $userSession,
		private readonly CaseAccessQuestionInterface $caseAccess,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The sessions the case's case type declares and the sessions the case holds.
	 *
	 * A case the user may not read answers 403 before anything is read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
	 */
	#[NoAdminRequired]
	public function index(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user   = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsRead(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not read this case.'], Http::STATUS_FORBIDDEN);
		}

		try {
			return new JSONResponse($this->sessions->sessionsFor(caseId: $caseId));
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The sessions of this case could not be read. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end index()

	/**
	 * Plan a session the case type declares, chaired by the caller unless the body names someone.
	 *
	 * A case the user may not change answers 403 before anything is written. A
	 * plan the session's rules refuse (not declared, inside the inspection
	 * floor, an invitee role it does not invite) answers 400 with the rule's
	 * sentence.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
	 */
	#[NoAdminRequired]
	public function create(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user   = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		$invitees = $this->request->getParam('invitees', []);
		$payload  = $this->request->getParam('payload', []);
		if (is_array($invitees) === false || is_array($payload) === false) {
			return new JSONResponse(['message' => 'Send the invitees as a list and the payload as an object.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$session = $this->sessions->schedule(
				new SessionPlan(
					caseId: $caseId,
					sessionKey: trim((string)$this->request->getParam('sessionKey', '')),
					scheduledDate: trim((string)$this->request->getParam('scheduledDate', '')),
					chairpersonId: $this->chairpersonOf(user: $user),
					plan: ['invitees' => array_values($invitees)] + $payload,
				)
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The session could not be planned. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($session, Http::STATUS_CREATED);
	}//end create()

	/**
	 * Record the minutes of one of the case's sessions (board DqComplaints, "Verslag vastleggen").
	 *
	 * A case the user may not change answers 403, and a session that is not
	 * this case's answers 404, before anything is written. Minutes the
	 * session's rules refuse answer 400 with the rule's sentence. The case is
	 * marked so its checklist ticks the step (CaseSessionMarks).
	 *
	 * @param string $caseId    The case UUID.
	 * @param string $sessionId The session UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
	 */
	#[NoAdminRequired]
	public function minutes(string $caseId, string $sessionId): JSONResponse {
		$caseId    = trim($caseId);
		$sessionId = trim($sessionId);
		$user      = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		$payload = ['minutesSummary' => trim((string)$this->request->getParam('minutesSummary', ''))];

		return $this->changeSession(
			target: ['caseId' => $caseId, 'sessionId' => $sessionId],
			write: fn (): array => $this->sessions->addMinutes(sessionId: $sessionId, payload: $payload),
			failure: 'The minutes could not be recorded. Try again later.'
		);
	}//end minutes()

	/**
	 * Add attendance entries to one of the case's sessions.
	 *
	 * A case the user may not change answers 403, and a session that is not
	 * this case's answers 404, before anything is written. Inside the
	 * session's grace window entries are added freely; after it each entry
	 * needs a `correctionReason`, else 400 with the rule's sentence.
	 *
	 * @param string $caseId    The case UUID.
	 * @param string $sessionId The session UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	#[NoAdminRequired]
	public function attendance(string $caseId, string $sessionId): JSONResponse {
		$caseId    = trim($caseId);
		$sessionId = trim($sessionId);
		$user      = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		$entries = $this->request->getParam('entries', []);
		if (is_array($entries) === false) {
			return new JSONResponse(['message' => 'Send the attendance entries as a list.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->changeSession(
			target: ['caseId' => $caseId, 'sessionId' => $sessionId],
			write: fn (): array => $this->sessions->recordAttendance(sessionId: $sessionId, entries: array_values($entries)),
			failure: 'The attendance could not be recorded. Try again later.'
		);
	}//end attendance()

	/**
	 * Record that a party waived a session the case type declares waivable.
	 *
	 * A case the user may not change answers 403 before anything is written.
	 * A session that is not waivable, or a waiver without a reason, answers
	 * 400 with the rule's sentence.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	#[NoAdminRequired]
	public function waive(string $caseId): JSONResponse {
		$caseId = trim($caseId);
		$user   = $this->userSession->getUser();
		if ($user === null || $this->caseAccess->allowsHandle(caseId: $caseId, user: $user) === false) {
			return new JSONResponse(['message' => 'You may not change this case.'], Http::STATUS_FORBIDDEN);
		}

		$payload = $this->request->getParam('payload', []);
		if (is_array($payload) === false) {
			return new JSONResponse(['message' => 'Send the payload as an object.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$session = $this->sessions->waive(
				new SessionWaiver(
					caseId: $caseId,
					sessionKey: trim((string)$this->request->getParam('sessionKey', '')),
					chairpersonId: $this->chairpersonOf(user: $user),
					reason: trim((string)$this->request->getParam('reason', '')),
					payload: $payload,
				)
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The waiver could not be recorded. Try again later.'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($session, Http::STATUS_CREATED);
	}//end waive()

	/**
	 * Run a write on one of the case's sessions and answer with the updated session.
	 *
	 * A session that is not this case's answers 404 before anything is written, a rule the
	 * write refuses answers 400 with the rule's sentence, and any other failure answers 503.
	 *
	 * @param array{caseId: string, sessionId: string} $target  The case and the session to write to.
	 * @param callable                                 $write   Performs the write and returns the updated session.
	 * @param string                                   $failure The sentence for an unexpected failure.
	 *
	 * @return JSONResponse The updated session, or the refusal.
	 */
	private function changeSession(array $target, callable $write, string $failure): JSONResponse {
		try {
			if ($this->isSessionOf(caseId: $target['caseId'], sessionId: $target['sessionId']) === false) {
				return new JSONResponse(['message' => 'This case holds no such session.'], Http::STATUS_NOT_FOUND);
			}

			$session = $write();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable) {
			return new JSONResponse(['message' => $failure], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($session);
	}//end changeSession()

	/**
	 * Whether the case holds the session.
	 *
	 * @param string $caseId    The case UUID.
	 * @param string $sessionId The session UUID.
	 *
	 * @return bool
	 */
	private function isSessionOf(string $caseId, string $sessionId): bool {
		if ($sessionId === '') {
			return false;
		}

		foreach (($this->sessions->sessionsFor(caseId: $caseId)['sessions'] ?? []) as $session) {
			$id = (string)($session['id'] ?? ($session['@self']['id'] ?? ''));
			if ($id === $sessionId) {
				return true;
			}
		}

		return false;
	}//end isSessionOf()

	/**
	 * Who chairs the session: the one the body names, else the caller.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return string The chairperson's id.
	 */
	private function chairpersonOf(IUser $user): string {
		$named = trim((string)$this->request->getParam('chairpersonId', ''));
		if ($named !== '') {
			return $named;
		}

		return $user->getUID();
	}//end chairpersonOf()
}//end class
