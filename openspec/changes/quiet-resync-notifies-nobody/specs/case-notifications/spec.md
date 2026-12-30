# Delta: case-notifications

## ADDED Requirements

### Requirement: A case written by a quiet flow run tells nobody
A dossiq listener that tells a person something on an OpenRegister object event SHALL do nothing when the event reports `isQuiet()` true. A listener that keeps case data right SHALL run as for any other write.

#### Scenario: A re-imported case is not acknowledged again
- GIVEN a case created by a flow run that suppresses events
- WHEN the acknowledgement listener handles it
- THEN no acknowledgement is queued
- @e2e exclude {listener seam; PHPUnit AcknowledgementOnCreateListenerTest::testAQuietlyWrittenCaseQueuesNoAcknowledgement}

#### Scenario: A replayed status sends no message
- GIVEN a quiet case update that moves its status
- WHEN the message template listener handles it
- THEN no message job is queued
- @e2e exclude {listener seam; PHPUnit MessageTemplateMomentListenerTest::testAQuietStatusChangeQueuesNothing}

#### Scenario: A case a resync closes is not surveyed
- GIVEN a quiet case update that closes the case
- WHEN the satisfaction listener handles it
- THEN nothing is handed off to pipelinq
- @e2e exclude {listener seam; PHPUnit CaseCompletedSatisfactionListenerTest::testAQuietlyClosedCaseHandsNothingOff}

#### Scenario: The stall timer follows, the notice stays silent
- GIVEN a quiet case update that leaves the case stalled
- WHEN the milestone listener handles it
- THEN the timer is synced and nobody is notified
- @e2e exclude {listener seam; PHPUnit MilestoneStallTimerListenersTest::testAQuietSaveSyncsTheTimerAndTellsNobody}

#### Scenario: The regular sync still notifies
- GIVEN a case created by the regular sync
- WHEN it has an assignee
- THEN `caseAssigned` notifies the assignee and the acknowledgement is queued as before
- @e2e exclude {unchanged behaviour; PHPUnit AcknowledgementOnCreateListenerTest::testACreatedCaseQueuesItsAcknowledgement}
