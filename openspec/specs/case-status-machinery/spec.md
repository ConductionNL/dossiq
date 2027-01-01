# case-status-machinery Specification

## Purpose

One write path decides a case's status. The lifecycle is declared on the schema
and driven by OpenRegister's transition engine, so dossiq keeps no second state
machine of its own. A declared lifecycle, its enum and the service that reads it
must agree.

## Requirements

### Requirement: one write path for case status

`case.status` MUST change only through OpenRegister's lifecycle engine, which
reads the case's routes from its workflow template. No dossiq class may perform
a status move of its own; the administrator's free-form move is the one
exception, and only while ADR-005 names it.

#### Scenario: no second entry point to the transition engine
@e2e exclude covered by tests/Unit/Service/LocalStatusMachineryTest.php::testNoRetiredMachineryClassExists (phpunit)

- GIVEN the tree after this change
- WHEN `lib/` is scanned for the retired classes
- THEN `WorkflowEngineService`, `StatusTransitionService` and `CaseActionProvider` do not exist as files
- AND the scanner test fails naming any file that brings one back

LocalStatusMachineryTest.

### Requirement: no dead local state machines

A status machine whose states cannot occur in stored data (a literal
vocabulary written against a reference-valued field, or a scan whose
filter can never match) is dead machinery and MUST be removed rather
than migrated. The vergadering case machine
(`VergaderingCaseService`, `VergaderingDeadlineJob`) is retired under
this rule.

#### Scenario: the vergadering machine stays retired
@e2e exclude covered by tests/Unit/Service/LocalStatusMachineryTest.php::testNoRetiredMachineryClassExists + ::testNoVergaderingJobIsRegistered (phpunit)

- GIVEN the tree after this change
- WHEN `lib/` is scanned for the retired classes
- THEN `VergaderingCaseService` and `VergaderingDeadlineJob` do not
  exist as files
- AND `appinfo/info.xml` registers no vergadering background job

LocalStatusMachineryTest; the retired UI surface is already asserted by
tests/e2e/spec-coverage/retired-surfaces.spec.ts.

### Requirement: a declared lifecycle agrees with its enum and its service

Every `x-openregister-lifecycle` a dossiq schema declares MUST use the
object-form dialect OR validates (`field`, `initial`, `transitions`,
`final`), MUST name only states of the field's enum, and where an
app-side transition table exists for the same object it MUST agree with
the declaration edge for edge. The complaint lifecycle is rewritten
under this rule in both register manifests; since `ComplaintService`
retired (complaints-are-a-case-type 3.2) no app-side table exists for it.

#### Scenario: the complaint declaration mirrors the service table
@e2e exclude covered by tests/Unit/Service/LocalStatusMachineryTest.php::testTheComplaintLifecycleNamesOnlyEnumStates (phpunit)

- GIVEN the complaint schema in `dossiq_register.json` and
  `dossiq_mock_register.json`
- WHEN the declared transitions are read
- THEN the lifecycle declares at least one transition
- AND every declared state is a member of the status enum


### Requirement: the transition-table census is closed

Every transition-table constant under `lib/` (`const *TRANSITIONS =`,
`const *VALID_STATUSES =`) MUST sit in the scanner's closed allowlist
with the reason it may exist (domain machine, staged thinning, or
another change's ownership). A new file declaring one fails the suite
naming itself.

#### Scenario: a new local status machine cannot ship quietly
@e2e exclude covered by tests/Unit/Service/LocalStatusMachineryTest.php::testNoFileDeclaresATableOutsideTheAllowlist (phpunit)

- GIVEN a new file under `lib/` declaring a transition-table constant
- WHEN the unit suite runs
- THEN `LocalStatusMachineryTest` fails naming the file
- AND the failure message says where status sequencing belongs

LocalStatusMachineryTest.

### Requirement: A hidden status is hidden everywhere work is counted (REQ-LIFE-01)

`statusType.hiddenInLists`, through the calculated
`case.statusHiddenInLists`, SHALL be honoured by every lens of the Cases
index, the Queue page, My Work, the open counts and the dashboard tiles.
It SHALL NOT remove a case from search, from its own page, or from a list
a person explicitly filtered onto that status.

#### Scenario: the Overdue chip honours it too
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** three overdue cases in a status marked hidden
- **WHEN** a handler opens the Overdue lens
- **THEN** those three cases SHALL NOT be listed

#### Scenario: the counts agree with the list
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** cases in a hidden status
- **WHEN** the open count and the dashboard tiles are read
- **THEN** they SHALL NOT be counted

#### Scenario: My Work and the Queue honour it
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case assigned to a handler in a hidden status
- **WHEN** that handler opens My Work and the Queue
- **THEN** the case SHALL appear in neither

#### Scenario: a hidden case is still findable
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case in a hidden status
- **WHEN** a handler searches for its number
- **THEN** it SHALL be found
- **AND** its page SHALL open

#### Scenario: asking for the status shows them

- **GIVEN** a hidden status
- **WHEN** a handler filters the list onto that status
- **THEN** its cases SHALL be listed

### Requirement: Every declared display flag has a reader, directly or through a calculation (REQ-LIFE-02)

Every display flag declared on a dossiq schema SHALL be read by at least
one query, store or component, either directly or through a property
declared as calculated from it, or SHALL carry an entry in a
reason-bearing allowlist. A structural test SHALL follow the declared
calculation rather than matching the flag's name. It SHALL fail when a
declared flag has no reader and no allowlist entry, and SHALL fail when an
allowlisted flag gains a reader without its entry being removed.

#### Scenario: a flag read through its calculated mirror passes
@e2e exclude covered by tests/Unit/Architecture/DeclaredDisplayFlagHasReaderTest.php::testTheStatusFlagIsReadThroughItsCalculatedMirror (phpunit)

- **GIVEN** a flag no code names directly
- **WHEN** a property calculated from it is filtered on
- **THEN** the structural test SHALL pass

#### Scenario: a control nobody reads fails the build
@e2e exclude covered by tests/Unit/Architecture/DeclaredDisplayFlagHasReaderTest.php::testAControlNobodyReadsIsFound (phpunit)

- **GIVEN** a new display flag on a schema
- **WHEN** nothing reads it, nothing is calculated from it, and it is not allowlisted
- **THEN** the structural test SHALL fail
- **AND** it SHALL name the flag and the schema

#### Scenario: an allowlisted flag that gained a reader is caught
@e2e exclude covered by tests/Unit/Architecture/DeclaredDisplayFlagHasReaderTest.php::testNoAllowlistEntrySurvivesItsReader (phpunit)

- **GIVEN** an allowlisted flag
- **WHEN** a reader is added and the entry is left
- **THEN** the structural test SHALL fail

### Requirement: A case type may give its status to the process (REQ-LIFE-03)

A case type SHALL declare whether its status is owned by the process. Where
it is, a status SHALL only be set through a transition, and a direct write
of the status field SHALL be refused with a 4xx carrying `{message, error}`
naming the rule. A case type declaring process ownership whose process
cannot be resolved SHALL refuse the direct write rather than allow it.

#### Scenario: a hand-set status is refused where the process owns it
@e2e exclude covered by tests/Unit/Service/ProcessOwnedStatusTest.php::testAHandSetStatusIsRefusedWhereTheProcessOwnsIt (phpunit)
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case type declaring process-owned status
- **WHEN** a handler writes the status field directly
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the rule

#### Scenario: the transition still moves it
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** the same case type
- **WHEN** a handler performs a declared transition
- **THEN** the status SHALL move

#### Scenario: a case type that does not declare it keeps today's behaviour
@e2e exclude covered by tests/Unit/Service/ProcessOwnedStatusTest.php::testACaseTypeWithoutTheDeclarationAcceptsAHandSet (phpunit)

- **GIVEN** a case type without the declaration
- **WHEN** a handler sets the status
- **THEN** it SHALL be accepted

#### Scenario: an unresolvable process fails closed
@e2e exclude covered by tests/Unit/Service/ProcessOwnedStatusTest.php::testAnUnresolvableProcessFailsClosed (phpunit)

- **GIVEN** a case type declaring process-owned status whose process is missing
- **WHEN** a handler writes the status directly
- **THEN** it SHALL be refused

### Requirement: A case type may close a case after declared silence (REQ-LIFE-04)

A case type MAY opt in to closing a case after a period of no activity. The default SHALL be off, and a declared period on its own SHALL NOT switch it on: only `autoCloseOnSilence = true` does. Before the close, the applicant SHALL be told it is coming, through the declared automatic moments. The close SHALL record that the product performed it, the period declared, and the last activity it counted from. The sweep SHALL run as the background service account, and that account SHALL abort only cases of a case type that opted in. It SHALL NOT finish or archive a case. OpenRegister cannot scope a grant on the case schema per case type, so dossiq SHALL enforce this in its role gate, before the administrator bypass.

#### Scenario: a bezwaar waiting on the indiener does not sit open forever
@e2e exclude covered by tests/Unit/Service/Lifecycle/SilenceCloseServiceTest.php::testSilentForThePeriodCloses and tests/Unit/Service/Lifecycle/SilenceCloseServiceTest.php::testCloseAbortsThenRecordsTheAutoClose (phpunit)
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case type that opted in and declares 60 days of silence
- **WHEN** a case has had no activity for 60 days
- **THEN** it SHALL be closed, by the background service account
- **AND** the close SHALL record that the product did it

#### Scenario: the applicant is warned first
@e2e exclude covered by tests/Unit/BackgroundJob/AutoCloseOnSilenceJobTest.php::testTheApplicantIsWarnedFirst (phpunit)
@e2e tests/e2e/lifecycle-acts-on-the-case.spec.ts

- **GIVEN** a case of an opted-in case type approaching its declared silence period
- **WHEN** the warning moment is reached
- **THEN** the applicant SHALL be told the case will close

#### Scenario: off by default
@e2e exclude covered by tests/Unit/BackgroundJob/AutoCloseOnSilenceJobTest.php::testOffByDefault (phpunit)

- **GIVEN** a case type with no declaration
- **WHEN** a case has had no activity for a year
- **THEN** it SHALL NOT be closed

#### Scenario: a period without the opt-in closes nothing after an upgrade
@e2e exclude a cron sweep with no browser gesture; covered by AutoCloseOnSilenceJobServiceAccountTest::testACaseTypeThatDidNotOptInClosesNothing and the live check in the PR

- **GIVEN** an existing case type that declares 30 days of silence and no `autoCloseOnSilence`
- **WHEN** the sweep runs after the upgrade on a case silent for 40 days
- **THEN** the case SHALL NOT be closed
- **AND** no warning SHALL be written

#### Scenario: the background account aborts only an opted-in case type
@e2e exclude a role check with no browser gesture; covered by AutoCloseOnSilenceJobServiceAccountTest::testTheAccountMayAbortOnlyAnOptedInCaseType

- **GIVEN** the background service account as the acting user
- **WHEN** it asks to abort a case of a case type that did not opt in, or to finish or archive any case
- **THEN** the act SHALL be refused

### Requirement: a case moves only along its own template's routes (REQ-CSE-01)

The `case` schema's `x-openregister-lifecycle` MUST declare `edges` over
`workflowTemplate`: the case's pinned template when it names one, otherwise the
one active template of its case type and route. A status write that is not an
edge out of the current status MUST be refused by OpenRegister, and a case that
resolves to no template or to two MUST NOT move.

#### Scenario: a listed edge moves the case
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceEnforcementTest.php::testAListedEdgeWritesOneRecordNamingTheHandlerAndTheEdge and ::testMemberMovesTheCaseAndItsActionsAreDispatched (phpunit): the move saves the case in the target status and writes one status record naming the handler and both ends of the edge

- GIVEN a case in status Ontvangen whose template lists an edge Ontvangen to In behandeling
- WHEN a handler allowed by that edge performs it
- THEN the case is In behandeling
- AND one case status record names the handler and the edge

#### Scenario: an off-route write is refused

- GIVEN a case in status Ontvangen whose template has no edge to Afgehandeld
- WHEN a client writes status Afgehandeld on the case
- THEN OpenRegister refuses the write with `lifecycle-invalid-transition`
- AND the case stays Ontvangen

#### Scenario: a case on an older template version keeps its routes

- GIVEN a case pinned to version 3 of its template while version 4 is active
- WHEN the available moves are read
- THEN they are version 3's edges out of the current status

### Requirement: a refused or withheld move keeps its reason (REQ-CSE-02)

`CaseEdgeGuard` MUST run the checks dossiq ran before a move, in the same order
(roles and routing rule, `requiresSettled`, `notPerformedBy`, typed guards,
capacity), and MUST answer the first refusal with the reason a handler read
before this change.

#### Scenario: an unsettled dependency withholds the move with its reason
@e2e exclude covered in part by tests/Unit/Service/Obligations/TransitionPreconditionTest.php::testAnOpenAdviceRequestWithholdsTheClosingTransition and ::testSettlingTheDependencyRestoresTheTransition (an open dependency withholds the transition and settling it restores it, with the reason naming the dependency); performing the withheld edge anyway is not asserted here (phpunit)

- GIVEN an edge that requires the obligation "Zienswijze" to be settled
- AND the obligation is open
- WHEN the case page lists the moves
- THEN the edge is shown withheld with the reason the template declares
- AND performing it anyway is refused with that reason

#### Scenario: a move after a failing automatic action reports it
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceFailedActionsTest.php::testExecuteAnswersPartialAndNamesTheFailedActions (the move is recorded, not rolled back, and the answer is `partial` naming the failed actions) and tests/e2e/transition-actions-did-not-run.spec.ts (the dialog closes, the page shows the new status and a warning says how many actions did not run) (phpunit, playwright)

- GIVEN an edge whose automatic action sendEmail fails
- WHEN the handler performs the edge
- THEN the case moves
- AND the response names the action that did not run (REQ-STE-14)
