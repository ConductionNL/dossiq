# reassignment-bulk-action Specification

## Purpose
Reassigning cases becomes an act on the cases a user is looking at, rather than
a settings screen that first asks which handler to empty.

## Requirements

### Requirement: REQ-RBA-001 A selection is reassigned as one act

The system SHALL reassign an explicitly named set of cases to one receiving
handler, and SHALL report the outcome per case.

The rows SHALL share one batch identifier, so a selection remains recoverable
as a single act.

#### Scenario: The selected cases move

@e2e exclude partly covered by tests/Unit/BulkAction/ReassignCasesActionTest.php::testACommittedReassignmentReachesTheWriter (phpunit: a committed step hands the case, the trimmed receiver, the actor and the job's batch id to the writer and is applied). The "two requested, two succeeded" summary is OpenRegister's bulk job, tested in openregister.

- **GIVEN** two cases and a receiving handler
- **WHEN** the selection is reassigned
- **THEN** both cases MUST carry the new assignee, and the summary MUST report
  two requested and two succeeded

#### Scenario: One failure does not abort the rest

@e2e exclude partly covered by tests/Unit/BulkAction/ReassignCasesActionTest.php::testWriterFailuresAreFailed (phpunit: a case whose write fails is reported as failed for that case and nothing is raised). That the job goes on to the next case is OpenRegister's bulk job, tested in openregister.

- **GIVEN** a selection whose first case cannot be written
- **THEN** the remaining cases MUST still be attempted, and the failure MUST be
  reported for that case rather than raised

### Requirement: REQ-RBA-002 The audit records each case's own previous assignee

The system SHALL record `reassignedFrom` from the case's OWN assignee at the
time of the move.

A hand-picked selection may hold rows belonging to different handlers. A
batch-level value is truthful only when they all came from the same one, so
recording it would name the wrong person on every other row.

#### Scenario: A mixed selection records mixed origins
@e2e exclude covered by tests/Unit/Service/Support/CaseAssigneeWriterTest.php::testAMixedSelectionRecordsEachCasesOwnOrigin (phpunit)

- **GIVEN** one case assigned to `jan` and one to `klaas`, both moved to `piet`
- **THEN** the first case's audit entry MUST name `jan` and the second's `klaas`

#### Scenario: A case already assigned to the receiver is left alone

@e2e exclude covered by tests/Unit/BulkAction/CaseBulkActionsTest.php::testACaseAlreadyHeldByTheReceiverIsSkipped (phpunit)

- **GIVEN** a case whose assignee is already the receiving handler
- **THEN** it MUST be reported as skipped (`already_assigned`), not as failed,
  and MUST NOT be rewritten, because an audit entry saying it moved from
  somebody to themselves is not true

### Requirement: REQ-RBA-003 The action refuses what it cannot honour

The `dossiq:reassign-cases` bulk action SHALL refuse a job that names no
receiving handler or gives no written reason, before any case is touched. The
dedicated endpoint that used to answer 400 and 500 is gone: the selection and
its outcome are carried by OpenRegister's bulk job.

#### Scenario: A reassignment needs a receiver and a reason

- **GIVEN** parameters without `toUser`, or without `reason`
- **THEN** validating them MUST raise an invalid-argument error naming the missing field

@e2e exclude covered by tests/Unit/BulkAction/ReassignCasesActionTest.php::testAReassignmentNeedsAReceiver and tests/Unit/BulkAction/CaseBulkActionsTest.php::testARedistributionWithoutAWrittenReasonIsRefused (phpunit)

#### Scenario: An unexpected failure is reported for that case

- **GIVEN** the writer raises an unexpected error for a case
- **THEN** the step MUST be reported as failed with the error message, and MUST NOT be reported as applied

@e2e exclude covered by tests/Unit/BulkAction/ReassignCasesActionTest.php::testWriterFailuresAreFailed (phpunit)

### Requirement: REQ-RBA-004 Reassignment is reachable from the cases

The Cases index SHALL declare a `reassign` bulk action, and the admin page
whose only job was to reach the same operation SHALL be retired from the
navigation.

The page remains routable for deep links and e2e specs.

#### Scenario: The bulk action is declared

@e2e exclude the declaration is covered by tests/Unit/Controller/ReassignBulkActionDeclarationTest.php::testTheCasesPageDeclaresTheReassignBulkAction (phpunit); the dialog it opens is a Playwright matter that needs a running stack.

- **GIVEN** the Cases page
- **THEN** its config MUST declare a bulk action whose handler opens the
  reassignment dialog with the live selection
