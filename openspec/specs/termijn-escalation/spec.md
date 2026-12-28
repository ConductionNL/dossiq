---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# termijn-escalation Specification

## Purpose
Runs a daily termijn-scan that sends escalating notifications as deadlines approach at the 14-, 7-, and 2-day thresholds, widening the audience from handler to teamleader to afdelingsmanager. It marks passed deadlines as overschreden and detects expired hersteltermijnen, advising the handler on the AWB 4:5 next step without auto-continuing the termijn.
## Requirements
### Requirement: Pro-actieve notificaties bij naderende deadlines (REQ-TERM-004)

The system SHALL run a daily termijn-scan that issues escalating alerts at 14-day, 7-day, and 2-day thresholds and SHALL mark overdue instances as overschreden.

#### Scenario: 14-day handler alert
@e2e exclude covered in part by tests/Unit/Service/DeadlineEscalationServiceTest.php::testEachRungWidensTheAudienceAndRaisesTheUrgency and ::testARungAlreadySentIsNotSentAgainButTheNextOneIs and ::testANotificationLogsRecordsAndTellsInOrder (phpunit): the 14-day rung goes to the handler with the case and the deadline date, and a rung already sent is not sent again; the daily scan that finds the instance and the e-mail channel are not tested here

- **GIVEN** a `TermijnInstance` has `einddatumActueel` over 13 days away
- **WHEN** the daily termijn-scan runs
- **THEN** the handler SHALL receive a notification via Nextcloud and e-mail naming the case and deadline date
- **AND** the same threshold SHALL NOT re-notify on a subsequent run for the same instance

#### Scenario: 7-day and 2-day escalation
@e2e exclude covered in part by tests/Unit/Service/DeadlineEscalationServiceTest.php::testEachRungWidensTheAudienceAndRaisesTheUrgency (phpunit): the 7-day rung goes to the handler and teamleader with medium urgency, the 2-day rung adds the manager at high urgency; the daily scan that picks the rung is not tested here

- **GIVEN** a `TermijnInstance` has `einddatumActueel` 6 days away
- **WHEN** the daily scan runs
- **THEN** the handler AND teamleader SHALL be notified with elevated priority
- **AND** at the 2-day threshold the handler, teamleader, AND afdelingsmanager SHALL receive a RED-FLAG notification

#### Scenario: Overschrijding detection and status update
@e2e exclude covered in part by tests/Unit/Service/DeadlineMonitoringEndToEndTest.php::testScenario4OverschrijdingAndDwangsom (phpunit): an instance past its end date is flipped to the exceeded status (the value the spec calls overschreden); the recorded event of that type and the notification to the users with access to the case are not asserted here

- **GIVEN** a `TermijnInstance`'s `einddatumActueel` has passed
- **WHEN** the scan runs on the next day
- **THEN** `status` SHALL be set to `overschreden`
- **AND** a `TermijnGebeurtenis` of type `overschreden` SHALL be recorded
- **AND** all users with access to the case SHALL receive an overschrijding notification

### Requirement: Pause-expiry alert on non-response (REQ-TERM-002-B)

The system SHALL detect an expired hersteltermijn during the daily scan and SHALL advise the handler per AWB 4:5.

#### Scenario: Pause expires without aanvulling

- **GIVEN** a pauze was registered with a pause-deadline that has now passed without an aanvulling
- **WHEN** the daily scan runs
- **THEN** a `TermijnGebeurtenis` of type `pauze-verlopen` SHALL be recorded
- **AND** the handler SHALL receive a pro-active notification advising the AWB 4:5 next step
- **AND** automatic termijn-continuation SHALL be blocked until the handler decides

