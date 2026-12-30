---
status: done
status-note: Synced 2026-12-04 from the archived change case-session-with-parties-and-minutes; the bezwaar hoorzitting runs on it since dossiq#8059 (checked live with bezwaar-beroep 1.8.0).
---
# case-session-with-parties-and-minutes Specification

## Purpose

A case holds sessions with its parties (a hearing, a zitting, an inspection talk), declared per case type in `caseType.sessions[]`: who may be invited, the inspection floor, whether a party may waive it, the attendance grace window, and whether minutes and recording consent are required. Code is generic; the procedure (Awb 7:2-7:7 for a bezwaar, the hoorgesprek of a complaint) is configuration of the case type. Sessions show in Calendar through the session schema and open as decision-app meetings.

## Requirements

### Requirement: A case type declares the sessions a case holds (REQ-CSS-1)
A case type MUST be able to declare sessions in `sessions[]`. Each session has a
`key` and MAY name a label, the invitee roles, the minimum number of invitees,
the inspection floor in days, whether a party may waive it, whether minutes and
recording consent are required, the attendance grace window in hours, and the
status written when it is planned, waived, executed or cancelled. Absent fields
take the documented defaults. A session that is not well formed, or two with
one key, MUST be refused with a sentence that names the session and the field.

#### Scenario: A key alone gets the defaults
@e2e exclude covered by tests/Unit/Service/Session/SessionDefinitionTest.php::testAKeyAloneGetsTheDefaults (phpunit)
- **GIVEN** a session entry with only `key: talk`
- **WHEN** it is read
- **THEN** its label MUST be `talk`, one invitee MUST be required, the inspection floor MUST be 0 days and minutes MUST be required

#### Scenario: A status for an unknown step is refused
@e2e exclude covered by tests/Unit/Service/Session/SessionDefinitionTest.php::testAStatusForAnUnknownStepNamesTheStep (phpunit): the refusal names the step `archived`; no screen reads a session entry
- **GIVEN** a session entry with `statuses: {archived: gearchiveerd}`
- **WHEN** it is read
- **THEN** it MUST be refused naming the step `archived`

### Requirement: Planning a session keeps the inspection floor and the invitee roles (REQ-CSS-2)
Planning MUST refuse a session the case type does not declare, a start closer
than the inspection floor, fewer invitees than the minimum, and an invitee whose
role is not among the declared roles, and MUST store nothing when it refuses. A
planned session MUST carry its `sessionKey`, its `title` (the label), the
inspection deadline (start minus the floor), the date the file opened for
inspection, each invitee's `invitedAt`, and the declared planned status.

#### Scenario: A hearing inside the floor is refused
@e2e exclude covered by tests/Unit/Service/Session/SessionServiceTest.php::testABrokenPlanIsRefusedAndNothingIsStored (phpunit): planning inside the floor is refused with the floor in days and nothing is stored
- **GIVEN** a session `hearing` with an inspection floor of 7 days
- **WHEN** it is planned 4 days ahead
- **THEN** planning MUST be refused and no session stored

#### Scenario: A planned hearing fits the session schema
@e2e exclude covered by tests/Unit/Service/Session/SessionServiceTest.php::testAPlannedSessionCarriesItsKeyAndFitsTheSchema (phpunit)
- **GIVEN** a session `hearing` planned 9 days ahead with one applicant
- **WHEN** it is stored
- **THEN** it MUST carry `sessionKey: hearing` and the inspection deadline 7 days before the start, and validate against `hearingSession`

### Requirement: Attendance and minutes follow the session definition (REQ-CSS-3)
Attendance entries MUST be added freely until the grace window after the start
has passed; after it, every entry MUST carry a `correctionReason`, and none is
written when one lacks it. Closing a session MUST write the executed status.
When the session requires minutes it MUST be refused without a summary or a
document; when it requires recording consent an audio recording MUST be refused
unless consent is `granted`. A session stored without a `sessionKey` MUST take
the case type's only session, and MUST be refused when the case type declares
none or several.

#### Scenario: A late attendance entry without a reason changes nothing
@e2e exclude Covered by SessionServiceTest with a fixed clock.
- **GIVEN** a session with a grace window of 1 hour, started 61 minutes ago
- **WHEN** an attendance entry without a correction reason is added
- **THEN** it MUST be refused and the stored attendance MUST be unchanged

### Requirement: A party waives only a session declared waivable (REQ-CSS-4)
Waiving MUST need a reason and MUST be refused for a session not declared
`waivable`. A waived session MUST carry `hearingWaived: true`, the reason and
the declared waived status.

#### Scenario: A session that cannot be waived
@e2e exclude covered by tests/Unit/Service/Session/SessionServiceTest.php::testOnlyAWaivableSessionIsWaived (phpunit)
- **GIVEN** a session `site-visit` not declared waivable
- **WHEN** a party waives it
- **THEN** the waiver MUST be refused

### Requirement: Sessions show in Calendar through the session schema (REQ-CSS-5)
The session schema MUST declare `configuration.calendarProvider` with
`dtstart: scheduledDate` and the session `title` as the event title, so
OpenRegister's virtual calendar shows each session under the viewer's own
rights. No dossiq class writes calendar events for a session.

#### Scenario: The session schema is a calendar
@e2e exclude covered by tests/Unit/Service/Session/SessionServiceTest.php::testTheSessionSchemaIsACalendar (phpunit)
- **GIVEN** the merged dossiq register
- **WHEN** the `hearingSession` schema is read
- **THEN** its `calendarProvider` MUST be enabled on `scheduledDate`

### Requirement: A planned session opens as a meeting in the decision app (REQ-CSS-6)
When the decision app is installed, planning a session MUST ask it, through its
typed `MeetingRequestedEvent` (ADR-041, decidiq `meeting-requested-event`), to hold
a meeting whose `subjectRegister`, `subjectSchema` and `subjectId` point at the
session record, carrying the session's title, start, place and video link. The
session MUST keep the meeting's id in `meeting`. Without the decision app, or when
it does not hold the meeting, the session MUST still be planned, without `meeting`.

#### Scenario: A planned hearing is a meeting
@e2e exclude covered by tests/Unit/Service/Session/SessionMeetingTest.php::testTheSessionIsTheMeetingsSubject (phpunit): the decision app's meeting has the session as its subject; the decision app itself is not run here
- **GIVEN** an installed decision app and a case whose case type declares a `hearing`
- **WHEN** a hearing is planned
- **THEN** the decision app holds one meeting with the session as its subject
- **AND** the session carries that meeting's id in `meeting`

#### Scenario: Without the decision app the plan stands
@e2e exclude covered by tests/Unit/Service/Session/SessionMeetingTest.php::testWithoutAMeetingThePlanStands (phpunit)
- **GIVEN** no decision app
- **WHEN** a hearing is planned
- **THEN** the session is stored as planned, without `meeting`
