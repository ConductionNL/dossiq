# case-bulk-status-transition Specification

## Purpose
Move many cases to a new status at once. Each move goes through the engine, a preview comes first, and the board selects per column.

## Requirements

### Requirement: Bulk transitions go through the engine

Bulk execution SHALL call `StatusTransitionService::execute()` once per case — evaluating guards and dispatching side effects per case — and SHALL NOT write status by any other path. A request SHALL be rejected with 400 when it contains more than 100 case ids, zero case ids, or no transition id.

#### Scenario: Guards evaluated per case
@e2e exclude covered in part by tests/Unit/BulkAction/TransitionCasesActionTest.php::testARehearsedTransitionWhoseGuardsPassIsApplied and ::testAGuardFailureWithoutAMessageIsRefusedWithTheGenericRule (a member whose guards pass is applied, one a guard refuses is refused with a reason); the job reports counts per outcome, not the 2 succeeded, 1 failed summary this scenario words (phpunit)

- **GIVEN** three cases where one is missing a required document for the transition
- **WHEN** bulk execute runs with that transition
- **THEN** two cases transition (side effects fire for each) and the third fails with its guard reasons
- **AND** the response reports per-case outcomes and summary counts (2 succeeded, 1 failed)


#### Scenario: Oversized request rejected

- **WHEN** bulk execute is called with 101 case ids
- **THEN** the response is 400 and no case is transitioned

@e2e exclude PHPUnit-covered input validation; no browser surface.

### Requirement: Preview before execute

`POST /api/cases/bulk-transition/preview` SHALL return, per case, whether the transition is available and whether its guards currently pass (with failure reasons), performing no writes.

#### Scenario: Preview reports blockers without writing
@e2e exclude covered by tests/Unit/BulkAction/TransitionCasesActionTest.php::testAPreviewNamesTheBlockedCaseAndWritesNothing (phpunit)

- **GIVEN** a selection where one case would fail a role guard
- **WHEN** preview runs
- **THEN** the response marks that case as blocked with the guard's reason and the others as ready
- **AND** no case status changes


### Requirement: Column-scoped selection on the workflow board

The workflow board SHALL offer a selection mode where cases can be multi-selected within a single column; selecting a case in a different column SHALL clear the previous selection. When one or more cases are selected, a bulk-actions bar SHALL offer "Change status…" opening the bulk-transition dialog scoped to that column's available transitions.

#### Scenario: Cross-column selection resets
@e2e exclude covered in part by tests/vitest/workflowBoardSelectionEntry.spec.js::opens the Cases page in its board view (vitest): the board is the Cases page in its board view and that entry is asserted. Drift on the reset itself: neither dossiq nor the library resets a selection that crosses columns. The board's selection is the library's CnBoardView, whose toggleSelected adds a card in another column to the selection it already holds, and src/ has no handler that narrows it to one column. Either the scenario is reworded, or the reset is built (in CnBoardView) before a test can hold it; for whoever owns the spec

- **GIVEN** two cases selected in the "Ontvangen" column
- **WHEN** the user selects a case in "In behandeling"
- **THEN** the selection contains only the newly selected case


#### Scenario: Dialog previews then executes
@e2e exclude covered by tests/vitest/bulkTransitionDialog.spec.js ('the first button rehearses and writes nothing', 'the rehearsed job replaces the form, so the counts are what is read next', 'names a case that would be skipped in the rehearsal before the reader confirms') (vitest)

- **GIVEN** three selected cases in one column and a chosen transition
- **WHEN** the user opens the bulk dialog
- **THEN** the dialog shows the preview per case (ready/blocked with reasons)
- **AND** confirming executes and shows per-case results without dismissing failures silently


### Requirement: Bulk actions on the case index

You select cases and move, suspend, resume or extend them in one go. The
`Cases` page `bulkActions` SHALL hold, next to Reassign: Transition
(handler `transitionSelection`), Suspend (`suspendSelection`), Resume
(`resumeSelection`) and Extend term (`extendTermSelection`). Each handler
SHALL open `BulkTransitionDialog` for the selected case ids in the matching
mode with a reason field, and the dialog SHALL refuse to execute while the
reason is empty. Transition SHALL list the transitions available to the
selection and post through the bulk-transition endpoints the workflow board
uses, so the engine, its guards and its automatic actions run for every
case. Suspend SHALL register a pause on each case's running term with the reason;
Resume SHALL end that pause; Extend term SHALL take a new end date and write
it with the reason. All three SHALL go through `CaseLifecycleService`'s
single-case `suspend()` / `resume()` / `extend()`, which own the case type's
`suspensionAllowed` and `extensionAllowed` rules, the already-suspended and
not-suspended checks, the journal entry on the case and the term-instance
write — a bulk gesture SHALL NOT reach past them to `DeadlinePauseService`,
which would mean either reimplementing every guard or shipping without them.

**Extend term does NOT move the Deadline COLUMN.** `case.deadline` is
`readOnly` and materialised by OpenRegister from
`startDate + caseType.processingDeadline`, recomputed on every save, so
nothing outside that calculation can write it. An extension writes
`plannedEndDate` and the term instance's `endDateCurrent`, which is what the
statutory clock, the daily scan and the dwangsom engine read. Making the
column follow an extension is a schema change (teaching the calculation to
prefer `plannedEndDate`), which this change rules out. Every mode SHALL preview per case before executing and SHALL
report per case which succeeded and which did not, the way the board's
dialog does today; a partial failure SHALL never read as success.

#### Scenario: Transition moves the selection with a reason
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** two open cases of one case type selected on the Cases page
- **WHEN** you choose Transition, pick a transition, enter a reason and execute
- **THEN** the dialog SHALL report 2 of 2 cases transitioned
- **AND** each case SHALL show the new status on its page

#### Scenario: No reason, no execute
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** one open case selected and the Suspend dialog open
- **WHEN** the reason field is empty
- **THEN** the Execute button SHALL be disabled

#### Scenario: Suspend and resume through the term
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** one open case with a running term selected on the Cases page
- **WHEN** you choose Suspend, enter a reason and execute
- **THEN** the case page SHALL show the term as paused with that reason
- **AND** choosing Resume for the same case and executing SHALL show the term as running again

#### Scenario: Extend term writes the new end date
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** one open case due in 5 days selected on the Cases page
- **WHEN** you choose Extend term, set the new deadline to 20 days from today, enter a reason and execute
- **THEN** the dialog SHALL report 1 of 1 cases extended
- **AND** the case page SHALL show the extended term with that reason
- **AND** the Deadline column SHALL be unchanged, because `case.deadline` is a read-only calculation off the case type's processing deadline

#### Scenario: The index offers the five bulk actions
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** one case selected on the Cases page
- **WHEN** the selection strip renders
- **THEN** it SHALL offer Reassign, Transition, Suspend, Resume and Extend term

The requirement's first sentence already says the `Cases` page carries these
five, and the four scenarios above each drive one of them. None of them says
the gestures are reachable at all, so a build that dropped a handler from
`bulkActions` would take its scenario down with it and leave the others
green. This scenario exists to make the strip itself checkable.

#### Scenario: A case the engine refuses is reported per case
@e2e exclude covered in part by tests/Unit/BulkAction/TransitionCasesActionTest.php::testAGuardFailureWithoutAMessageIsRefusedWithTheGenericRule and tests/vitest/bulkTransitionDialog.spec.js ('words every refusal, with the details it has', 'keeps the progress panel when a case did not change'); no test runs the 1 of 2 wording end to end (phpunit, vitest)

- **GIVEN** two cases selected, one of which a transition guard refuses
- **WHEN** you execute the transition
- **THEN** the dialog SHALL report 1 of 2 cases transitioned and name the refused case with its reason

### Requirement: A bulk move carries each case's failed actions

Bulk execution SHALL keep the per-case status `succeeded` for a case that
moved, and SHALL carry that case's `failedActions` from the engine beside it,
an empty list when every action ran. It SHALL NOT add a per-case status value
for a partial move, and the summary counts SHALL NOT change.

The bulk dialog SHALL say how many of the moved cases did not get all of their
automatic actions.

#### Scenario: One case moved without its actions
@e2e exclude covered in part by tests/Unit/BulkAction/TransitionCasesActionTest.php::testMissedAutomaticActionsAreNamedInTheReason and ::testMissedActionsWithoutATypeGetTheGenericReason (the member is applied and its reason names the actions that did not run); the `succeeded` status, the `failedActions` field and the summary count are the earlier synchronous response, which the job's members replace (phpunit)

- **GIVEN** two cases, where the engine answers `partial` for the second with one failed action
- **WHEN** bulk execute runs
- **THEN** both cases SHALL report `succeeded`
- **AND** the second case SHALL carry that failed action in `failedActions`
- **AND** the first SHALL carry an empty `failedActions`
- **AND** the summary SHALL count two succeeded
- **AND** the dialog SHALL say one case moved without all of its automatic actions

### Requirement: The status dialog shows what changes
The bulk status dialog SHALL offer only the transitions every selected case offers, and SHALL list each selected case with its current status, the new status and its term before the act runs. It SHALL NOT show the table for a selection wider than the page.

#### Scenario: Two cases with different offers
- GIVEN two selected cases, one offering A and B, the other offering B
- WHEN the dialog opens
- THEN the picker offers B and the table lists both cases
@e2e exclude covered by tests/vitest/bulkTransitionDialog.spec.js ('asks every selected case what it offers and keeps what all of them offer') (vitest)

### Requirement: The reader confirms after the rehearsal
The primary button SHALL rehearse the act and SHALL write nothing. The dialog SHALL show the rehearsal in the progress panel, and the act SHALL commit only when the reader confirms there, also when every case is ready.

#### Scenario: Every case is ready
- GIVEN a selection in which every case is ready
- WHEN the reader presses the primary button
- THEN the rehearsal is shown, nothing is committed, and the panel offers the commit
@e2e exclude covered by tests/vitest/bulkTransitionDialog.spec.js ('rehearses first and leaves the commit to the reader, even with every case ready') (vitest)

#### Scenario: A case would be skipped
- GIVEN a rehearsal in which one case would be skipped
- WHEN the rehearsal is shown
- THEN the panel names the skip before the reader confirms
@e2e exclude covered by tests/vitest/bulkTransitionDialog.spec.js ('names a case that would be skipped in the rehearsal before the reader confirms') (vitest)

### Requirement: The result names every changed case
A job that finished with every case changed SHALL end on a panel with the count and one row per case. A job with any other outcome SHALL keep the progress panel with its counts and retry.

#### Scenario: Every case changed
@e2e exclude covered by tests/vitest/bulkTransitionDialog.spec.js ('names every changed case once the job finished clean') (vitest)
- GIVEN a completed job with all cases applied
- WHEN the job finishes
- THEN the dialog shows "2 of 2 cases changed" and a row per case
