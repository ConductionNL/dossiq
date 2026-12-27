---
status: in-progress
---

## OpenSpec changes

- `case-flow-human-steps` (active) — a status move performed by a flow is
  attributable to the node that performed it, and each move in a case flow is
  its own step rather than a side effect of another one: the status is the
  applicant-facing signal, so it must be moved deliberately.

## Purpose

A case moves between statuses only through allowed transitions: guards decide which moves a user may make, and entering a status brings its checklist tasks, which can hold the case there until they are done.

## Requirements

### Requirement: Guard Evaluation Engine

The system SHALL evaluate all guards on a status transition before allowing the transition to proceed. Guards are evaluated in the frontend by querying the case's current state against the guard conditions.

**Feature tier**: V1

#### Scenario: Checklist guard evaluation
@e2e exclude covered in part by tests/Unit/Service/Transitions/ChecklistGuardTest.php::testTheRefusalNamesTheUntickedItemAndOpensOnceItIsTicked (two of three items ticked refuse the move and name the unticked one) and ::testFailsAndListsMissingItems (phpunit); no browser test shows the disabled button or the tooltip

- **WHEN** a transition has a checklist guard with 5 items
- **AND** the case handler has checked 4 of 5 items
- **THEN** the transition button SHALL be disabled
- **AND** the tooltip SHALL display: "1 checklistitem niet afgevinkt: 'Besluit opgesteld'"

#### Scenario: Required field guard evaluation
@e2e exclude The guard is asserted by RequiredFieldGuardTest (null, empty string and empty array refuse); no browser test highlights the missing field.

- **WHEN** a transition requires field "resultaat" to be filled
- **AND** the case has no value for "resultaat"
- **THEN** the transition button SHALL be disabled
- **AND** the system SHALL highlight the missing field in the case form

#### Scenario: Required document guard evaluation
@e2e exclude covered in part by tests/Unit/Service/Transitions/RequiredDocumentGuardTest.php::testTheRefusalNamesTheDocumentAndOpensOnceItIsAttached (a case without the document type is refused and the refusal names it; attaching it opens the guard) (phpunit); no browser test shows the disabled button

- **WHEN** a transition requires document type "Besluit" to be uploaded
- **AND** no document of type "Besluit" is attached to the case
- **THEN** the transition button SHALL be disabled
- **AND** the system SHALL display: "Vereist document ontbreekt: Besluit"

#### Scenario: Role guard evaluation
@e2e exclude covered by tests/Unit/Service/Transitions/OfferedTransitionsFilterTest.php::testMalformedAndRoleHiddenTransitionsAreDropped and tests/Unit/Service/Transitions/RoleGuardTest.php::testFailsSilentlyOnRoleMismatch (phpunit)

- **WHEN** a transition is restricted to role "Afdelingshoofd"
- **AND** the current user has role "Behandelaar" on the case
- **THEN** the transition button SHALL NOT be visible to this user

#### Scenario: All guards pass
@e2e exclude covered in part by tests/Unit/Service/StatusTransitionServiceEnforcementTest.php::testMemberMovesTheCaseAndItsActionsAreDispatched (a move with its guards satisfied saves the target status and dispatches the transition's actions) (phpunit); no browser test shows the enabled button

- **WHEN** all guards on a transition are satisfied
- **THEN** the transition button SHALL be enabled
- **AND** clicking it SHALL execute the status change and trigger any configured automatic actions

### Requirement: Transition Execution

The system SHALL execute status transitions atomically: the case status changes, automatic actions are triggered, and an audit trail entry is created in a single logical operation.

**Feature tier**: V1

#### Scenario: Successful transition with audit trail

- **WHEN** a case handler executes transition "Afronden" from "In behandeling" to "Afgehandeld"
- **THEN** the case `status` property SHALL be updated to the target StatusType UUID
- **AND** an audit entry SHALL be created with: timestamp, user, fromStatus, toStatus, transitionLabel
- **AND** the case `updatedAt` timestamp SHALL be refreshed

#### Scenario: Transition triggers automatic actions
@e2e exclude Asserted by SideEffectDispatcherTest (a failed action does not abort the rest, replacements run in order) and SideEffectDispatcherFallbackTest; the actions have no browser surface of their own.

- **WHEN** transition "Goedkeuren" has automatic actions configured (send email, create task)
- **AND** the transition is executed
- **THEN** all automatic actions SHALL be triggered in the order they are defined
- **AND** failure of an automatic action SHALL NOT roll back the status change
- **AND** failed actions SHALL be logged with error details

### Requirement: Available Transitions for Current User

You see, on the case page, only the transitions you may take from the case's
current status. The system SHALL compute the available transitions from the
case type's workflow template, the current status, the signed-in user's role
and guard satisfaction, and SHALL offer them on `CaseDetail` as the reachable
stages of the timeline widget, so the move is asked for where the status is
shown. The transitions SHALL reach the page through OpenRegister's
`available-actions`, which dossiq answers with `CaseActionProvider` off the
same engine the write path validates against, so no second derivation can
offer a move the write refuses.

**Feature tier**: V1

#### Scenario: Display available transitions on case detail
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a case in status "In behandeling"
- **AND** the workflow defines transitions "Goedkeuren" (requires role Afdelingshoofd) and "Terugsturen" (any role)
- **AND** the user has role "Behandelaar"
- **WHEN** the user opens the case page
- **THEN** only the stage "Terugsturen" leads to SHALL be offered on the timeline
- **AND** the stage "Goedkeuren" leads to SHALL be refused with a reason, because a role-hidden transition is not published at all

#### Scenario: No transitions available
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a case in a final status "Afgehandeld"
- **WHEN** the user opens the case page
- **THEN** no stage on the timeline SHALL be choosable
- **AND** the timeline SHALL mark "Afgehandeld" as the stage the case is on

### Requirement: A status brings its checklist tasks with it (REQ-STE-01)

Every status brings its checklist tasks with it when a case reaches it. The
`statusType` schema SHALL carry `checklist`, a list of items with a `title`
and a `required` flag. When a case enters a status, over a transition or an
admin's free-form move, the engine SHALL create one task per item on the
case through the existing `createTask` handler, with `workflowStepId` set to
the status type's id. The tasks SHALL show in the Tasks pane on the case
page.

**Feature tier**: MVP

#### Scenario: The tasks arrive with the status
@e2e tests/e2e/checklist-per-status.spec.ts

- **GIVEN** a case type whose status In behandeling lists two checklist items
- **AND** a case of that type in Intake with no tasks
- **WHEN** you move the case to In behandeling
- **THEN** the Tasks pane SHALL show two tasks with the items' titles
- **AND** each SHALL be at status available

#### Scenario: An admin's free-form move brings them too
@e2e tests/e2e/checklist-per-status.spec.ts

- **GIVEN** the same case type and a case in Intake
- **WHEN** an admin moves the case to In behandeling with the free-form move
- **THEN** the Tasks pane SHALL show the two tasks

#### Scenario: A status without a list creates nothing
@e2e exclude covered by tests/Unit/Service/Transitions/StatusChecklistTest.php::testAnAbsentOrEmptyListYieldsNothing and tests/Unit/Lifecycle/CaseMoveAftermathTest.php::testAStatusWithoutAListStillRunsTheTransitionsOwnActions (phpunit)

- **GIVEN** a status whose `checklist` is empty or absent
- **WHEN** a case enters it
- **THEN** the engine SHALL create no task
- **AND** the transition's own automatic actions SHALL run as before

### Requirement: Entering a status twice creates the tasks once (REQ-STE-02)

You send a case back and forward without getting its tasks twice. Before
creating an item's task the engine SHALL look for a task on the case with the
same title and the status type's id as `workflowStepId`, open or completed,
and SHALL skip the item when one exists.

**Feature tier**: MVP

#### Scenario: Back to Intake and forward again
@e2e tests/e2e/checklist-per-status.spec.ts

- **GIVEN** a case that reached In behandeling and holds its two checklist tasks, one completed
- **WHEN** you move the case back to Intake and forward to In behandeling
- **THEN** the Tasks pane SHALL still show two tasks for that status
- **AND** the completed one SHALL still be completed

### Requirement: A required item holds the case in its status (REQ-STE-03)

A required item keeps the case where it is until its task is done. On every
transition out of a status the engine SHALL evaluate a `statusChecklist`
guard: each item of the current status with `required` true SHALL have a
task on the case at status completed. A required item with no task SHALL
count as not done. The failed guard SHALL name the item; the case page SHALL
refuse the stage the move leads to rather than offering it, and SHALL show that
reason beside the stage.

**Feature tier**: MVP

#### Scenario: The button says which item is open
@e2e tests/e2e/checklist-per-status.spec.ts

- **GIVEN** a case in Intake whose required item Check the objection is on time has an open task
- **WHEN** you open the case page
- **THEN** the stage In behandeling SHALL be refused, and say so before it is clicked
- **AND** its reason SHALL read Checklist item not done: Check the objection is on time

#### Scenario: Completing the task frees the case
@e2e tests/e2e/checklist-per-status.spec.ts

- **GIVEN** the same case
- **WHEN** you complete that task
- **THEN** the stage In behandeling SHALL be offered with no reason beside it
- **AND** the move SHALL succeed

#### Scenario: An optional item does not hold the case
@e2e tests/e2e/checklist-per-status.spec.ts

- **GIVEN** a case in Intake whose only open task is the optional item Confirm receipt to the objector
- **WHEN** you open the case page
- **THEN** the stage In behandeling SHALL be offered with no reason beside it

#### Scenario: The guard fails server-side too
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceEnforcementTest.php::testAnOpenRequiredChecklistItemRefusesThePostedTransition (phpunit)

- **GIVEN** a case in Intake with a required item's task still open
- **WHEN** the transition is posted to the API
- **THEN** the engine SHALL refuse it with the `statusChecklist` guard failed
- **AND** the case SHALL still be in Intake

### Requirement: Closing a case settles its end date and its archival future (REQ-STE-13)

A closing transition SHALL write the case's `endDate` and, when a result type was
chosen, its `archiveNomination` and `archiveActionDate`, in the SAME save as the
status. The archival pair SHALL be derived by
`Service\Archival\ArchivalNominationDeriver`, which is also what the ZGW API
closing path calls, so a case closed at the desk and the same case closed over
the API end in the same archival state. Reopening SHALL withdraw all three.

Dossiq does not destroy anything and does not schedule a destruction. Retention
and destruction are OpenRegister's, declared as `x-openregister-archival` on the
case schema (ADR-022). This requirement is about the case being NOMINATED
correctly and carrying the right date, which is what a ZGW consumer reads off
the zaak and what an archivist works from.

**Feature tier**: MVP

#### Scenario: A case closed at the desk carries the same archival future as one closed over the API
@e2e exclude The derivation has no browser surface: no widget renders archiveNomination or archiveActionDate, so a Playwright assertion would have to read the case object back over the API, which is what ArchivalNominationDeriverTest and StatusTransitionServiceResultTest already assert directly.

- **GIVEN** a case whose result type nominates for vernietigen after P5Y from afgehandeld
- **WHEN** the case is closed through the in-app transition
- **THEN** the case SHALL carry `endDate` of today
- **AND** `archiveNomination` vernietigen
- **AND** `archiveActionDate` five years after the end date
- **AND** the same case closed over the ZGW API SHALL come out with the same three values

#### Scenario: A case type with no result types still closes and still gets an end date
@e2e exclude Same absent surface; asserted by StatusTransitionServiceResultTest.

- **GIVEN** a case whose case type declares no result types
- **WHEN** the case is closed
- **THEN** the transition SHALL succeed
- **AND** the case SHALL carry an `endDate`
- **AND** the case SHALL carry no archival nomination, because there is no result to derive one from

#### Scenario: Reopening withdraws the archival claim
@e2e exclude Same absent surface; asserted by CaseLifecycleServiceTest.

- **GIVEN** a closed case nominated for vernietigen with an archiefactiedatum
- **WHEN** the case is reopened
- **THEN** its `endDate`, `archiveNomination` and `archiveActionDate` SHALL all be cleared
- **AND** the case SHALL NOT appear in an archivist's due list while it is being worked

### Requirement: A status move performed by a flow names the node that performed it

When a case's status is moved by a flow, the resulting audit record SHALL carry the run and node that moved it, so "who moved this case, and why" is answerable without inferring it from timing.

Each status move in a case flow SHALL be its own step rather than a side effect of another step. A status that changes as a by-product of an unrelated node cannot be attributed to an intention, and it is the applicant-facing signal — it is the thing the case's progress is read from.

#### Scenario: A flow-driven status move is attributed
- **WHEN** a flow node moves a case's status
- **THEN** the audit record for that change names the run and the node

#### Scenario: A status move is a step of its own
- **WHEN** a case flow moves a case between stages
- **THEN** the move is performed by a node whose purpose is the move
- **AND** the run's history shows it as a step

#### Scenario: A status move outside a flow is unattributed, not mis-attributed
- **WHEN** a person changes a case's status directly
- **THEN** the audit record names the person
- **AND** it names no flow run

### Requirement: A transition executes from the case page (REQ-STE-11)

You move the case to its next status from the case page by clicking the stage
you are moving it to. A move that declares inputs SHALL ask for exactly those
first and SHALL send nothing when the question is cancelled; a move that
declares none SHALL be taken on the click. The transition SHALL reach
`StatusTransitionService` through OpenRegister, which re-validates it. The page
SHALL then show the new status without a reload, and the guard failures the
service reports SHALL be shown where the click happened instead of moving the
case.

The optional comment is NOT carried here any more. It belonged to the
transition strip's own confirmation dialog, and the strip is gone: a move now
asks only for the inputs it declares.

#### Scenario: A handler advances a case
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a seeded case whose current status allows one transition to "In behandeling"
- **WHEN** the handler clicks that stage on the timeline
- **THEN** the case's status SHALL be the target status
- **AND** the transition history SHALL hold one new row with the handler as actor
- **AND** the timeline SHALL mark the new status and offer the moves out of it

#### Scenario: A failed guard keeps the case where it is
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a transition whose guard requires a document the case lacks
- **WHEN** the handler opens the case page
- **THEN** the stage it leads to SHALL be refused, carrying the guard's message
- **AND** clicking it SHALL answer with that message rather than doing nothing
- **AND** the case's status SHALL be unchanged

### Requirement: Closing a case asks for the result (REQ-STE-12)

When you close a case, you pick the result. A transition whose target status is
final SHALL require a result type from the case type's result types before it
executes, and SHALL write the result on the case in the same request.

#### Scenario: A final transition records a result
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a case one transition away from a final status
- **AND** the case type has result types "Verleend" and "Geweigerd"
- **WHEN** the handler clicks the final stage and gives "Verleend" as the result
- **THEN** the case SHALL be in the final status
- **AND** the case's `result` SHALL reference a result of type "Verleend"

#### Scenario: No result, no close
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** the same case
- **WHEN** the handler tries to confirm the final move without a result
- **THEN** the confirm button SHALL be disabled
- **AND** the case SHALL stay in its current status

### Requirement: Suspend, resume, extend and reopen from the Actions menu (REQ-STE-13)

You suspend, resume, extend or reopen a case from its Actions menu. The Actions
menu on `CaseDetail` SHALL offer Suspend when the case type allows suspension,
Resume when the case is suspended, Extend term when the case type allows
extension, and Reopen when the case is in a final status. Each SHALL ask for a
reason and SHALL run through the existing deadline and transition services, so
the deadline moves and the audit row is written.

#### Scenario: Suspend then resume
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** an open case of a case type with `suspensionAllowed` true
- **WHEN** the handler chooses Suspend, gives a reason and confirms
- **THEN** the case SHALL read as suspended on its own lifecycle endpoint
- **AND** the Actions menu SHALL offer Resume
- **AND** choosing Resume SHALL clear the suspension and recompute the deadline

#### Scenario: Extend the term
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** an open case of a case type with `extensionAllowed` true and `extensionPeriod` P14D
- **WHEN** the handler chooses Extend term and confirms
- **THEN** the case's deadline SHALL be fourteen days later than before
- **AND** `extensionCount` SHALL be one higher

#### Scenario: Reopen a closed case
@e2e tests/e2e/case-lifecycle-on-the-page.spec.ts

- **GIVEN** a case in a final status
- **WHEN** a handler with the reopen scope chooses Reopen, gives a reason and confirms
- **THEN** the case SHALL be in the case type's initial status
- **AND** `isFinalStatus` SHALL be false

#### Scenario: A user without the reopen scope is refused
@e2e exclude covered by tests/Unit/Controller/CaseLifecycleControllerTest.php::testReopenIsRefusedWithoutTheReopenAuthority (phpunit)

- **GIVEN** a case in a final status
- **WHEN** a user without the reopen scope posts the reopen request
- **THEN** the request SHALL be refused with 403
- **AND** the case SHALL stay closed

### Requirement: A status may hold a limit and refuses work past it (REQ-STE-40)

`statusType` SHALL accept a `capacity`, a whole number of cases the status
may hold at once, where absent or zero means no limit. A transition into a
status at its capacity SHALL be refused with a status and a message naming
the status, the limit and the count found. The guard SHALL bind every
transition into the status, including transitions authored before the
capacity was set. A transition out of a full status SHALL never be refused
for capacity.

The count SHALL be of the cases whose `status` is that status, excluding the
case being moved. It is NOT additionally scoped to a case type, and it does not
filter final statuses: `statusType` carries its own `caseType`, so a status id
already names one lifecycle, and where a child case type inherits a parent's
status the cases of both types really are in one status, so one limit over both
is what "this status holds twelve" means. Scoping by case type as well would
let two types put twenty-four cases into a status whose limit reads twelve.

A FINAL status SHALL never be capped, whatever it declares. A case counted
towards a status's limit is by definition in that status, so the only way a
closed case reaches the count is when the status being entered is the closing
one; capping that would mean a case type could stop being able to close cases
after its twelfth.

A count the store cannot answer SHALL allow the move. A capacity is a planning
aid and not an authorization: refusing work because a read failed would stop a
desk over an outage, and the statutory term keeps running either way.

#### Scenario: the case past the limit is refused
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a status with `capacity: 3` holding three cases
- **WHEN** a handler moves a fourth case into it
- **THEN** the transition SHALL be refused
- **AND** the message SHALL name the status, the limit 3 and the count 3
- **AND** the fourth case SHALL still be in its previous status

#### Scenario: the case at the limit is allowed
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a status with `capacity: 3` holding two cases
- **WHEN** a handler moves a third case into it
- **THEN** the transition SHALL succeed

#### Scenario: a status without a capacity is unchanged
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a status with no `capacity`
- **WHEN** a hundredth case is moved into it
- **THEN** the transition SHALL succeed

#### Scenario: a full status can always be emptied
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a status with `capacity: 3` holding three cases
- **WHEN** a handler moves one of them to the next status
- **THEN** the transition SHALL succeed
- **AND** a fourth case SHALL then be accepted

#### Scenario: a transition authored before the capacity is still bound
@e2e exclude covered by tests/Unit/Service/Transitions/CapacityGuardTest.php::testATransitionAuthoredBeforeTheCapacityIsStillBound (phpunit)
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a transition into the status defined before `capacity` was set on it
- **WHEN** it runs against a full status
- **THEN** it SHALL be refused

#### Scenario: the status type stores the limit
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a status type given a capacity
- **WHEN** it is read back from Open Register
- **THEN** the number SHALL be there, because an unknown configuration key is dropped in silence

#### Scenario: the refusal is on the offered move
@e2e tests/e2e/status-capacity-limit.spec.ts

- **GIVEN** a status at its capacity
- **WHEN** the moves on offer for a case outside it are read
- **THEN** the move into that status SHALL still be offered, carrying `guardsPassed: false` and the sentence
- **AND** it SHALL NOT be hidden, because a move that vanishes reads as a broken workflow

#### Scenario: an unreadable count allows the move
@e2e exclude covered by tests/Unit/Service/Transitions/CapacityGuardGoldenTest.php::testEvaluateAnswersEachVerdictWithItsDetails (phpunit)

- **GIVEN** a store that cannot answer the count
- **WHEN** a case is moved into a capped status
- **THEN** the move SHALL be allowed

### Requirement: A bulk transition refuses per case, not per selection (REQ-STE-41)

A bulk transition into a status with fewer free places than selected cases
SHALL move as many as fit and SHALL report each refused case with the same
message. It SHALL NOT refuse the whole selection.

This needs no code of its own: `TransitionCasesAction::apply()` already takes ONE
object and answers `refused` with the first failed guard's message, so the
capacity guard fires per case and the cases that fit move.

#### Scenario: ten cases into three free places
@e2e exclude covered by tests/Unit/Service/Transitions/CapacityGuardWiringTest.php::testTheBulkActionAppliesPerCase, tests/Unit/Service/Transitions/CapacityGuardTest.php::testTheCasePastTheLimitIsRefused and tests/Unit/Service/Transitions/CapacityGuardTest.php::testTheRefusalNamesTheNumbers (phpunit)

- **GIVEN** a status with `capacity: 12` holding nine cases, and ten cases selected
- **WHEN** the handler runs the bulk transition
- **THEN** three cases SHALL move
- **AND** seven SHALL be reported as refused, each naming the status and the limit

### Requirement: The board shows the count against the limit (REQ-STE-42)

A board column for a status carrying a capacity SHALL show the current count
against the limit. A drag into a full column SHALL be refused before the card
is placed, with the same message as the transition.

A column that MERGED more than one status type SHALL show no limit. The board
merges every non-final status type sharing a NAME, across every case type, and
a capacity is authored on one status type; one number over two different limits
would be wrong in both directions, and a header reading "9 of 12" beside an
engine that refuses at 4 is worse than no number, because the number is exactly
what a handler plans against. The refusal still bites per case, on the CONCRETE
status the case is moving into, which the board already resolves per case type.

The count the board shows is of what the board loaded, so the engine remains the
authority; the column number is the affordance and the refusal is the control.

#### Scenario: the column header carries the number
@e2e tests/e2e/board-column-capacity.spec.ts

- **GIVEN** a status with `capacity: 12` holding nine cases
- **WHEN** a handler opens the board
- **THEN** that column SHALL show nine of twelve

#### Scenario: the card does not land in a full column
@e2e tests/e2e/board-column-capacity.spec.ts

- **GIVEN** a full column
- **WHEN** a handler drags a card onto it
- **THEN** the card SHALL return to its own column
- **AND** the message SHALL name the status and the limit

### Requirement: A transition that moved without all of its actions says so (REQ-STE-14)

When a transition or a free-form transition has moved the case and one or more
of the actions it dispatched failed, `StatusTransitionService` SHALL answer
`status: "partial"` and SHALL list each failed action in `failedActions` as
`{type, error}`, in dispatch order. When no action failed it SHALL answer
`status: "ok"` with an empty `failedActions`. `failedActions` SHALL always be
present. A failed action SHALL NOT roll back the move, and the answer SHALL
NOT be an error: the HTTP status stays 200. Each partial answer SHALL be
logged at warning level with the case id and the failed rows.

A dispatched row counts as failed only when its `ok` key is `false`. A row
without an `ok` key counts as done, and a failed row without an `error`
reports `action_failed`.

The case-page transition dialog and the workflow board SHALL warn the handler
with the number of actions that did not run, and SHALL still refresh the page:
the move itself happened.

#### Scenario: Every action ran
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceFailedActionsTest.php::testExecuteAnswersOkWhenEveryActionRan (phpunit)

- **GIVEN** a transition whose dispatched actions all report `ok: true`
- **WHEN** the transition is executed
- **THEN** the answer SHALL carry `status: "ok"`
- **AND** `failedActions` SHALL be an empty list
- **AND** no warning SHALL be logged

#### Scenario: An action failed after the case moved
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceFailedActionsTest.php::testExecuteAnswersPartialAndNamesTheFailedActions (phpunit)

- **GIVEN** a transition that dispatches `createTask` and `sendEmail`
- **AND** `createTask` reports `ok: false` with error `no_actor`
- **WHEN** the transition is executed
- **THEN** the case SHALL be in the target status
- **AND** the answer SHALL carry `status: "partial"`
- **AND** `failedActions` SHALL be `[{type: "createTask", error: "no_actor"}]`
- **AND** a warning SHALL be logged naming the case

#### Scenario: The handler is told how many actions did not run
@e2e exclude covered by tests/vitest/caseTransitionOutcome.spec.js ("the case-page lifecycle menu" > "warns with the failed-action count, and still closes and refreshes") and tests/vitest/caseStatusBoardMoves.spec.js ("tells the handler when automatic actions did not run") (vitest); the dialog is mounted shallow, not drawn in a browser

- **GIVEN** a handler confirms a transition in the case-page dialog
- **AND** the answer lists two failed actions
- **WHEN** the answer arrives
- **THEN** a warning SHALL say two automatic actions did not run
- **AND** the dialog SHALL close and the page SHALL refresh

### Requirement: A transition declares what must be settled first (REQ-TRD-01)

A transition SHALL be able to declare the dependencies that must be settled
before it is available. While one is open the transition SHALL be withheld
rather than offered and refused, and the reason SHALL be readable where the
transition would have been. Every closing status SHALL be withheld by an
open dependency, not only the status the case type names as closed.

#### Scenario: A case with an open advice request cannot be closed
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** a case with an open advice request
- **WHEN** a handler opens the transition list
- **THEN** no closing status SHALL be offered
- **AND** the list SHALL say that the advice request is open

#### Scenario: Settling the dependency restores the transition
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** the same case
- **WHEN** the advice is received and the request is settled
- **THEN** the closing statuses SHALL be offered again

#### Scenario: A second kind of dependency needs no new service
@e2e exclude covered by tests/Unit/Service/Obligations/TransitionPreconditionTest.php::testASecondKindOfDependencyNeedsNoNewService (phpunit)

- **GIVEN** a case type declaring an unpaid fee as a dependency of closing
- **WHEN** the fee is unpaid
- **THEN** the closing transitions SHALL be withheld by the same mechanism as the advice request

### Requirement: A transition and a status carry an explanation (REQ-TRD-02)

An administrator SHALL be able to write an explanation on a status and on a
transition. The status explanation SHALL be rendered on the case. The
transition explanation SHALL be rendered in the list the handler chooses
from. An empty explanation SHALL render nothing rather than an empty space.

#### Scenario: The handler reads the guidance while choosing
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** a transition with an explanation written by an administrator
- **WHEN** a handler opens the transition list
- **THEN** the explanation SHALL be readable beside the transition

#### Scenario: The status explanation reaches the case
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** a status whose `description` an administrator has written
- **WHEN** a case in that status is opened
- **THEN** the description SHALL be rendered on the case

### Requirement: A transition may be closed to whoever performed an earlier act (REQ-TRD-03)

A transition SHALL be able to declare an earlier act whose performer may not
make it. The engine SHALL read who performed that act on this case and
SHALL refuse the transition for that person. The refusal SHALL name the act,
its date and the person, and the case type SHALL be able to name who may be
asked instead.

#### Scenario: The author of a decision may not approve it
@e2e exclude covered by tests/Unit/Service/Obligations/FourEyesTransitionTest.php::testTheAuthorOfADecisionMayNotApproveIt (phpunit)
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** a case whose draft decision was written by a handler
- **WHEN** that handler tries to approve it
- **THEN** the transition SHALL be refused
- **AND** the refusal SHALL name the act and its date

#### Scenario: A colleague may approve it
@e2e exclude covered by tests/Unit/Service/Obligations/FourEyesTransitionTest.php::testAColleagueMayApproveIt (phpunit)
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** the same case
- **WHEN** a colleague with the right mandate approves it
- **THEN** the transition SHALL proceed

#### Scenario: The same person may approve a case they did not prepare
@e2e exclude covered by tests/Unit/Service/Obligations/FourEyesTransitionTest.php::testTheSamePersonMayApproveACaseTheyDidNotPrepare (phpunit)

- **GIVEN** a second case the same handler did not prepare
- **WHEN** they approve it
- **THEN** the transition SHALL proceed
- **AND** the rule SHALL have read the act, not the role

### Requirement: A status may declare what makes it true (REQ-SDC-01)

A `statusType` SHALL be able to declare the conditions under which it holds.
Where it does, the case SHALL move into that status as the conditions become
true, and the status SHALL NOT be offered as a transition a person picks. A
status that declares no conditions SHALL keep being reached by a chosen
transition, as it is today.

#### Scenario: The case becomes complete when the file is complete
@e2e exclude covered by tests/Unit/Service/Status/DerivedStatusTest.php::testTheCaseMovesWhenEveryConditionHolds (phpunit)
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** a case type whose status Complete declares the intake form and four documents
- **WHEN** the fourth document is added
- **THEN** the case SHALL move to Complete without anybody choosing it

#### Scenario: A derived status is not offered as a choice
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** the same case type
- **WHEN** a handler opens the transition list
- **THEN** Complete SHALL NOT be offered
- **AND** the statuses that declare no conditions SHALL still be offered

#### Scenario: An unmet derivation says what is missing
@e2e exclude covered by tests/Unit/Service/Status/DerivedStatusTest.php::testAnUnmetDerivationNamesTheMissingDocument (phpunit)
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** a case with three of the four documents
- **WHEN** the handler opens it
- **THEN** the case SHALL name the missing document as the reason it is not Complete

### Requirement: A status declares who the case is waiting on (REQ-SDC-02)

A `statusType` SHALL declare whether the case waits on us, on the applicant
or on a named third party. Waiting on the applicant and waiting on a third
party SHALL be distinct values. Queue and team counts SHALL be built on that
declaration. The existing `role` values SHALL keep working unchanged.

#### Scenario: Two waiting statuses are told apart
@e2e exclude covered by tests/Unit/Service/Status/StatusWaitingOnTest.php::testWaitingOnTheApplicantIsNotWaitingOnAThirdParty (phpunit)
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** a status Waiting for the applicant and a status Waiting for advice
- **WHEN** both are read
- **THEN** the first SHALL declare the applicant and the second a third party

#### Scenario: A team sees what is theirs to move
@e2e exclude covered by tests/Unit/Service/Status/WorkQueueWaitingCountTest.php::testTheQueueIsCountedByWhoIsWaitedOn (phpunit)
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** a queue of forty cases, twelve waiting on the applicant and six on a third party
- **WHEN** the queue is counted by who is waited on
- **THEN** twenty-two SHALL be reported as ours to move
- **AND** the other two counts SHALL be reported separately

#### Scenario: The shipped flow keeps reading role
@e2e exclude covered by tests/Unit/Service/Status/StatusWaitingOnTest.php::testRoleIsUntouchedByTheNewDeclaration (phpunit)

- **GIVEN** a status whose `role` is `pending-info`
- **WHEN** the shipped flow reads it
- **THEN** it SHALL behave exactly as it does today

### Requirement: A status may declare a maximum dwell that breaches on its own (REQ-SDC-03)

A `statusType` SHALL be able to declare a maximum dwell, counted on the
organisation's working calendar. Entering the status SHALL arm a timer and
leaving it SHALL cancel the timer. A breach SHALL be its own event with its
own notification and its own filter, and SHALL NOT change the case's
statutory term or its state.

#### Scenario: Nine weeks in a status inside a healthy term
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** a case with eight weeks left on its term, in a status whose maximum is four weeks
- **WHEN** the fifth week in that status begins
- **THEN** the status dwell SHALL be reported as breached
- **AND** the case term SHALL still read as not breached

#### Scenario: Leaving the status cancels the timer
@e2e exclude covered by tests/Unit/Service/Status/StatusDwellTimerTest.php::testLeavingTheStatusCancelsTheTimer (phpunit)

- **GIVEN** a case in a status with a declared maximum
- **WHEN** it moves to the next status before the maximum
- **THEN** the timer SHALL be cancelled
- **AND** no breach SHALL be recorded

#### Scenario: The maximum counts working days
@e2e exclude covered by tests/Unit/Service/Status/StatusDwellTimerTest.php::testTheMaximumIsArmedInWorkingDaysOnTheEngineCalendar (phpunit; the engine calendar counts the business days)

- **GIVEN** a status with a maximum of five days entered on a Friday
- **WHEN** the weekend and a general holiday fall inside the window
- **THEN** the breach SHALL be due five working days later, not five calendar days

### Requirement: A status declares which fields it requires, hides and locks (REQ-SDC-04)

A `statusType` SHALL be able to declare, per case field, that the field is
required, hidden or read only while the case sits in that status. Each
declaration MAY name the groups it applies to, and a declaration that names
none SHALL apply to everyone. Each declaration MAY carry a condition in the
same vocabulary `derivedWhen` uses, and SHALL apply only where that condition
holds. Each declaration MAY carry the sentence a refusal shows.

Publishing the case type SHALL write those declarations onto the case
schema's `x-openregister-lifecycle.states.<statusType>.fields`, so
OpenRegister decides and refuses. dossiq SHALL NOT evaluate the rules a
second time, and SHALL NOT filter a field of its own.

A property that declares `requiredAtStatus` SHALL be published as a
`required` declaration of that status, so the one control that already exists
starts being enforced rather than gaining a rival.

#### Scenario: A status makes a field required
@e2e tests/e2e/case-types-declare-field-rules.spec.ts

- **GIVEN** a status Besluitvorming that declares the motivation required
- **WHEN** the case type is published
- **THEN** the case schema SHALL carry that status as a state requiring the motivation

#### Scenario: Saving without the field is refused by the platform
@e2e tests/e2e/case-types-declare-field-rules.spec.ts

- **GIVEN** a case in Besluitvorming with no motivation
- **WHEN** a handler saves it
- **THEN** the save SHALL be refused with `state-field-required`
- **AND** the case page SHALL show the sentence the status declared

#### Scenario: A rule that names groups leaves the others alone
@e2e exclude covered by tests/Unit/Service/Status/StatusFieldRuleDeclarationTest.php::testARuleNamingGroupsKeepsThem and ::testARuleNamingNoGroupIsPublishedWithoutTheKey (phpunit)

- **GIVEN** a status that locks the confidentiality for `dossiq-handlers`
- **WHEN** the declarations are published
- **THEN** the published `readOnly` entry SHALL name that group
- **AND** a declaration naming no group SHALL be published without one

#### Scenario: A conditional rule is published as a condition, not as a second status
@e2e exclude covered by tests/Unit/Service/Status/StatusFieldRuleDeclarationTest.php::testAFieldEqualsConditionBecomesJsonLogic (phpunit)

- **GIVEN** a rule requiring the motivation only when the decision is a refusal
- **WHEN** the declarations are published
- **THEN** the published entry SHALL carry a `when` reading that field
- **AND** no second status SHALL be created for the branch

#### Scenario: A field required from a status keeps being required
@e2e exclude covered by tests/Unit/Service/Status/CaseStateFieldRuleProjectorTest.php::testAPropertyRequiredFromAStatusIsPublished (phpunit)

- **GIVEN** a property declaring `requiredAtStatus` of Besluitvorming
- **WHEN** the case type is published
- **THEN** that property SHALL be published as required in that status

#### Scenario: The case page reads the decision rather than making one
@e2e tests/e2e/case-types-declare-field-rules.spec.ts

- **GIVEN** a case whose read carries `@self.fieldRules`
- **WHEN** the case page renders
- **THEN** it SHALL name what this status requires, hides and locks from that answer alone

### Requirement: The rules of a case type are listed and tried in the editor (REQ-SDC-05)

The case-type editor SHALL list the rules OpenRegister holds for the case
schema, read from the rules inventory in evaluation order, labelled with the
kind vocabulary the engine publishes rather than a list dossiq keeps. It
SHALL let an administrator try a rule against one case and show the verdict,
the operand and the value that decided. It SHALL key on a rule's id and never
on its position.

The DMN decision tables SHALL keep working unchanged, as the neighbour of the
`flow` kind rather than as something this replaces.

#### Scenario: The rules of the case schema are listed
@e2e tests/e2e/case-types-declare-field-rules.spec.ts

- **GIVEN** a case type whose statuses declare field rules
- **WHEN** an administrator opens the Rules tab
- **THEN** the rules SHALL be listed in the order the engine evaluates them

#### Scenario: A kind dossiq has never seen still renders

- **GIVEN** a vocabulary carrying a kind this release predates
- **WHEN** the tab renders a rule of that kind
- **THEN** it SHALL render the kind the vocabulary published

#### Scenario: Trying a rule says what decided
@e2e tests/e2e/case-types-declare-field-rules.spec.ts

- **GIVEN** a rule and a case
- **WHEN** the administrator tries the rule against the case
- **THEN** the verdict SHALL be shown with the operand and the value it read
- **AND** nothing SHALL be written to the case

### Requirement: A lifecycle gesture saves the case as the term left it (REQ-STE-15)

Suspending, resuming, extending and reopening a case SHALL save the case as it is
stored after the statutory term moved, plus only the fields the gesture itself
sets. A gesture SHALL NOT save a copy of the case read before the term moved: the
deadline mirror writes the term's new end onto the case during the term gesture,
and `deadline` is readOnly. An unexpected failure SHALL answer with the code
`change_failed`, which the page translates.

#### Scenario: Pausing a case with a statutory term succeeds
@e2e exclude covered by tests/Unit/Service/CaseLifecycleServiceTest.php::testPauseOnATermSavesTheCaseTheMirrorWrote (phpunit)

- **GIVEN** a case with a statutory term instance
- **WHEN** a handler pauses it and the mirror moves the case's deadline
- **THEN** the gesture SHALL succeed and the case SHALL keep the term's new end

#### Scenario: Extending a case with a statutory term succeeds
@e2e exclude covered by tests/Unit/Service/CaseLifecycleServiceTest.php::testExtendOnATermSavesTheCaseTheMirrorWrote (phpunit)

- **GIVEN** a case with a statutory term instance
- **WHEN** a handler extends it
- **THEN** the case SHALL carry the new planned end date and extension count on top of the deadline the mirror wrote

#### Scenario: An unexpected failure answers a code the page translates
@e2e exclude covered by tests/Unit/Controller/CaseLifecycleControllerTest.php::testAnUnexpectedFailureWithholdsItsDetail (phpunit)

- **GIVEN** a gesture that fails for a reason that is not a refusal
- **WHEN** the controller answers
- **THEN** the answer SHALL be HTTP 500 with `code` `change_failed` and no detail of the failure

### Requirement: A move MAY require every partly public document redacted

The guard kind `documentAssessment` SHALL accept `require: redacted`. It SHALL pass only when every document of the case assessed as partly public has a redacted copy (`redactedDocumentRef`), and SHALL pass when the case has none. It SHALL read the assessments regardless of the caller. When they cannot be read, it SHALL fail with a sentence saying so. The Woo request flow SHALL require it, beside `assessed`, on the move from Lakken / Anonimiseren to Besluit, and the `woo-verzoek` package version SHALL rise so existing installs receive the flow.


#### Scenario: One copy is missing
@e2e exclude covered by tests/Unit/Service/Transitions/DocumentAssessmentGuardRedactedTest.php::testOneMissingCopyHoldsTheMove (phpunit)

- **GIVEN** a Woo request in Lakken / Anonimiseren with two partly public documents, one with a redacted copy
- **WHEN** the handler opens the moves out of its status
- **THEN** "Besluit voorbereiden" is disabled with "1 van 2 deels openbare documenten wachten nog op een gelakte versie"

#### Scenario: Every copy is there
@e2e exclude covered by tests/Unit/Service/Transitions/DocumentAssessmentGuardRedactedTest.php::testEveryCopyLetsTheMovePass (phpunit)

- **GIVEN** the same case after the second redacted copy is recorded
- **THEN** "Besluit voorbereiden" is offered

#### Scenario: An existing install receives the guard

- **GIVEN** an instance that installed `woo-verzoek` 1.0.0 and never edited its flow
- **WHEN** it upgrades to a dossiq shipping 1.1.0
- **THEN** its Woo request flow carries the `redacted` requirement

### Requirement: A required-field guard sees a sensitive answer without showing it (REQ-STE-SENS-001)

When a case does not carry the guarded field at the top level or in `properties`, the required-field
guard SHALL check the case's `sensitiveProperties` read as the system, and SHALL answer only
whether the field is answered: the guard's details and message SHALL carry the field name and
never the value. A case that cannot be read SHALL fail the guard.

#### Scenario: A klantmanager outside dossiq-sensitive completes the tests
@e2e exclude covered by tests/Unit/Service/Transitions/RequiredFieldGuardTest.php::testASensitiveAnswerIsCheckedAsTheSystemWithoutShowingIt (phpunit)
- **GIVEN** a Bijstandsaanvraag whose asset and income tests are answered in `sensitiveProperties`
- **AND** a mover who cannot read them
- **WHEN** the mover takes "Toetsing afronden"
- **THEN** the guard SHALL pass, and nothing of the tests SHALL be in its answer

### Requirement: A move MAY require the case's documents gathered or assessed

The engine SHALL offer a guard kind `documentAssessment`. With `require: gathered` it SHALL pass only when the case has at least one document under review. With `require: assessed` it SHALL pass only when the case has at least one document under review and none waits for an assessment. When the documents cannot be read, it SHALL fail with a sentence saying so.

#### Scenario: Nothing gathered
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testAssessingWaitsForGatheredDocuments (phpunit)

- **GIVEN** a case with no documents under review
- **WHEN** the handler opens the moves out of its status
- **THEN** a move guarded by `documentAssessment` is offered disabled with "Er zijn nog geen documenten verzameld"

#### Scenario: One document still waits
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testRedactionWaitsForEveryAssessment (phpunit)

- **GIVEN** a case with two documents under review and one assessed
- **THEN** a move guarded by `require: assessed` is disabled with "1 van 2 documenten wachten nog op een beoordeling"

### Requirement: The Woo request case type MUST ship a guarded flow

The Woo request case type SHALL name a shipped flow as its default route. In that flow, assessing documents SHALL need gathered documents. Redaction and the decision stage SHALL need every gathered document assessed. Publication SHALL be withheld until the decision is made. Closing from Publicatie SHALL be withheld until the decision is published. The resident's withdrawal SHALL have a direct move from every status it is open in.

#### Scenario: The 13 October walk is refused
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testAssessingWaitsForGatheredDocuments, tests/Unit/Settings/WooFlowGuardsTest.php::testNoDocumentsIsNotEveryDocumentAssessed, tests/Unit/Settings/WooFlowGuardsTest.php::testPublicationWaitsForTheDecision and tests/Unit/Settings/WooFlowGuardsTest.php::testClosingWaitsForThePublication (phpunit)

- **GIVEN** a new Woo request with no documents and no decision
- **WHEN** the coordinator tries to take it to Publicatie
- **THEN** the move into Beoordelen documenten is refused, and so is every move after it

#### Scenario: Publication waits for the decision
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testPublicationWaitsForTheDecision (phpunit)

- **GIVEN** a Woo request in Besluit whose documents are all assessed
- **AND** no decision is made
- **THEN** "Naar publicatie" is withheld, naming "het besluit (stel het besluit op)"

### Requirement: A recorded search outcome MUST count as assessed

When a case records `documentSearchOutcome: nothing_found` with a non-empty `documentSearchNote`, the `documentAssessment` guard SHALL pass for both requirements. An outcome without a note SHALL count for nothing.

#### Scenario: Nothing found, with a note
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testARecordedNothingFoundCountsAsAssessed (phpunit)

- **GIVEN** a Woo request in Zoeken documenten with no documents
- **AND** the coordinator records "nothing found" and where was searched
- **THEN** the moves through Beoordelen documenten, Lakken / Anonimiseren and Besluit are allowed

#### Scenario: Nothing found, without a note
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testARecordedNothingFoundCountsAsAssessed (phpunit)

- **GIVEN** the same request with the outcome but no note
- **THEN** "Documenten beoordelen" stays disabled

### Requirement: Every Woo exit without a decision MUST wait for a recorded reason

A move that closes a Woo request without a published decision SHALL be withheld until its reason is recorded on the case: `inadmissibilityReason` for "Niet ontvankelijk", `withdrawalReason` for the withdrawal.

#### Scenario: A request that is not admissible
@e2e exclude covered by tests/Unit/Settings/WooFlowGuardsTest.php::testAnInadmissibleRequestClosesWithItsReason (phpunit)

- **GIVEN** a Woo request in Beoordeling ontvankelijkheid
- **WHEN** no `inadmissibilityReason` is recorded
- **THEN** "Niet ontvankelijk" is withheld, naming "de reden waarom het verzoek niet ontvankelijk is"
- **AND** once the reason is recorded, the move is offered

### Requirement: Open cases on a backfilled basis flow MUST move to the flow their case type names

An upgrade SHALL bind every open case that is still on a backfilled basis flow of its case type to the flow the case type names as `workflowDefinition`, when that flow is not itself a basis. Closed cases, cases on another flow and unbound cases SHALL be left alone. Running it again SHALL change nothing.

#### Scenario: An open Woo request on the basis flow
@e2e exclude covered by tests/Unit/Repair/RebindCasesOffTheBasisFlowTest.php::testOnlyTheOpenCaseOnTheBasisFlowMoves (phpunit)

- **GIVEN** an open Woo request bound to "Woo-verzoek (basis)"
- **AND** the Woo case type names the shipped flow
- **WHEN** dossiq upgrades
- **THEN** the request is bound to the shipped flow, and a closed request on the basis flow is not

### Requirement: A transition can require delegated authority, as decidiq answers it

The engine SHALL offer a guard type `delegatedAuthorityGuard` that passes only when decidiq's delegatie- en mandaatregister answers that the acting person holds the authority for the act the guard names. The act is the guard's `act`, or the value of the case field or case-type property named by `actField`. The actor is the case field named by `actorField` (default `signatory`), or the current user when the case names nobody. When `amountField` is set, its value in euro cents is passed as euro. The guard type `mandaatGuard` MUST stay answered by the same guard, reading the act from `mandaatCategorie`.

#### Scenario: An authorised signatory passes
@e2e exclude covered by tests/Unit/Service/Transitions/DelegatedAuthorityGuardTest.php::testAnAuthorisedSignatoryPasses (phpunit)

- GIVEN a case whose signatory decidiq reports as authorised for the act
- WHEN the guarded transition is attempted
- THEN the guard passes and records the covering allocation

#### Scenario: Every uncertain answer refuses
@e2e exclude covered by tests/Unit/Service/Transitions/DelegatedAuthorityGuardTest.php::testEveryUncertainAnswerRefuses and ::testARefusalCarriesItsReason (phpunit)

- GIVEN decidiq is not installed, throws, answers `no-allocation`, `over-ceiling` or `register-unreadable`, or the case names no act, or the amount is not a number
- WHEN the guarded transition is attempted
- THEN the guard refuses with a sentence for that reason, and never passes silently

### Requirement: An administrator writes a rule's conditions and actions (REQ-CRS-38)

The Rules tab of a case type SHALL let an administrator add a rule and change one, naming its conditions and the action it takes. A saved rule SHALL be listed and tried like every other rule.

Rows: `11.20` (dossiq matrix).

#### Scenario: A new rule
- **GIVEN** an administrator on a case type's Rules tab
- **WHEN** they add a rule that requires a document when the status is Decision
- **THEN** the rule is listed and trying it on a case shows its verdict

### Requirement: A setStatus step may take its status name from the item (REQ-STE-SFI-01)

A `dossiq.setStatus` step with `statusFrom` set to a dot path SHALL read the status name from that path in the item it runs on, when the step names neither a literal `status` nor a `role`. The case SHALL then move through StatusTransitionService exactly as a literal `status` would. A literal `status` or a `role` SHALL win over `statusFrom`. A path that reads nothing, or a blank value, SHALL refuse the step with `set_status_missing_status` and the case SHALL keep its status.

#### Scenario: The status name comes from the item

- **GIVEN** a `dossiq.setStatus` step with `statusFrom: "labelStatus"` and no literal `status` or `role`
- **WHEN** it runs on an item whose `labelStatus` is `Gereed`
- **THEN** the case SHALL move to the status named `Gereed` through StatusTransitionService, exactly as a literal `status: "Gereed"` would
@e2e exclude backend flow step, no browser surface; covered by PHPUnit tests/Unit/Service/Transitions/StatusMoveTest.php and tests/Unit/Flow/DossiqTransitionNodesTest.php

#### Scenario: An empty path refuses as before

- **GIVEN** a `dossiq.setStatus` step with `statusFrom` pointing at a missing or empty value
- **WHEN** it runs
- **THEN** it SHALL refuse with `set_status_missing_status` and the case SHALL keep its status
@e2e exclude backend flow step, no browser surface; covered by PHPUnit tests/Unit/Service/Transitions/SetStatusHandlerTest.php

#### Scenario: A literal status still wins

- **GIVEN** a step with both `status` and `statusFrom`
- **WHEN** it runs
- **THEN** the literal `status` SHALL be used
@e2e exclude backend flow step, no browser surface; covered by PHPUnit tests/Unit/Service/Transitions/StatusMoveTest.php
