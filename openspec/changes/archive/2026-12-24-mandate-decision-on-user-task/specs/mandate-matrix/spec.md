## ADDED Requirements

### Requirement: An escalated decision is decided on its user task

An escalated decision SHALL be approved or rejected on the `mandate-decision` user task `CaseMandates::escalate()` opened, and on no other store. Approval SHALL re-ask decidiq whether the approver holds the act and SHALL record the use; rejection SHALL record the reason and no use.

#### Scenario: A holder approves and the use is recorded
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testApprovalByAHolderCompletesTheTask and tests/Unit/Listener/MandateDecisionUseListenerTest.php::testAnApprovedMandateDecisionRecordsTheUse (phpunit)

- GIVEN an open `mandate-decision` task for act M.3.1.3 on a case
- WHEN a user decidiq names as a holder of M.3.1.3 approves it via `POST /api/mandate/escalations/{taskId}/approve`
- THEN the task is completed with outcome `approved`
- AND the use is recorded in decidiq, attributed to the approver

#### Scenario: An approver without the mandate changes nothing
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testAnApproverWithoutTheMandateChangesNothing (phpunit)

- GIVEN an open `mandate-decision` task for act M.3.1.3
- WHEN a user who does not hold M.3.1.3 approves it
- THEN the request is refused with 403 and the task stays open
- AND no use is recorded

#### Scenario: A rejection keeps the reason and records no use
@e2e exclude covered by tests/Unit/Service/Mandate/MandateDecisionsTest.php::testRejectionCompletesWithTheReasonAndRecordsNoUse (phpunit)

- GIVEN an open `mandate-decision` task
- WHEN the holder rejects it with a reason
- THEN the task is completed with outcome `rejected` and the reason as its comment
- AND no use is recorded
