---
status: done
---

## Purpose

Provide VTH enforcement (handhaving) support in Dossiq based on the Landelijke Handhavingsstrategie (LHS): a configurable ernst x gedrag interventie matrix, an enforcement-action schema with dwangsom tracking and status lifecycle, a guided enforcement wizard, and a case-dashboard enforcement panel.

## Requirements

### Requirement: LHS matrix configuration

The system SHALL support configuring the Landelijke Handhavingsstrategie (LHS) 4x4 matrix (ernst x gedrag = interventie) as a decision table in OpenRegister, with a default national configuration and per-municipality customization. dossiq's VTH settings SHALL show which table is in use and link to it, as board DqVthSettings draws it; they SHALL NOT offer an editable grid of their own.

**Feature tier**: V1
**ZGW mapping**: Custom extension (no ZGW equivalent for LHS matrix)
**Standards**: Landelijke Handhavingsstrategie (Omgevingsdienst NL)

#### Scenario: Default LHS matrix on install
@e2e exclude covered in part by tests/Unit/Settings/LhsMatrixSeedTest.php::testTheShippedMatrixIsTheActiveNationalGrid and ::testACitizenGridRunsFromAWarningToAdministrativeCoercion (phpunit); the shipped seed has a cell per actor type (burger, bedrijf, overheid, recidivist) and intervention names that differ from the table below, so the table itself is not asserted

- **WHEN** the Dossiq app is installed with VTH seed data
- **THEN** the system SHALL create a default LHS matrix configuration with the national standard:
  | | Goedwillend | Onverschillig | Calculerend | Crimineel |
  |---|---|---|---|---|
  | Gering | Waarschuwing | Waarschuwing + herstel | Last onder dwangsom | PV + Last |
  | Aanzienlijk | Herstel | Last onder dwangsom | Last + PV | PV + Bestuursdwang |
  | Ernstig | Last onder dwangsom | Last + PV | PV + Bestuursdwang | PV + Bestuursdwang |

#### Scenario: Customize LHS matrix

- **WHEN** the beheerder navigates to Dossiq Admin > VTH Instellingen > Handhavingsstrategie
- **THEN** the system SHALL show the matrix ("Landelijke Handhavingsstrategie, 16 vakken"), the decision table in use with its version ("Handhavingsmatrix Zuiddrecht, versie 2 in OpenRegister"), who changed it last and when, and "Eerdere versies"
- **THEN** "Beslistabel openen in OpenRegister" SHALL open the decision table, where the beheerder sets each cell to an intervention type (Waarschuwing, Herstelactie, Last onder dwangsom, Last + PV, PV + Bestuursdwang, Bestuursdwang) and saves a new version
- **THEN** dossiq SHALL NOT show an editable grid or a save button for the matrix

### Requirement: Enforcement action schema

The system SHALL store enforcement actions as `enforcementAction` objects in OpenRegister with LHS classification, dwangsom tracking, and status lifecycle.

**Feature tier**: V1
**Schema.org**: schema:LegalForceStatus (enforcement status)

#### Scenario: Create enforcement action from LHS classification

- **WHEN** a behandelaar classifies a constatering with ernst="aanzienlijk" and gedrag="onverschillig"
- **THEN** the system SHALL look up the LHS matrix and suggest interventie "Last onder dwangsom"
- **THEN** the system SHALL create a `enforcementAction` record with: case (reference), type (from LHS lookup), ernst, gedrag, interventie, status="opgelegd"
- **THEN** the behandelaar SHALL be able to override the suggestion with documented reasoning stored in the audit trail

@e2e exclude covered in part by tests/Unit/Settings/LhsMatrixSeedTest.php::testAConsiderableViolationByAnIndifferentCompanyGetsAPenaltyPaymentOrder (phpunit: the shipped matrix answers `aanzienlijk` and `onverschillig` with a penalty-payment order for a company or government body, and with one answer per classification). Not asserted: the `enforcementAction` record, its status and the override with reasoning

#### Scenario: Dwangsom tracking

- **WHEN** a handhavingsactie of type "last_onder_dwangsom" is created
- **THEN** the record SHALL include: dwangsomBedrag (per overtreding), dwangsomMaximaal (maximum total), begunstigingstermijn (days)
- **THEN** when the begunstigingstermijn expires, the system SHALL create a task "Hercontrole uitvoeren"
- **THEN** if the overtreding persists, the system SHALL support recording a verbeuring with amount and date, updating status to "verbeurd"

#### Scenario: Enforcement status lifecycle
@e2e exclude covered in part by tests/Unit/Settings/EnforcementActionLifecycleTest.php (phpunit); the register declares the lifecycle (the final status is named withdrawn, not ingetrokken), and recording each change in the case timeline is OpenRegister's audit trail, not tested here

- **WHEN** a handhavingsactie is created
- **THEN** the status SHALL follow the lifecycle: opgelegd -> verbeurd -> geeffectueerd | ingetrokken
- **THEN** each status change SHALL be recorded in the case timeline

### Requirement: Enforcement wizard

The system SHALL provide a guided wizard UI for creating enforcement actions based on LHS matrix classification.

**Feature tier**: V1

#### Scenario: Step 1 - Classification

- **WHEN** the behandelaar clicks "Handhaving starten" on a case with a constatering
- **THEN** the wizard SHALL display step 1: "Classificatie"
- **THEN** the wizard SHALL present two selectors: ernst (gering/aanzienlijk/ernstig) and gedrag (goedwillend/onverschillig/calculerend/crimineel)
- **THEN** selecting both SHALL immediately show the suggested interventie from the LHS matrix

#### Scenario: Step 2 - Intervention details

- **WHEN** the behandelaar confirms or overrides the suggested interventie
- **THEN** the wizard SHALL display step 2: "Interventiedetails"
- **THEN** for "Last onder dwangsom" the form SHALL include: dwangsomBedrag, dwangsomMaximaal, begunstigingstermijn (days)
- **THEN** for "Bestuursdwang" the form SHALL include: effectueringsDatum, kostenraming

#### Scenario: Step 3 - Vooraankondiging

- **WHEN** the behandelaar completes the intervention details
- **THEN** the wizard SHALL display step 3: "Vooraankondiging"
- **THEN** the system SHALL offer to generate a vooraankondigingsbrief (placeholder for Docudesk integration)
- **THEN** the wizard SHALL set a zienswijzetermijn (default 2 weeks, configurable)

#### Scenario: Wizard creates enforcement records

- **WHEN** the behandelaar completes the wizard
- **THEN** the system SHALL create: handhavingsactie record, vooraankondiging document link, zienswijze task with deadline
- **THEN** the case workflow SHALL advance to the "Vooraankondiging" step

#### Scenario: The wizard is configuration

- **WHEN** a case of the category Toezicht en handhaving is open
- **THEN** the More menu SHALL offer Start enforcement, a generic RecordStepsDialog whose steps, fields, prefill and follow-up task come from the action in the manifest
- **THEN** the wizard SHALL start from the case's LHS recommendation when it has one
- **THEN** finishing SHALL write the handhavingsactie and the task to assess the view, due at the end of the term

### Requirement: Enforcement panel on case dashboard

The system SHALL display an enforcement panel on the case dashboard for Handhaving case types.

**Feature tier**: V1

#### Scenario: Display enforcement status

- **WHEN** a user views the case dashboard for a Handhavingszaak
- **THEN** the "Handhaving" panel SHALL show: LHS classification (ernst x gedrag), interventie type, current enforcement status
- **THEN** for dwangsom: the panel SHALL show bedrag per overtreding, maximum, begunstigingstermijn countdown, total verbeurd amount
- **THEN** the timeline SHALL show all enforcement actions in chronological order

#### Scenario: The card moves an action through its lifecycle

- **WHEN** a user views the Enforcement on the case card of a case of the category Toezicht en handhaving
- **THEN** each action SHALL show its kind, amounts and state
- **THEN** Record forfeiture, Execute and Withdraw the order SHALL run the handhavingsactie lifecycle's transitions, each only from the states that allow it

### Requirement: The default LHS matrix ships as a case definition package

The app SHALL ship the default matrix of the Landelijke Handhavingsstrategie and the 16 cells of its behaviour by consequence grid as the case definition package `lhs-matrix`, `install: auto`. The installer SHALL recognise an existing matrix by `active` being true, whatever its name, and SHALL NOT write a second active matrix. The installer SHALL recognise an existing grid cell by its `behaviourRow` and `consequenceColumn` together, and SHALL leave that cell as it is.

#### Scenario: A clean install has one active matrix
@e2e tests/e2e/packages/lhs-matrix.spec.ts

- **GIVEN** a clean instance after install
- **WHEN** an enforcement officer reads the matrices
- **THEN** exactly one matrix SHALL be active
- **AND** it SHALL hold cells

#### Scenario: An instance with its own active matrix gets no second one
@e2e tests/e2e/packages/lhs-matrix.spec.ts

- **GIVEN** an instance whose administrator replaced the default matrix with an active matrix under another name
- **WHEN** the upgrade installs the `lhs-matrix` package
- **THEN** exactly one matrix SHALL be active
- **AND** it SHALL be the administrator's

#### Scenario: The grid has one cell for each row and column
@e2e tests/e2e/packages/lhs-matrix.spec.ts

- **GIVEN** an instance with the `lhs-matrix` package installed
- **WHEN** an enforcement officer reads the grid
- **THEN** each of the rows A to D and the columns 1 to 4 SHALL have exactly one cell
- **AND** the lookup for a row and a column SHALL name an intervention

### Requirement: The LHS intervention table ships as a case definition package

The app SHALL ship the intervention table of the Landelijke Handhavingsstrategie as the case definition package `lhs-intervention`, `install: auto`. The package SHALL write the table into OpenRegister's `decision-tables` register under the key `dossiq.lhs-intervention`. The shipped table SHALL answer, for each of the 16 positions, the `interventionStep` and the `description` of the shipped grid cell at that position, so that a lookup that reads the table gives the recommendation the grid gave. The installer SHALL recognise an existing table by that key and SHALL leave it as it is. On an OpenRegister that does not hold the `decision-tables` register the installer SHALL refuse the package, name `openregister:decision-table`, and write nothing.

#### Scenario: The intervention table is in OpenRegister under its key
@e2e tests/e2e/packages/lhs-intervention.spec.ts

- **GIVEN** an instance with the `lhs-intervention` package installed
- **WHEN** an administrator looks up the decision table with key `dossiq.lhs-intervention` in OpenRegister
- **THEN** exactly one table SHALL exist
- **AND** it SHALL hold one rule for each of the rows A to D and the columns 1 to 4

#### Scenario: The table answers what the grid cell says
@e2e exclude covered by tests/Unit/Settings/LhsInterventionTableMatchesGridTest.php::testTheTableAnswersWhatEachGridCellSays (phpunit)

- **GIVEN** the shipped `lhs-matrix` and `lhs-intervention` packages
- **WHEN** the intervention table is evaluated for a behaviour row and a consequence column
- **THEN** it SHALL answer the `interventionStep` of the grid cell for that row and column
- **AND** it SHALL answer that cell's `description`

#### Scenario: OpenRegister has no decision-tables register

- @e2e exclude covered by tests/Unit/Service/CaseDefinition/PackageCapabilitiesTest.php (phpunit)

- **GIVEN** an OpenRegister that does not ship the `decision-tables` register
- **WHEN** the installer installs the `lhs-intervention` package
- **THEN** the outcome SHALL be refused, naming `openregister:decision-table`
- **AND** no row SHALL be written

### Requirement: A handler asks the case type's decision table for advice on the case (REQ-LHS-CASE-01)

On a case whose case type names an advice decision table, the case page SHALL offer an action that collects the inputs the table declares (for the enforcement strategy: severity, behaviour and actor type), asks the table for a recommendation and shows it. The handler SHALL either accept the recommendation or choose another outcome with a mandatory reason. The choice SHALL be stored as its own object linked from the case, naming who decided, when, the recommendation, the chosen outcome and the reason.

#### Scenario: The handler accepts the recommended intervention

- **GIVEN** a handhavingszaak whose case type names the enforcement decision table
- **WHEN** the handler enters severity "ernstig", behaviour "calculerend" and actor type "bedrijf" and accepts the advice
- **THEN** the recommendation SHALL be stored and linked from the case with outcome equal to the recommendation
- **AND** the case's decisions widget SHALL list it
- @e2e tests/e2e/decision-table-advice.spec.ts

#### Scenario: An override needs a reason

- **GIVEN** a recommendation shown for a case
- **WHEN** the handler picks a different intervention without a reason
- **THEN** saving SHALL be refused with "Geef een reden voor de afwijking"
- @e2e tests/e2e/decision-table-advice.spec.ts

#### Scenario: A case type without a decision table shows no action

- **GIVEN** a case whose case type names no advice decision table
- **WHEN** the case page renders
- **THEN** the advice action SHALL NOT be shown
- @e2e tests/e2e/decision-table-advice.spec.ts

### Requirement: The violation says whether it is legalised

On an enforcement advice, the card "The violation" SHALL say whether the violation is legalised. Nobody types it: it SHALL be derived from the cases linked to the enforcement case. A linked case counts as an application when its case type `legalisesViolations`. While that case has no result the answer SHALL be "No, an application is pending"; closed with a result whose result type `grantsRequest` it SHALL be "Yes, the permit was granted"; closed with any other result "No, the application was refused". With no such linked case it SHALL be "No, no application filed". When several applications are linked, legalised SHALL win over pending, and pending over refused. The card SHALL name the application by its case number, linked to the case. The answer comes from `GET /api/lhs/recommendations/{id}/violation`, which SHALL answer only a reader of the advice's case (404 otherwise).

#### Scenario: No application filed
@e2e exclude derived server-side; pinned by tests/Unit/Service/Enforcement/CaseLegalisationTest.php, a browser run needs an example set with a linked permit case

- **GIVEN** an enforcement case with no linked case of a type that legalises violations
- **WHEN** the handler opens its advice
- **THEN** "The violation" SHALL read "Legalised: No, no application filed"

#### Scenario: A permit application is pending
@e2e exclude derived server-side; pinned by tests/Unit/Service/Enforcement/CaseLegalisationTest.php

- **GIVEN** the enforcement case is linked to an open case of a type that legalises violations, number 2026-0042
- **WHEN** the handler opens its advice
- **THEN** "The violation" SHALL read "Legalised: No, an application is pending" and "Application: 2026-0042", linked to that case

#### Scenario: The permit was granted
@e2e exclude derived server-side; pinned by tests/Unit/Service/Enforcement/CaseLegalisationTest.php

- **GIVEN** that application closed with a result whose result type grants the request
- **WHEN** the handler opens the advice
- **THEN** "The violation" SHALL read "Legalised: Yes, the permit was granted"

#### Scenario: A reader of another case learns nothing
@e2e exclude covered by tests/Unit/Controller/ViolationFactsControllerTest.php::testACaseTheCallerMayNotReadAnswersNotFound (phpunit)

- **GIVEN** a user who may not read the enforcement case
- **WHEN** they ask `GET /api/lhs/recommendations/{id}/violation`
- **THEN** the answer SHALL be 404
