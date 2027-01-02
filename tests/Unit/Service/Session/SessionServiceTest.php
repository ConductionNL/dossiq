<?php

/**
 * A case holds the sessions its case type declares.
 *
 * Neutral fixture case type `fixture-session` declares two sessions: a
 * `hearing` with an inspection floor of seven days, invitee roles and a
 * waiver, and a `site-visit` with no minutes requirement and its own status
 * names. The store is a real in-memory register, and every written session is
 * validated against the merged register's real `hearingSession` schema, so a
 * field the schema does not declare or a value it refuses fails here.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Session
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Service\Session\CaseSessionMarks;
use OCA\Dossiq\Service\Session\SessionFollowUps;
use OCA\Dossiq\Service\Session\SessionMeeting;
use OCA\Dossiq\Service\Session\SessionService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\LifecycleRegister;
use OCA\Dossiq\Tests\Support\MakesCaseDateNormaliser;
use OCA\Dossiq\Tests\Support\RealSchemaValidator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Session\SessionService::class)]
#[CoversTrait(\OCA\Dossiq\Service\Support\OpensInTheInitialState::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionDefinition::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionFollowUps::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionMeeting::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\StoredSession::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionDefinitionReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionRecordBuilder::class)]
#[UsesClass(\OCA\Dossiq\Service\Session\SessionRules::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDateNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CaseRegisterReads::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class SessionServiceTest extends TestCase {

	use MakesCaseDateNormaliser;

	/**
	 * The chair, as a role uuid.
	 *
	 * @var string
	 */
	private const CHAIR = '6f0c1d52-7b1a-4e7e-9a59-3c2f2f0b9a11';

	/**
	 * The case.
	 *
	 * @var string
	 */
	private const CASE_ID = '0b7c6a0e-3d0b-4c39-8a0b-6d4f1c2e9b01';

	/**
	 * The fixture sessions, as a case type stores them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const SESSIONS = [
		[
			'key'                 => 'hearing',
			'label'               => 'Hearing',
			'inviteeRoles'        => ['applicant', 'third-party'],
			'inspectionFloorDays' => 7,
			'waivable'            => true,
		],
		[
			'key'                      => 'site-visit',
			'label'                    => 'Site visit',
			'minInvitees'              => 0,
			'minutesRequired'          => false,
			'recordingConsentRequired' => false,
			'attendanceGraceHours'     => 0,
			'statuses'                 => ['planned' => 'uitgenodigd'],
		],
	];

	/**
	 * The register, judging the session's lifecycle as OpenRegister does.
	 *
	 * @var LifecycleRegister
	 */
	private LifecycleRegister $store;

	/**
	 * The real schemas.
	 *
	 * @var RealSchemaValidator
	 */
	private static RealSchemaValidator $schemas;

	/**
	 * The current moment.
	 *
	 * @var DateTimeImmutable
	 */
	private DateTimeImmutable $now;

	/**
	 * The service under test.
	 *
	 * @var SessionService
	 */
	private SessionService $service;

	/**
	 * The settings double.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * The clock double.
	 *
	 * @var ITimeFactory
	 */
	private ITimeFactory $clock;

	/**
	 * Load the merged register once.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		self::$schemas = new RealSchemaValidator();
	}//end setUpBeforeClass()

	/**
	 * Seed the fixture case type and one case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new LifecycleRegister();
		// Recording minutes moves a planned session to executed, which the
		// schema's transitions do not declare; the tests that write a status
		// on create judge the move themselves.
		$this->store->judgesMoves = false;
		$this->store->seed(schema: 'caseType', uuid: 'ct-1', row: ['title' => 'fixture-session', 'sessions' => self::SESSIONS]);
		$this->store->seed(schema: 'caseType', uuid: 'ct-bare', row: ['title' => 'fixture-bare']);
		$this->store->seed(schema: 'case', uuid: self::CASE_ID, row: ['title' => 'Case', 'caseType' => 'ct-1']);
		$this->store->seed(schema: 'case', uuid: 'case-bare', row: ['title' => 'Bare', 'caseType' => ['id' => 'ct-bare']]);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->store);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register'               => 'dossiq',
				'case_schema'            => 'case',
				'case_type_schema'       => 'caseType',
				'hearing_session_schema' => 'hearingSession',
				default                  => '',
			}
		);

		$this->now = new DateTimeImmutable('2026-10-11T09:00:00+00:00');
		$clock     = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturnCallback(fn (): DateTimeImmutable => $this->now);

		$this->settings = $settings;
		$this->clock    = $clock;
		$this->service  = new SessionService(settingsService: $settings, timeFactory: $clock, caseDates: $this->caseDates(zone: 'UTC', clock: $clock));
	}//end setUp()

	/**
	 * A planned session opens as a meeting in the decision app and keeps its id, still fitting the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-planned-session-opens-as-a-meeting-in-the-decision-app-req-css-6
	 */
	public function testAPlannedSessionOpensAsAMeetingAndKeepsItsId(): void {
		$subjects   = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$subjects): void {
				$subjects[] = array_values($event->getSubject());
				$event->answer(meetingId: 'meeting-9', created: true);
			}
		);
		$service = new SessionService(
			settingsService: $this->settings,
			timeFactory: $this->clock,
			caseDates: $this->caseDates(zone: 'UTC', clock: $this->clock),
			followUps: new SessionFollowUps(
				meetings: new SessionMeeting(eventDispatcher: $dispatcher, logger: $this->createMock(LoggerInterface::class))
			)
		);

		$saved = $service->schedule(
			caseId: self::CASE_ID,
			sessionKey: 'hearing',
			scheduledDate: '2026-10-20T10:00:00+00:00',
			chairpersonId: self::CHAIR,
			plan: ['invitees' => [['role' => 'applicant']]]
		);

		$stored = $this->store->row(schema: 'hearingSession', uuid: $saved['id']);
		self::assertSame(expected: [['dossiq', 'hearingSession', $saved['id']]], actual: $subjects);
		self::assertSame(expected: 'meeting-9', actual: $stored['meeting']);
		self::assertSame(expected: 'meeting-9', actual: $saved['meeting']);
		self::assertSame(expected: [], actual: self::$schemas->errors(slug: 'hearingSession', payload: $stored));
	}//end testAPlannedSessionOpensAsAMeetingAndKeepsItsId()

	/**
	 * A planned session is recorded on the case's history, with its declared label and date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	public function testAPlannedSessionIsRecordedOnTheCaseHistory(): void {
		$timeline = $this->createMock(CaseTimelineInterface::class);
		$recorded = [];
		$timeline->method('record')->willReturnCallback(
			static function (string $caseId, string $kind, string $message, array $options = []) use (&$recorded): string {
				$fields = $options['fields'] ?? [];
				$recorded[] = [$caseId, $kind, $fields['act'] ?? null, $fields['sessionKey'] ?? null, $fields['sessionId'] ?? null, $message];
				return 'entry-1';
			}
		);
		$service = new SessionService(
			settingsService: $this->settings,
			timeFactory: $this->clock,
			caseDates: $this->caseDates(zone: 'UTC', clock: $this->clock),
			followUps: new SessionFollowUps(timeline: $timeline)
		);

		$saved = $service->schedule(
			caseId: self::CASE_ID,
			sessionKey: 'hearing',
			scheduledDate: '2026-10-20T10:00:00+00:00',
			chairpersonId: self::CHAIR,
			plan: ['invitees' => [['role' => 'applicant']]]
		);

		self::assertCount(expectedCount: 1, haystack: $recorded);
		self::assertSame(
			expected: [self::CASE_ID, TimelineKindsInterface::SESSION, 'planned', 'hearing', $saved['id']],
			actual: array_slice($recorded[0], 0, 5)
		);
		self::assertStringContainsString(needle: '2026-10-20 10:00', haystack: $recorded[0][5]);
	}//end testAPlannedSessionIsRecordedOnTheCaseHistory()

	/**
	 * Planning a session and recording its minutes each mark the session's case, so its checklist ticks them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-a-session-marks-its-case-req-cmp-ct-05
	 */
	public function testPlanningAndMinutesMarkTheSessionsCase(): void {
		$marks = $this->createMock(CaseSessionMarks::class);
		$marks->expects($this->once())->method('planned')->with(self::CASE_ID, $this->anything())->willReturn(true);
		$marks->expects($this->once())->method('minutesRecorded')->with(self::CASE_ID)->willReturn(true);
		$service = new SessionService(
			settingsService: $this->settings,
			timeFactory: $this->clock,
			caseDates: $this->caseDates(zone: 'UTC', clock: $this->clock),
			followUps: new SessionFollowUps(marks: $marks)
		);

		$id = $service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]])['id'];
		$service->addMinutes(sessionId: $id, payload: ['minutesSummary' => 'Heard']);
	}//end testPlanningAndMinutesMarkTheSessionsCase()

	/**
	 * When the decision app holds no meeting, the session is planned without one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-case-session-with-parties-and-minutes/specs/case-session-with-parties-and-minutes/spec.md#requirement-a-planned-session-opens-as-a-meeting-in-the-decision-app-req-css-6
	 */
	public function testWithoutAMeetingTheSessionIsStillPlanned(): void {
		$service = new SessionService(
			settingsService: $this->settings,
			timeFactory: $this->clock,
			caseDates: $this->caseDates(zone: 'UTC', clock: $this->clock),
			followUps: new SessionFollowUps(
				meetings: new SessionMeeting(
					eventDispatcher: $this->createMock(IEventDispatcher::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);

		$saved = $service->schedule(
			caseId: self::CASE_ID,
			sessionKey: 'hearing',
			scheduledDate: '2026-10-20T10:00:00+00:00',
			chairpersonId: self::CHAIR,
			plan: ['invitees' => [['role' => 'applicant']]]
		);

		$stored = $this->store->row(schema: 'hearingSession', uuid: $saved['id']);
		self::assertSame(expected: 'planned', actual: $stored['status']);
		self::assertArrayNotHasKey(key: 'meeting', array: $stored);
	}//end testWithoutAMeetingTheSessionIsStillPlanned()

	/**
	 * A planned hearing carries its key, its title and the inspection dates, and fits the real schema.
	 *
	 * @return void
	 */
	public function testAPlannedSessionCarriesItsKeyAndFitsTheSchema(): void {
		$saved = $this->service->schedule(
			caseId: self::CASE_ID,
			sessionKey: 'hearing',
			scheduledDate: '2026-10-20T10:00:00+00:00',
			chairpersonId: self::CHAIR,
			plan: ['invitees' => [['role' => 'applicant', 'channel' => 'email']]] + ['location' => 'Room 2']
		);

		$stored = $this->store->row(schema: 'hearingSession', uuid: $saved['id']);
		self::assertSame('hearing', $stored['sessionKey']);
		self::assertSame('Hearing', $stored['title']);
		self::assertSame('planned', $stored['status']);
		self::assertSame('2026-10-13', $stored['inspectionDeadline']);
		self::assertSame('2026-10-11', $stored['inspectionAvailableFrom']);
		self::assertSame('Room 2', $stored['location']);
		self::assertSame($this->now->format(DATE_ATOM), $stored['invitees'][0]['invitedAt']);
		self::assertSame([], self::$schemas->errors(slug: 'hearingSession', payload: $stored));
	}//end testAPlannedSessionCarriesItsKeyAndFitsTheSchema()

	/**
	 * A planned session keeps the recording consent it was planned with, and
	 * reads "not requested" when none was given.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-session-with-parties-and-minutes/spec.md
	 */
	public function testAPlannedSessionKeepsItsRecordingConsent(): void {
		$asked = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]] + ['recordingConsent' => 'granted']);
		$plain = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-21T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]]);

		self::assertSame('granted', $this->store->row(schema: 'hearingSession', uuid: $asked['id'])['recordingConsent']);
		self::assertSame('not_requested', $this->store->row(schema: 'hearingSession', uuid: $plain['id'])['recordingConsent']);
	}//end testAPlannedSessionKeepsItsRecordingConsent()

	/**
	 * A session planned inside the floor, or with a role not declared, is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testABrokenPlanIsRefusedAndNothingIsStored(): void {
		foreach ([
			['2026-10-15T10:00:00+00:00', [['role' => 'applicant']], 'at least 7 days'],
			['2026-10-20T10:00:00+00:00', [['role' => 'neighbour']], 'invites only these roles'],
			['2026-10-20T10:00:00+00:00', [], 'at least 1 invitee'],
		] as [$date, $invitees, $message]) {
			try {
				$this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: $date, chairpersonId: self::CHAIR, plan: ['invitees' => $invitees]);
				self::fail("Accepted: $message");
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString($message, $e->getMessage());
			}
		}

		self::assertSame([], $this->store->all(schema: 'hearingSession'));
	}//end testABrokenPlanIsRefusedAndNothingIsStored()

	/**
	 * A session the case type does not declare is refused.
	 *
	 * @return void
	 */
	public function testAnUndeclaredSessionIsRefused(): void {
		$this->expectExceptionMessage("declares no session 'zitting'");
		$this->service->schedule(caseId: self::CASE_ID, sessionKey: 'zitting', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]]);
	}//end testAnUndeclaredSessionIsRefused()

	/**
	 * Recording the minutes of a planned session follows the session lifecycle:
	 * invited first, then held, as OpenRegister's transitions allow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
	 */
	public function testMinutesOnAPlannedSessionFollowTheLifecycle(): void {
		$id = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]])['id'];
		$this->store->judgesMoves = true;
		$this->store->moves       = [];

		$held = $this->service->addMinutes(sessionId: $id, payload: ['minutesSummary' => 'Heard']);

		self::assertSame('executed', $held['status']);
		self::assertSame(['hearingSession: planned -> uitgenodigd', 'hearingSession: uitgenodigd -> executed'], $this->store->moves);
	}//end testMinutesOnAPlannedSessionFollowTheLifecycle()

	/**
	 * The case type's own status names are written.
	 *
	 * @return void
	 */
	public function testTheCaseTypesStatusNamesAreWritten(): void {
		$this->store->judgesMoves = true;
		$saved = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'site-visit', scheduledDate: '2026-10-11T09:30:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => []]);

		self::assertSame('uitgenodigd', $saved['status']);
		self::assertSame('uitgenodigd', $this->store->row('hearingSession', (string)$saved['id'])['status']);
		self::assertSame(['hearingSession: planned -> uitgenodigd'], $this->store->moves);
		self::assertSame([], self::$schemas->errors(slug: 'hearingSession', payload: $saved));
	}//end testTheCaseTypesStatusNamesAreWritten()

	/**
	 * A waivable session is waived with a reason; a session not declared waivable is refused.
	 *
	 * @return void
	 */
	public function testOnlyAWaivableSessionIsWaived(): void {
		$this->store->judgesMoves = true;
		$saved = $this->service->waive(caseId: self::CASE_ID, sessionKey: 'hearing', chairpersonId: self::CHAIR, reason: 'Applicant does not want to be heard');

		self::assertTrue($saved['hearingWaived']);
		self::assertSame('afgezien', $saved['status']);
		self::assertSame('afgezien', $this->store->row('hearingSession', (string)$saved['id'])['status']);
		self::assertSame(['hearingSession: planned -> afgezien'], $this->store->moves);
		self::assertSame('hearing', $saved['sessionKey']);
		self::assertSame([], self::$schemas->errors(slug: 'hearingSession', payload: $saved));

		$this->expectExceptionMessage('Site visit cannot be waived.');
		$this->service->waive(caseId: self::CASE_ID, sessionKey: 'site-visit', chairpersonId: self::CHAIR, reason: 'No');
	}//end testOnlyAWaivableSessionIsWaived()

	/**
	 * Waiving the hearing is carried onto the case's objection proceedings, with its reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
	 */
	public function testAWaiverIsCarriedOntoTheCasesProceedings(): void {
		$this->store->judgesMoves = true;
		$marks = $this->createMock(CaseSessionMarks::class);
		$marks->expects($this->once())->method('hearingWaived')
			->with(self::CASE_ID, 'Applicant does not want to be heard')
			->willReturn(true);
		$service = new SessionService(
			settingsService: $this->settings,
			timeFactory: $this->clock,
			caseDates: $this->caseDates(zone: 'UTC', clock: $this->clock),
			followUps: new SessionFollowUps(marks: $marks)
		);

		$service->waive(caseId: self::CASE_ID, sessionKey: 'hearing', chairpersonId: self::CHAIR, reason: 'Applicant does not want to be heard');
	}//end testAWaiverIsCarriedOntoTheCasesProceedings()

	/**
	 * A hearing that was already held cannot be waived afterwards.
	 *
	 * @return void
	 */
	public function testAHeldSessionCannotBeWaivedAfterwards(): void {
		$planned = $this->service->schedule(
			caseId: self::CASE_ID,
			sessionKey: 'hearing',
			scheduledDate: '2026-10-20T10:00:00+00:00',
			chairpersonId: self::CHAIR,
			plan: ['invitees' => [['role' => 'applicant']]]
		);
		$id = (string)$planned['id'];
		$this->service->addMinutes(sessionId: $id, payload: ['minutesSummary' => 'Heard']);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Hoorzitting heeft reeds plaatsgevonden');
		$this->service->waive(caseId: self::CASE_ID, sessionKey: 'hearing', chairpersonId: self::CHAIR, reason: 'Too late');
	}//end testAHeldSessionCannotBeWaivedAfterwards()

	/**
	 * Inside the grace window attendance is added; after it, an entry without a reason changes nothing.
	 *
	 * @return void
	 */
	public function testAttendanceClosesAfterTheGraceWindow(): void {
		$saved = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]]);
		$id    = $saved['id'];

		$this->now = new DateTimeImmutable('2026-10-20T10:59:00+00:00');
		$updated   = $this->service->recordAttendance(sessionId: $id, entries: [['invitee' => 'applicant', 'present' => true]]);
		self::assertCount(1, $updated['attendance']);
		self::assertSame('2026-10-20T11:00:00+00:00', $updated['attendanceFrozenAt']);

		$this->now = new DateTimeImmutable('2026-10-20T11:01:00+00:00');
		try {
			$this->service->recordAttendance(sessionId: $id, entries: [['invitee' => 'third-party', 'present' => false]]);
			self::fail('A late entry without a reason was written.');
		} catch (InvalidArgumentException $e) {
			self::assertStringContainsString('correction reason', $e->getMessage());
		}

		self::assertCount(1, $this->store->row(schema: 'hearingSession', uuid: $id)['attendance']);

		$this->service->recordAttendance(sessionId: $id, entries: [['invitee' => 'third-party', 'present' => false, 'correctionReason' => 'Left early']]);
		$stored = $this->store->row(schema: 'hearingSession', uuid: $id);
		self::assertCount(2, $stored['attendance']);
		self::assertSame([], self::$schemas->errors(slug: 'hearingSession', payload: $stored));
	}//end testAttendanceClosesAfterTheGraceWindow()

	/**
	 * A session that requires minutes is not closed without them; a recording needs consent.
	 *
	 * @return void
	 */
	public function testMinutesAndRecordingConsentFollowTheDefinition(): void {
		$id = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]])['id'];

		foreach ([
			[[], 'needs minutes'],
			[['minutesSummary' => 'Heard', 'audioRecording' => 'a1f0c1d5-7b1a-4e7e-9a59-3c2f2f0b9a11'], 'recording consent'],
		] as [$payload, $message]) {
			try {
				$this->service->addMinutes(sessionId: $id, payload: $payload);
				self::fail("Accepted: $message");
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString($message, $e->getMessage());
			}
		}

		self::assertSame('planned', $this->store->row(schema: 'hearingSession', uuid: $id)['status']);

		$closed = $this->service->addMinutes(sessionId: $id, payload: ['minutesSummary' => 'Applicant was heard']);
		self::assertSame('executed', $closed['status']);
		self::assertSame('Applicant was heard', $closed['minutesSummary']);
		self::assertSame([], self::$schemas->errors(slug: 'hearingSession', payload: $this->store->row(schema: 'hearingSession', uuid: $id)));
	}//end testMinutesAndRecordingConsentFollowTheDefinition()

	/**
	 * A stored recording consent denial is not changed by the minutes.
	 *
	 * @return void
	 */
	public function testMinutesKeepAStoredConsentDenial(): void {
		$id = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]])['id'];
		$denied = array_merge($this->store->row(schema: 'hearingSession', uuid: $id), ['recordingConsent' => 'denied']);

		foreach ([
			'grant with audio' => ['minutesSummary' => 'Heard', 'audioRecording' => 'a1f0c1d5-7b1a-4e7e-9a59-3c2f2f0b9a11', 'recordingConsent' => 'granted'],
			'grant without audio' => ['minutesSummary' => 'Heard', 'recordingConsent' => 'granted'],
			'not requested' => ['minutesSummary' => 'Heard', 'recordingConsent' => 'not_requested'],
		] as $case => $payload) {
			$this->store->seed(schema: 'hearingSession', uuid: $id, row: $denied);
			try {
				$this->service->addMinutes(sessionId: $id, payload: $payload);
				self::fail("A stored denial was changed: $case");
			} catch (InvalidArgumentException $e) {
				self::assertStringContainsString('recording consent', $e->getMessage(), $case);
			}

			$stored = $this->store->row(schema: 'hearingSession', uuid: $id);
			self::assertSame('denied', $stored['recordingConsent'], $case);
			self::assertSame('planned', $stored['status'], $case);
			self::assertArrayNotHasKey('audioRecording', $stored, $case);
		}

		$closed = $this->service->addMinutes(sessionId: $id, payload: ['minutesSummary' => 'Heard', 'recordingConsent' => 'denied']);
		self::assertSame('executed', $closed['status']);
		self::assertSame('denied', $closed['recordingConsent']);
	}//end testMinutesKeepAStoredConsentDenial()

	/**
	 * A session that does not require minutes or consent closes without them.
	 *
	 * @return void
	 */
	public function testASessionWithoutAMinutesRequirementClosesBare(): void {
		$id = $this->service->schedule(caseId: self::CASE_ID, sessionKey: 'site-visit', scheduledDate: '2026-10-12T09:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]])['id'];

		$closed = $this->service->addMinutes(sessionId: $id, payload: ['audioRecording' => 'a1f0c1d5-7b1a-4e7e-9a59-3c2f2f0b9a11']);

		self::assertSame('executed', $closed['status']);
		self::assertNull($closed['minutesSummary']);
	}//end testASessionWithoutAMinutesRequirementClosesBare()

	/**
	 * A session stored without a key takes the case type's only session, and is refused when there are several.
	 *
	 * @return void
	 */
	public function testASessionWithoutAKeyNeedsExactlyOneDeclaredSession(): void {
		$this->store->seed(schema: 'hearingSession', uuid: 'legacy', row: ['case' => self::CASE_ID, 'scheduledDate' => '2026-10-20T10:00:00+00:00']);

		$this->expectExceptionMessage('does not declare exactly one');
		$this->service->addMinutes(sessionId: 'legacy', payload: ['minutesSummary' => 'Heard']);
	}//end testASessionWithoutAKeyNeedsExactlyOneDeclaredSession()

	/**
	 * The listing names the declared sessions and the sessions the case holds.
	 *
	 * @return void
	 */
	public function testTheListingNamesDefinitionsAndSessions(): void {
		$this->service->schedule(caseId: self::CASE_ID, sessionKey: 'hearing', scheduledDate: '2026-10-20T10:00:00+00:00', chairpersonId: self::CHAIR, plan: ['invitees' => [['role' => 'applicant']]]);

		$listing = $this->service->sessionsFor(caseId: self::CASE_ID);
		self::assertSame(['hearing', 'site-visit'], array_column($listing['definitions'], 'key'));
		self::assertCount(1, $listing['sessions']);

		self::assertSame([], $this->service->sessionsFor(caseId: 'case-bare')['definitions']);
	}//end testTheListingNamesDefinitionsAndSessions()

	/**
	 * The session schema shows sessions in Calendar on the planned start.
	 *
	 * @return void
	 */
	public function testTheSessionSchemaIsACalendar(): void {
		$calendar = (self::$schemas->schemas['hearingSession']['configuration']['calendarProvider'] ?? []);

		self::assertTrue($calendar['enabled']);
		self::assertSame('scheduledDate', $calendar['dtstart']);
		self::assertArrayHasKey('title', self::$schemas->schemas['hearingSession']['properties']);
		self::assertArrayHasKey('sessionKey', self::$schemas->schemas['hearingSession']['properties']);
	}//end testTheSessionSchemaIsACalendar()
	/**
	 * The case reads refuse with their sentences: no case id, no case, no case type, and a case without one.
	 *
	 * @return void
	 */
	public function testTheCaseReadsRefuseWithTheirSentences(): void {
		$this->store->seed(schema: 'case', uuid: 'case-untyped', row: ['title' => 'No type']);
		$this->store->seed(schema: 'case', uuid: 'case-lost', row: ['title' => 'Lost type', 'caseType' => 'ct-gone']);
		$this->assertSame([], $this->service->sessionsFor('case-untyped')['definitions']);

		foreach (['' => 'Case not found', 'case-none' => 'Case not found', 'case-lost' => 'Case type not found'] as $caseId => $sentence) {
			try {
				$this->service->sessionsFor((string)$caseId);
				$this->fail('refused');
			} catch (\RuntimeException $e) {
				$this->assertSame($sentence, $e->getMessage());
			}
		}
	}//end testTheCaseReadsRefuseWithTheirSentences()
}//end class
