<?php

/**
 * Dossiq session service.
 *
 * Plans, waives, records attendance at and closes the sessions a case holds
 * with its parties. Which sessions a case can hold, who may be invited, how
 * long the file is open for inspection beforehand, whether a party may waive
 * and whether minutes are required are read from the case type's `sessions[]`,
 * so a procedure that needs a hearing declares one instead of shipping a class.
 *
 * Every session is a record in the session schema (`hearing_session_schema`)
 * carrying its `sessionKey`. OpenRegister writes the audit trail of each save
 * and shows sessions in Calendar through the schema's `calendarProvider`.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Session;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\SessionServiceInterface;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\OpensInTheInitialState;
use OCA\Dossiq\Service\Support\CaseRegisterReads;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\AppFramework\Utility\ITimeFactory;
use RuntimeException;
use Throwable;

/**
 * Runs the sessions a case type declares.
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
 */
class SessionService implements SessionServiceInterface {

	use SearchesObjects;
	use OpensInTheInitialState;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Register, schema keys and the object service.
	 * @param ITimeFactory       $timeFactory     The clock.
	 * @param CaseDateNormaliser $caseDates       The one reader of a date.
	 * @param SessionFollowUps|null $followUps    Opens the meeting, records the history and logs a refusal.
	 * @param SessionRecordBuilder $records       Builds the planned and waived session records.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ITimeFactory $timeFactory,
		private readonly CaseDateNormaliser $caseDates,
		private readonly ?SessionFollowUps $followUps = null,
		private readonly SessionRecordBuilder $records = new SessionRecordBuilder(),
	) {
	}//end __construct()

	/**
	 * The sessions a case's case type declares, and the sessions it holds.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{definitions: array<int, array<string, mixed>>, sessions: array<int, array<string, mixed>>} The sessions.
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-case-type-declares-the-sessions-a-case-holds-req-css-1
	 */
	public function sessionsFor(string $caseId): array {
		$objectService = $this->reads()->objectService();
		$register      = $this->settingsService->getConfigValue(key: 'register');
		$definitions   = $this->definitionsFor(location: [$objectService, $register], caseId: $caseId);

		return [
			'definitions' => (new SessionDefinitionReader())->describe(definitions: $definitions),
			'sessions'    => $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $this->reads()->schemaKey(key: 'hearing_session_schema'),
				filters: ['case' => $caseId]
			),
		];
	}//end sessionsFor()

	/**
	 * Plan a session the case type declares.
	 *
	 * @param string                $caseId        The case.
	 * @param string                $sessionKey    The `sessions[]` entry.
	 * @param string                $scheduledDate ISO-8601 start.
	 * @param string                $chairpersonId Who chairs the session.
	 * @param array<string, mixed>  $plan          The `invitees` (each {role, name?, channel?}) and extra fields (location, videoCallUrl, ...).
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws InvalidArgumentException When the session is not declared or the plan breaks its rules.
	 * @throws RuntimeException When the register cannot be reached or refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
	 */
	public function schedule(
		string $caseId,
		string $sessionKey,
		string $scheduledDate,
		string $chairpersonId,
		array $plan,
	): array {
		if (trim($caseId) === '' || trim($chairpersonId) === '') {
			throw new InvalidArgumentException('Name the case and who chairs the session.');
		}

		$write   = $this->plannedWrite(session: ['caseId' => $caseId, 'sessionKey' => $sessionKey, 'chairpersonId' => $chairpersonId], plan: $plan);
		$session = $this->plan(write: $write, scheduledDate: $scheduledDate);
		$this->followUps?->recordPlanned(write: $write, session: $session);

		return $session;
	}//end schedule()

	/**
	 * The write of a session to plan: who chairs it, its invitees and the rest of the plan as payload.
	 *
	 * @param array{caseId: string, sessionKey: string, chairpersonId: string} $session The case, the `sessions[]` entry and the chair.
	 * @param array<string, mixed>                                             $plan    The `invitees` and extra fields.
	 *
	 * @return SessionWrite
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-planning-a-session-keeps-the-inspection-floor-and-the-invitee-roles-req-css-2
	 */
	private function plannedWrite(array $session, array $plan): SessionWrite {
		$invitees = $plan['invitees'] ?? [];
		unset($plan['invitees']);

		$write = $this->sessionWrite(caseId: $session['caseId'], sessionKey: $session['sessionKey']);
		$write->chairpersonId = $session['chairpersonId'];
		$write->payload       = $plan;
		$write->invitees      = [];
		if (is_array($invitees) === true) {
			$write->invitees = $invitees;
		}

		return $write;
	}//end plannedWrite()

	/**
	 * Plan the session at its start, when the plan keeps the inspection floor and the invitee roles.
	 *
	 * @param SessionWrite $write         The session, who chairs it, the payload and the invitees.
	 * @param string       $scheduledDate ISO-8601 start.
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws InvalidArgumentException When the plan breaks its rules.
	 * @throws RuntimeException When the register cannot be reached or refuses the write.
	 */
	private function plan(SessionWrite $write, string $scheduledDate): array {
		$write->scheduled = $this->caseDates->parse(value: $scheduledDate, field: 'scheduledDate');
		$write->now = $this->timeFactory->now();
		$write->definition->rules()->assertInspectionFloor(scheduled: $write->scheduled, now: $write->now);
		$write->definition->rules()->assertInvitees(invitees: $write->invitees);

		return $this->openAsMeeting(write: $write, saved: $this->save(write: $write, record: $this->records->plannedRecord(write: $write)));
	}//end plan()

	/**
	 * Open a planned session as a meeting in the decision app, and keep the meeting's id on it.
	 *
	 * Without the decision app, or when it holds no meeting, the session is
	 * answered as saved: the plan stands either way.
	 *
	 * @param SessionWrite         $write The session that was planned.
	 * @param array<string, mixed> $saved The stored session.
	 *
	 * @return array<string, mixed> The stored session, with `meeting` when one was opened.
	 *
	 * @throws RuntimeException When the register refuses to keep the meeting's id.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-planned-session-opens-as-a-meeting-in-the-decision-app-req-css-6
	 */
	private function openAsMeeting(SessionWrite $write, array $saved): array {
		if ($this->followUps === null) {
			return $saved;
		}

		$schema    = $this->reads()->schemaKey(key: 'hearing_session_schema');
		$meetingId = $this->followUps->openMeeting(session: $saved, location: [$write->register, $schema]);
		$sessionId = (string)($saved['id'] ?? ($saved['@self']['id'] ?? ''));
		if ($meetingId === '' || $sessionId === '') {
			return $saved;
		}

		$session = new StoredSession();
		$session->objectService = $write->objectService;
		$session->register      = $write->register;
		$session->id            = $sessionId;
		$session->current       = $saved;
		$session->definition    = $write->definition;

		return $this->patch(session: $session, changes: ['meeting' => $meetingId]);
	}//end openAsMeeting()

	/**
	 * Record that a party waived a session the case type lets them waive.
	 *
	 * @param string               $caseId        The case.
	 * @param string               $sessionKey    The `sessions[]` entry.
	 * @param string               $chairpersonId Who records the waiver for the session.
	 * @param string               $reason        Why it was waived.
	 * @param array<string, mixed> $payload       Extra fields (invitees, ...).
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws InvalidArgumentException When the session cannot be waived or the reason is empty.
	 * @throws RuntimeException When the register cannot be reached or refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-party-waives-only-a-session-declared-waivable-req-css-4
	 */
	public function waive(
		string $caseId,
		string $sessionKey,
		string $chairpersonId,
		string $reason,
		array $payload = [],
	): array {
		$reason = $this->records->waiverReason(reason: $reason, named: [$caseId, $chairpersonId]);
		$write  = $this->waivableWrite(caseId: $caseId, sessionKey: $sessionKey);
		$write->chairpersonId = $chairpersonId;
		$write->payload = $payload;
		$write->now = $this->timeFactory->now();

		return $this->saveWaived(write: $write, reason: $reason);
	}//end waive()

	/**
	 * Save the waived session, then carry the waiver onto the case's proceedings.
	 *
	 * @param SessionWrite $write  The session being waived.
	 * @param string       $reason Why it is waived.
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws RuntimeException When the register refuses the write.
	 */
	private function saveWaived(SessionWrite $write, string $reason): array {
		$record = $this->records->waivedRecord(write: $write, reason: $reason);
		$saved  = $this->save(write: $write, record: $record);
		$this->followUps?->recordWaived(write: $write, record: $record);

		return $saved;
	}//end saveWaived()

	/**
	 * Where a waivable session of the case is stored, and which declared session it is.
	 *
	 * @param string $caseId     The case uuid.
	 * @param string $sessionKey The declared session's key, or '' for the only one.
	 *
	 * @return SessionWrite
	 *
	 * @throws InvalidArgumentException When the declared session cannot be waived.
	 * @throws RuntimeException When the case or its case type cannot be read.
	 */
	private function waivableWrite(string $caseId, string $sessionKey): SessionWrite {
		$write = $this->sessionWrite(caseId: $caseId, sessionKey: $sessionKey);
		if ($write->definition->waivable === false) {
			throw new InvalidArgumentException("{$write->definition->label} cannot be waived.");
		}

		$this->assertNotHeld(write: $write);

		return $write;
	}//end waivableWrite()

	/**
	 * Refuse a waiver for a session of the case that was already held.
	 *
	 * @param SessionWrite $write The session being waived.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the case already held that session.
	 */
	private function assertNotHeld(SessionWrite $write): void {
		$existing = $this->searchObjectsAsArrays(
			objectService: $write->objectService,
			register: $write->register,
			schema: $this->reads()->schemaKey(key: 'hearing_session_schema'),
			filters: ['case' => $write->caseId, 'sessionKey' => $write->definition->key]
		);
		$held = $write->definition->status(step: 'executed');
		foreach ($existing as $session) {
			if (($session['status'] ?? null) === $held) {
				throw new InvalidArgumentException('Hoorzitting heeft reeds plaatsgevonden');
			}
		}
	}//end assertNotHeld()

	/**
	 * Where a session of the case is stored, and which declared session it is.
	 *
	 * @param string $caseId     The case uuid.
	 * @param string $sessionKey The declared session's key, or '' for the only one.
	 *
	 * @return SessionWrite
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 */
	private function sessionWrite(string $caseId, string $sessionKey): SessionWrite {
		$write = new SessionWrite();
		$write->objectService = $this->reads()->objectService();
		$write->register = $this->settingsService->getConfigValue(key: 'register');
		$write->definition = (new SessionDefinitionReader())->declared(
			definitions: $this->definitionsFor(location: [$write->objectService, $write->register], caseId: $caseId),
			sessionKey: $sessionKey
		);
		$write->caseId = $caseId;

		return $write;
	}//end sessionWrite()

	/**
	 * Add attendance entries to a session.
	 *
	 * Inside the session's grace window entries are added freely; after it,
	 * each entry needs a `correctionReason`, and none is written when one lacks
	 * it.
	 *
	 * @param string                           $sessionId The session.
	 * @param array<int, array<string, mixed>> $entries   Each {invitee, present, arrivalTime?, correctionReason?}.
	 *
	 * @return array<string, mixed> The updated session.
	 *
	 * @throws InvalidArgumentException When there are no entries or a late one has no reason.
	 * @throws RuntimeException When the session cannot be read or written.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	public function recordAttendance(string $sessionId, array $entries): array {
		if ($entries === []) {
			throw new InvalidArgumentException('Give at least one attendance entry.');
		}

		$session = $this->loadSession(sessionId: $sessionId);

		$scheduled = $this->timeFactory->now();
		$stored    = ($session->current['scheduledDate'] ?? '');
		if (is_string($stored) === true && $stored !== '') {
			$scheduled = $this->caseDates->parse(value: $stored, field: 'scheduledDate');
		}

		$freezeAt = $session->definition->rules()->attendanceFreezesAt(scheduled: $scheduled);
		$session->definition->rules()->assertAttendance(entries: $entries, closed: $this->timeFactory->now() > $freezeAt);
		$merged = array_merge((array) ($session->current['attendance'] ?? []), $entries);

		return $this->patch(session: $session, changes: ['attendance' => $merged, 'attendanceFrozenAt' => $freezeAt->format(DATE_ATOM)]);
	}//end recordAttendance()

	/**
	 * Close a session with its minutes.
	 *
	 * When the session requires minutes, a summary or a document must be
	 * given or already stored. When it requires recording consent, an audio
	 * recording is refused unless consent is granted.
	 *
	 * @param string               $sessionId The session.
	 * @param array<string, mixed> $payload   {minutesSummary?, minutesDocument?, audioRecording?, recordingConsent?}.
	 *
	 * @return array<string, mixed> The updated session.
	 *
	 * @throws InvalidArgumentException When minutes are missing, consent is absent, or the payload changes a stored denial.
	 * @throws RuntimeException When the session cannot be read or written.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	public function addMinutes(string $sessionId, array $payload): array {
		$session = $this->loadSession(sessionId: $sessionId);
		$this->assertDenialKept(session: $session, payload: $payload);

		$summary  = $this->field(primary: $payload, fallback: $session->current, key: 'minutesSummary');
		$document = $this->field(primary: $payload, fallback: $session->current, key: 'minutesDocument');
		$session->definition->rules()->assertMinutes(
			summary: $summary,
			document: $document,
			audio: $this->field(primary: $payload, fallback: [], key: 'audioRecording'),
			consent: $this->field(primary: $payload, fallback: $session->current, key: 'recordingConsent')
		);

		// The session lifecycle only holds a session that was invited: a planned one is invited first.
		$invited = $session->definition->statusBeforeHeld(session: $session->current);
		if ($invited !== null) {
			$session->current = $this->patch(session: $session, changes: ['status' => $invited]);
		}

		$changes = [
			'minutesSummary'  => $this->nullIfEmpty(value: $summary),
			'minutesDocument' => $this->nullIfEmpty(value: $document),
			'status'          => $session->definition->status(step: 'executed'),
		];

		$updated = $this->patch(session: $session, changes: $this->withRecordingFields(changes: $changes, payload: $payload));
		$this->followUps?->recordMinutes(session: $updated);

		return $updated;
	}//end addMinutes()

	/**
	 * Refuse a payload that changes a stored recording-consent denial.
	 *
	 * @param StoredSession        $session The stored session and its definition.
	 * @param array<string, mixed> $payload The minutes payload.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the payload changes a stored denial.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	private function assertDenialKept(StoredSession $session, array $payload): void {
		$session->definition->rules()->assertDenialKept(
			stored: (string)($session->current['recordingConsent'] ?? ''),
			asked: (string)($payload['recordingConsent'] ?? 'denied')
		);
	}//end assertDenialKept()

	/**
	 * The changes that close the session with its minutes, with the recording fields the payload names.
	 *
	 * @param array<string, mixed> $changes The minutes and the executed status.
	 * @param array<string, mixed> $payload The minutes payload.
	 *
	 * @return array<string, mixed> The changes.
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-attendance-and-minutes-follow-the-session-definition-req-css-3
	 */
	private function withRecordingFields(array $changes, array $payload): array {
		return array_merge($changes, array_intersect_key($payload, array_flip(['audioRecording', 'recordingConsent'])));
	}//end withRecordingFields()

	/**
	 * The session, its register context and its definition.
	 *
	 * A session without a `sessionKey` (stored before sessions were declared)
	 * takes the case type's only session; with several declared it is refused,
	 * because which rules apply cannot be told.
	 *
	 * @param string $sessionId The session.
	 *
	 * @return StoredSession The session, where it is stored and its definition.
	 *
	 * @throws InvalidArgumentException When the session's definition cannot be told.
	 * @throws RuntimeException When the session or its case cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function loadSession(string $sessionId): StoredSession {
		$session = new StoredSession();
		$session->objectService = $this->reads()->objectService();
		$session->register      = $this->settingsService->getConfigValue(key: 'register');
		$session->id            = $sessionId;
		$schema  = $this->reads()->schemaKey(key: 'hearing_session_schema');
		$current = $this->findObjectAsArray(objectService: $session->objectService, register: $session->register, schema: $schema, id: $sessionId);
		if ($current === null) {
			throw new RuntimeException('Session not found');
		}

		$session->current    = $current;
		$session->definition = $this->definitionOf(session: $session);
		return $session;
	}//end loadSession()

	/**
	 * The definition the session runs under: its `sessionKey`, else the case type's only session.
	 *
	 * @param StoredSession $session The stored session.
	 *
	 * @return SessionDefinition The definition.
	 *
	 * @throws InvalidArgumentException When the session's definition cannot be told.
	 * @throws RuntimeException When the session's case cannot be read.
	 */
	private function definitionOf(StoredSession $session): SessionDefinition {
		$definitions = $this->definitionsFor(
			location: [$session->objectService, $session->register],
			caseId: $this->reads()->uuidOf(value: ($session->current['case'] ?? ''))
		);

		$key = ($session->current['sessionKey'] ?? '');
		if (is_string($key) === true && $key !== '') {
			return (new SessionDefinitionReader())->declared(definitions: $definitions, sessionKey: $key);
		}

		if (count($definitions) !== 1) {
			throw new InvalidArgumentException('This session names no session of its case type, and the case type does not declare exactly one.');
		}

		return reset($definitions);
	}//end definitionOf()

	/**
	 * The sessions declared by the case type of a case.
	 *
	 * @param array{0: object, 1: string} $location The object service and the register.
	 * @param string                      $caseId   The case uuid.
	 *
	 * @return array<string, SessionDefinition> The sessions, keyed by key.
	 *
	 * @throws RuntimeException When the case or its case type cannot be read.
	 */
	private function definitionsFor(array $location, string $caseId): array {
		if ($caseId === '') {
			throw new RuntimeException('Case not found');
		}

		$caseType = $this->reads()->caseTypeOf(location: $location, caseId: $caseId);
		if ($caseType === null) {
			return [];
		}

		return (new SessionDefinitionReader())->allOf(caseType: $caseType);
	}//end definitionsFor()

	/**
	 * The case and schema reads this service starts from.
	 *
	 * @return CaseRegisterReads
	 */
	private function reads(): CaseRegisterReads {
		return new CaseRegisterReads(settingsService: $this->settingsService);
	}//end reads()

	/**
	 * Save a new session.
	 *
	 * It opens in the schema's initial status, and moves to the status the
	 * record names through the schema's declared transitions.
	 *
	 * @param SessionWrite         $write  The object service and register to write through.
	 * @param array<string, mixed> $record The session.
	 *
	 * @return array<string, mixed> The stored session.
	 *
	 * @throws RuntimeException When the register refuses the write.
	 */
	private function save(SessionWrite $write, array $record): array {
		try {
			$schema = $this->reads()->schemaKey(key: 'hearing_session_schema');
			return $this->createThenMove(
				objectService: $write->objectService,
				write: ['register' => $write->register, 'schema' => $schema, 'object' => $record, 'field' => 'status']
			);
		} catch (Throwable $e) {
			$this->followUps?->saveRefused(caseId: $write->caseId, error: $e);
			throw new RuntimeException('The session could not be saved: ' . $e->getMessage(), 0, $e);
		}
	}//end save()

	/**
	 * Change fields of a stored session.
	 *
	 * @param StoredSession        $session The stored session and where it is stored.
	 * @param array<string, mixed> $changes The fields to change.
	 *
	 * @return array<string, mixed> The updated session.
	 *
	 * @throws RuntimeException When the register refuses the write.
	 */
	private function patch(StoredSession $session, array $changes): array {
		try {
			return ($this->patchObjectAsArray(
				objectService: $session->objectService,
				register: $session->register,
				schema: $this->reads()->schemaKey(key: 'hearing_session_schema'),
				id: $session->id,
				changes: $changes
			) ?? array_merge($session->current, $changes));
		} catch (Throwable $e) {
			throw new RuntimeException('The session could not be updated: ' . $e->getMessage(), 0, $e);
		}
	}//end patch()

	/**
	 * A string, or null when it is empty.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null The value, or null.
	 */
	private function nullIfEmpty(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullIfEmpty()

	/**
	 * A trimmed string field from the payload, else from the stored record.
	 *
	 * @param array<string, mixed> $primary  The payload.
	 * @param array<string, mixed> $fallback The stored record.
	 * @param string               $key      The field.
	 *
	 * @return string The value, or ''.
	 */
	private function field(array $primary, array $fallback, string $key): string {
		$value = ($primary[$key] ?? ($fallback[$key] ?? ''));
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end field()

}//end class
