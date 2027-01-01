# bezwaar-awb-audit-trail Specification

## Purpose
Where the Awb and AVG entries of a bezwaar procedure are kept. Each entry is a row on OpenRegister's hash-chained audit trail of the record it describes, with its tag, actor, time and payload. The `auditTrail` arrays written before this moved are kept as a frozen record and copied across once.

## Requirements

### Requirement: An Awb entry is a row on OpenRegister's audit trail of the record it describes (REQ-BAT-001)

Every entry the bezwaar procedure records SHALL be written through OpenRegister's
`AuditTrailMapper::createAuditTrailEntry()` against the `ObjectEntity` it describes (a
`hearingSession` or a `bacAdviceRequest`), with action `dossiq.bezwaar.<event>` and context
`{event, tag, actor, at, payload}` in that key order, `tag` omitted for an untagged entry. The actor
SHALL come from the session, never from the caller, and SHALL be `system` without a session. No code
SHALL write the `auditTrail` property of either schema.

#### Scenario: A scheduled hearing is recorded under Awb art. 7:2
@e2e exclude covered in part by tests/Unit/Service/Audit/RecordEntryTrailTest.php::testRecordWritesOneTaggedRowThroughTheMapper and tests/Unit/Service/Objection/BezwaarAuditWriteOrUndoTest.php::testANewRecordWithItsEntryIsKept (phpunit): a scheduled-hearing entry writes one row with action `dossiq.bezwaar.hearing-scheduled`, tag `awb-art-7:2` and the case as payload on the session's own trail. Not asserted: that ObjectionHearingScheduledListener makes the call with the handler's uid, and that the saved hearingSession gets no auditTrail entry of its own
- **GIVEN** a bezwaar that moves to "hearing planned", and a signed-in handler
- **WHEN** `ObjectionHearingScheduledListener` seeds the default hearing
- **THEN** OpenRegister's trail of the new `hearingSession` SHALL hold one row with action `dossiq.bezwaar.hearing-scheduled`
- **AND** its context SHALL carry `tag` `awb-art-7:2`, the handler's uid as `actor`, `at`, and the case, scheduled date and inspection deadline as `payload`
- **AND** the saved `hearingSession` SHALL carry no new `auditTrail` entry

#### Scenario: A late attendance correction is recorded under Awb art. 7:7 with its reason
- **GIVEN** a hearing whose one-hour grace window has passed
- **WHEN** `BezwaarHearingController` records an attendance correction with a reason
- **THEN** the session's trail SHALL hold a `dossiq.bezwaar.attendance-late-correction` row tagged `awb-art-7:7` carrying the invitee, presence and reason

#### Scenario: A refused audio upload is recorded under AVG art. 6
- **GIVEN** minutes with an audio recording and `recordingConsent` not `granted`
- **WHEN** `HearingService::addMinutes()` runs
- **THEN** the upload SHALL be refused
- **AND** the session's trail SHALL hold a `dossiq.bezwaar.audio-upload-denied` row tagged `avg-art-6`

#### Scenario: The actor is never taken from the caller
@e2e exclude covered by tests/Unit/Service/Audit/RecordEntryTrailTest.php::testTheActorComesFromTheSessionNeverThePayload (phpunit)
- **GIVEN** a payload that carries an `actor` key naming another user
- **WHEN** an entry is recorded in a session of user `handler-1`
- **THEN** the row's actor SHALL be `handler-1`

### Requirement: The advice request entries reach the advice request's history screen (REQ-BAT-002)

The entries of a `bacAdviceRequest` SHALL appear in the History sidebar tab of
`BezwaarAdviceRequestDetail`, which reads OpenRegister's trail for that object.

#### Scenario: The history tab shows the committee assignment
- **GIVEN** a bezwaar whose advice is requested, with a default committee configured
- **WHEN** a handler opens the new advice request and its History tab
- **THEN** the tab SHALL list the `dossiq.bezwaar.panel-member-added` entry with its actor and time

### Requirement: No bezwaar act stands without its entry (REQ-BAT-003)

When an entry cannot be written, because OpenRegister is absent, the object cannot be resolved, or
the write throws, the act SHALL NOT be reported as done.

- An act that creates a record (`schedule()`, `waive()`, `assignToCommittee()`) SHALL save the record,
  write the entry, and on a failed entry delete the record it just created and raise an error.
- An act that changes a record (`recordAttendance()`, `addMinutes()`, `transitionAdviceStatus()`)
  SHALL write the entry first and change the record after. When the change then fails, it SHALL
  write a `dossiq.bezwaar.<event>-not-applied` entry and raise an error.
- A refusal (`audio-upload-denied`, `independence-check-failed`) SHALL refuse whether or not its
  entry was written, and SHALL log the full entry at error level when it was not.
- `recordCouncilDeviation()` SHALL report a failed entry to its listener, which SHALL log it at error
  level with the full entry; it SHALL NOT be swallowed silently.

#### Scenario: A hearing whose entry cannot be written is not scheduled
@e2e exclude covered in part by tests/Unit/Service/Objection/BezwaarAuditWriteOrUndoTest.php::testANewRecordWhoseEntryCannotBeWrittenIsDeletedAndTheActRefused (phpunit): when the audit trail cannot write the entry of a new hearingSession, the record is deleted and the act is refused with EntryNotWrittenException. Not asserted through HearingService::schedule() itself
- **GIVEN** OpenRegister's audit trail throws on write
- **WHEN** `HearingService::schedule()` runs
- **THEN** it SHALL raise an error
- **AND** the `hearingSession` it saved SHALL be deleted

#### Scenario: A signed advice is recorded before the status moves
@e2e exclude covered by tests/Unit/Service/Objection/AdvisoryCommitteeServiceTest.php::testASignedAdviceIsRecordedBeforeTheStatusMoves (phpunit)
- **GIVEN** an advice request in deliberation with its advice content complete
- **WHEN** the chair moves it to `advice-issued` and the status write then fails
- **THEN** the trail SHALL hold `dossiq.bezwaar.advice-signed-by-chair` followed by `dossiq.bezwaar.advice-signed-by-chair-not-applied`
- **AND** the service SHALL raise an error

### Requirement: Entries already in the arrays stay as written (REQ-BAT-004)

The `hearingSession.auditTrail` and `bacAdviceRequest.auditTrail` arrays written before the move to
OpenRegister's trail SHALL be kept as written: dossiq SHALL NOT change, append to or delete them, and
SHALL NOT ship a repair step that copies their entries onto OpenRegister's trail again.

#### Scenario: The old arrays stay as written
@e2e exclude covered by tests/Unit/Architecture/BezwaarAuditArraysAreNeverCopiedTest.php (phpunit)
- **GIVEN** a `hearingSession` whose `auditTrail` array holds entries written before the move
- **WHEN** dossiq is upgraded and its repair steps run
- **THEN** the session's `auditTrail` array SHALL be byte-for-byte unchanged
- **AND** no repair step SHALL write a row with `migratedFrom: auditTrail` onto its trail
