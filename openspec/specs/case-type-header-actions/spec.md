# case-type-header-actions Specification

## Purpose
A case type names which of the case page's header actions lead its cases and which one is the primary button, as data in its own configuration. Archived from change case-type-declares-its-header-actions.

## Requirements

### Requirement: A case type declares the header row of its cases

A case type SHALL be able to declare, in its own configuration, which of the case page's declared header actions lead its cases' header (`headerActions`, in order) and which one is the primary button (`primaryAction`). The case page SHALL draw that row for every case of the type. A case type that declares neither SHALL keep the page's default row. An action the case type names but the page does not declare, or whose own visibility condition fails for the reader, SHALL be left out; the declaration SHALL never make an action available to a reader the action itself refuses.

#### Scenario: A declared row leads the header
@e2e exclude covered in part by tests/vitest/caseTypeHeaderActions.spec.js ("reads the case type's header actions first, then its quick actions", 'reads the primary button from the case type'): the case page reads the row and the primary button from the case type; the order the buttons render in belongs to nextcloud-vue and is not asserted here (vitest)

- **GIVEN** a case type whose configuration declares `headerActions` ["schedule-hearing", "edit"] and `primaryAction` "record-finding"
- **AND** a case of that type the reader may edit
- **WHEN** the reader opens the case
- **THEN** the header SHALL show Schedule hearing, then Edit, then Record finding as the primary button
- **AND** the other header actions SHALL stay under More

#### Scenario: Nothing declared keeps the default row
@e2e exclude a manifest declaration read; covered by tests/vitest/caseTypeHeaderActions.spec.js ("keeps the page's own row for a case type that declares nothing") (vitest)

- **GIVEN** a case type that declares no `headerActions`
- **WHEN** the reader opens a case of that type
- **THEN** the header SHALL show the page's default row (Message, Document, Record contact, Edit, More)

#### Scenario: The declaration cannot widen who may act
@e2e exclude covered in part by tests/vitest/caseTypeHeaderActions.spec.js::reads the primary button from the case type (vitest): the case page takes its primary button from the case type's `primaryAction`, and the test fails when the page stops reading it. The case type only names a key; the action keeps its own `visibleWhen` in src/manifest.json (for record-finding: the case type declares verdicts and the case is not archived), and the library's CnDetailPage keeps a named action hidden when that condition fails, tested in nextcloud-vue tests/components/CnDetailPageHeaderRowFromRecord.spec.js::keeps the stage primary when the named action is hidden by its own visibleWhen

- **GIVEN** a case type that names "record-finding" as its primary action
- **AND** a reader for whom that action's own visibility condition fails
- **WHEN** the reader opens a case of that type
- **THEN** the header SHALL NOT show Record finding

### Requirement: The shipped complaint and grant types declare the boards' rows

The complaint case type and the grant case type in the shipped register SHALL declare the header rows boards DqComplaints and DqGrant draw, as data in the register seed.

#### Scenario: A complaint shows the board's row
@e2e exclude covered by tests/vitest/caseTypeHeaderActsPayAdvanceRecordFinding.spec.js ("lead the complaint type with the hearing and Record finding, its verdicts declared and the Oordeel card on the finding") (vitest)

- **GIVEN** the shipped complaint case type
- **WHEN** a handler opens a complaint
- **THEN** the header SHALL show Schedule hearing and Edit, with Record finding as the primary button

#### Scenario: A grant shows the board's row
@e2e exclude covered by tests/vitest/caseTypeHeaderActsPayAdvanceRecordFinding.spec.js ("lead the grant type with Pay an advance and Adopt, without Amend decision") (vitest)

- **GIVEN** the shipped grant case type
- **WHEN** a handler opens a grant case
- **THEN** the header SHALL show Pay advance and Edit, with Adopt as the primary button
- **AND** Amend decision SHALL NOT be in the row until decidiq owns besluit amendments (decision 2026-11-30; board DqGrant amended to match)

#### Scenario: Paying an advance raises the next instalment once
@e2e exclude covered by tests/Unit/Service/Money/PaymentScheduleRaiserTest.php::testAnAdvanceRaisesTheEarliestOpenInstalmentNowAndSavesIt, ::testTheDailyRunDoesNotRaiseAnAdvancedInstalmentAgain and ::testAnAdvanceWithNothingOpenAnswersNull, and tests/Unit/Controller/PaymentScheduleControllerTest.php::testPayingAnAdvanceRaisesTheNextInstalment and ::testACaseWithNothingLeftToPayAnswersConflict (phpunit)

- **GIVEN** a grant case whose decision has an unpaid instalment planned for a later date, with an amount and no unmet condition
- **WHEN** the handler chooses Pay advance
- **THEN** that instalment SHALL be raised with finance today through the same path as the daily payment run
- **AND** the daily run SHALL NOT raise it a second time
- **AND** a case with no such instalment SHALL be told there is nothing left to pay in advance

#### Scenario: Recording a finding keeps it on the case
@e2e exclude covered by tests/Unit/Service/Finding/FindingRecorderTest.php::testADeclaredVerdictIsStoredAsItsOwnRecordOnTheCase (a new finding record on the case with who and when, and the case itself is not saved, so it stays open), ::testAnUndeclaredVerdictIsRefused and ::testAnEmptyMotivationIsRefused, and tests/vitest/caseTypeHeaderActsPayAdvanceRecordFinding.spec.js ('reads its rows from the newest record, never from the case': the Verdict card shows the newest finding) (phpunit, vitest)

- **GIVEN** a complaint whose case type declares the verdicts upheld, partly upheld and dismissed
- **WHEN** the handler records a finding with a verdict and a motivation
- **THEN** the finding SHALL be stored as its own record on the case, with who recorded it and when
- **AND** the Verdict card SHALL show the newest finding
- **AND** the case SHALL stay open, its result picked when it is closed
- **AND** a verdict the case type does not declare, or an empty motivation, SHALL be refused

#### Scenario: The complaint's Verdict card names the reply letter that waits on the verdict

- **GIVEN** a complaint without a finding (board DqComplaints, Oordeel)
- **WHEN** a handler opens it
- **THEN** the card SHALL offer the verdicts inline and SHALL NOT show the finding's empty facts
- **AND** it SHALL show the muted Antwoordbrief line (made from the template Antwoord op klacht once the verdict is approved) and a disabled Antwoordbrief maken button

### Requirement: A case type's transition actions are edges of its active flow

Every `transitionActions` entry a shipped case type declares with a `to` SHALL be the target of
an edge in the one active workflow definition the case schema's `edges` block selects for that
case type on its default route. A shipped case type whose actions no edge reaches SHALL fail
the unit suite, because OpenRegister never offers such a move and the button never appears.

#### Scenario: A registration case in Beoordeling shows its three actions
@e2e exclude covered by tests/Unit/Settings/TransitionActionsAreFlowEdgesTest.php::testARegistrationInBeoordelingOffersItsThreeActions (phpunit)

- **GIVEN** the registration case type of a sole proprietorship with its shipped flow
- **AND** a case in the status Beoordeling, read by its handler
- **WHEN** the edges block selects the case type's flow
- **THEN** the status SHALL have exactly three outgoing edges
- **AND** their targets SHALL be those of Aanvulling vragen, Weigeren and Inschrijving bevestigen

#### Scenario: An action no edge reaches fails the suite
@e2e exclude covered by tests/Unit/Settings/TransitionActionsAreFlowEdgesTest.php::testEveryTransitionActionIsAnEdgeOfItsFlow (phpunit)

- **GIVEN** a shipped case type whose transition action moves to a status no edge of its flow reaches
- **WHEN** the unit suite runs
- **THEN** it SHALL fail and name the case type and the action
