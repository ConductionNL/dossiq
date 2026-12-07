# case-type-header-actions Specification

## Purpose
A case type names which of the case page's header actions lead its cases and which one is the primary button, as data in its own configuration. Archived from change case-type-declares-its-header-actions.

## Requirements

### Requirement: A case type declares the header row of its cases

A case type SHALL be able to declare, in its own configuration, which of the case page's declared header actions lead its cases' header (`headerActions`, in order) and which one is the primary button (`primaryAction`). The case page SHALL draw that row for every case of the type. A case type that declares neither SHALL keep the page's default row. An action the case type names but the page does not declare, or whose own visibility condition fails for the reader, SHALL be left out; the declaration SHALL never make an action available to a reader the action itself refuses.

#### Scenario: A declared row leads the header

- **GIVEN** a case type whose configuration declares `headerActions` ["schedule-hearing", "edit"] and `primaryAction` "record-finding"
- **AND** a case of that type the reader may edit
- **WHEN** the reader opens the case
- **THEN** the header SHALL show Schedule hearing, then Edit, then Record finding as the primary button
- **AND** the other header actions SHALL stay under More

#### Scenario: Nothing declared keeps the default row

- **GIVEN** a case type that declares no `headerActions`
- **WHEN** the reader opens a case of that type
- **THEN** the header SHALL show the page's default row (Message, Document, Record contact, Edit, More)

#### Scenario: The declaration cannot widen who may act

- **GIVEN** a case type that names "record-finding" as its primary action
- **AND** a reader for whom that action's own visibility condition fails
- **WHEN** the reader opens a case of that type
- **THEN** the header SHALL NOT show Record finding

### Requirement: The shipped complaint and grant types declare the boards' rows

The complaint case type and the grant case type in the shipped register SHALL declare the header rows boards DqComplaints and DqGrant draw, as data in the register seed.

#### Scenario: A complaint shows the board's row

- **GIVEN** the shipped complaint case type
- **WHEN** a handler opens a complaint
- **THEN** the header SHALL show Schedule hearing and Edit, with Record finding as the primary button

#### Scenario: A grant shows the board's row

- **GIVEN** the shipped grant case type
- **WHEN** a handler opens a grant case
- **THEN** the header SHALL show Pay advance and Edit, with Adopt as the primary button
- **AND** Amend decision SHALL NOT be in the row until decidiq owns besluit amendments (decision 2026-11-30; board DqGrant amended to match)

#### Scenario: Paying an advance raises the next instalment once

- **GIVEN** a grant case whose decision has an unpaid instalment planned for a later date, with an amount and no unmet condition
- **WHEN** the handler chooses Pay advance
- **THEN** that instalment SHALL be raised with finance today through the same path as the daily payment run
- **AND** the daily run SHALL NOT raise it a second time
- **AND** a case with no such instalment SHALL be told there is nothing left to pay in advance

#### Scenario: Recording a finding keeps it on the case

- **GIVEN** a complaint whose case type declares the verdicts upheld, partly upheld and dismissed
- **WHEN** the handler records a finding with a verdict and a motivation
- **THEN** the finding SHALL be stored as its own record on the case, with who recorded it and when
- **AND** the Verdict card SHALL show the newest finding
- **AND** the case SHALL stay open, its result picked when it is closed
- **AND** a verdict the case type does not declare, or an empty motivation, SHALL be refused

#### Scenario: The complaint's Verdict card is the board's inline choice

- **GIVEN** the shipped complaint case type, whose Oordeel section declares `choice: finding` (board DqComplaints)
- **WHEN** a handler opens a complaint
- **THEN** the card SHALL show the verdicts Gegrond, Deels gegrond, Ongegrond and Niet-ontvankelijk as one radio group, each with its hint, the newest finding's verdict chosen
- **AND** picking a verdict SHALL ask for the motivation and record it as a finding through the same route as Record finding; a refusal SHALL stay in the card with its reason
- **AND** the card SHALL show the Antwoordbrief line and a disabled Antwoordbrief maken button, until the reply letter is made from the approved verdict
