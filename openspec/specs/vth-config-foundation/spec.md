---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# vth-config-foundation Specification

## Purpose
Establishes the foundational VTH configuration data through idempotent repair steps: declarative workflow templates for the three VTH case kinds (Omgevingsvergunning, Toezichtzaak, Handhavingszaak), the LHS enforcement matrix (48 cells on three axes) with its 16-cell behaviour by consequence grid, and nine realistic Dutch seed cases. A master repair step loads workflow templates, leges rule sets, beschikking templates, inspection checklists, the LHSO matrix, and seed cases in dependency order without creating duplicates on repeated runs.
## Requirements
### Requirement: VTH workflow template declarations

The system SHALL provide declarative workflow template JSON files for the three VTH case kinds (Omgevingsvergunning, Toezichtzaak, Handhavingszaak), each a valid OpenAPI 3.0 document with the `x-openregister` extension, defining status definitions, role definitions, document-type requirements, and transitions with guards.

**Spec ref**: REQ-VTH-001, REQ-VTH-002, REQ-VTH-003

#### Scenario: Omgevingsvergunning template declared

- **WHEN** the VTH config repair step runs
- **THEN** an Omgevingsvergunning workflow template SHALL be registered with statuses (Aanvraag ontvangen, In behandeling, Advies aangevraagd, Beschikking opgesteld, Verzonden, Verleend, Geweigerd, Ingetrokken, Afgehandeld), roles (Vergunningverlener, Juridisch adviseur, Administratief medewerker), and document-type requirements (Aanvraagformulier, Tekeningen, Beschikking)

#### Scenario: Toezichtzaak and Handhavingszaak templates declared

- **WHEN** the VTH config repair step runs
- **THEN** a Toezichtzaak template (statuses Geplande inspectie … Afgerond; roles Inspector, Coördinator toezicht, Rapporteur) and a Handhavingszaak template (statuses Onderzoek … Afgerond; roles Handhaver, Manager handhaving, Juridisch adviseur) SHALL be registered

### Requirement: LHSO matrix seed data

The `lhs-matrix` package SHALL seed, on every install and upgrade, one active enforcement matrix of 48 cells on three axes (severity: gering, aanzienlijk, ernstig; behaviour: goedwillend, onverschillig, calculerend, crimineel; actor type: burger, bedrijf, overheid, recidivist), each cell naming an intervention, and the 16 cells of the behaviour by consequence grid (behaviour row A–D × consequence column 1–4) that the enforcement recommendation reads, each carrying `behaviourRow`, `consequenceColumn`, `interventionStep` and `description`. An instance that already has an active matrix keeps it, and a grid cell the instance already holds is kept as it is.

**Spec ref**: REQ-VTH-003

#### Scenario: The matrix covers every combination of its three axes
@e2e exclude covered by tests/Unit/Settings/LhsMatrixGridTest.php::testTheGridIsComplete and tests/Unit/Settings/LhsMatrixGridTest.php::testEveryCellValueExistsOnItsAxis (phpunit): seed data of the package, read from the file

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** the active matrix SHALL hold one cell for each severity, behaviour and actor type, each naming an intervention (e.g. warning, herstelactie, last onder dwangsom)

#### Scenario: Sixteen grid cells loaded on install
@e2e exclude covered by tests/Unit/Settings/LhsInterventionTableMatchesGridTest.php::testTheTableAnswersWhatEachGridCellSays (phpunit): reads the 16 cells of `lhs-matrix/seed/cells.json` and checks each against the shipped decision table

- **WHEN** the Dossiq app is installed or upgraded
- **THEN** all 16 cells of the behaviour by consequence grid SHALL be queryable, each with its intervention step (e.g. Aanspreken / informeren)

#### Scenario: LHSO seed is idempotent
@e2e exclude covered by tests/Unit/Service/Enforcement/LhsMatrixDecisionTableMigratorTest.php::testARerunUpdatesTheExistingTable (phpunit)

- **WHEN** the LHSO repair step runs a second time
- **THEN** no duplicate matrix cells SHALL be created

### Requirement: VTH seed cases and master config repair step

The system SHALL provide 9 realistic Dutch seed cases (3 per VTH kind) and a master repair step that loads workflow templates, leges rule sets, beschikking templates, inspection checklists, the LHSO matrix, and the seed cases in dependency order, idempotently.

**Spec ref**: REQ-VTH-001, REQ-VTH-003, REQ-VTH-004

#### Scenario: Seed cases materialised and queryable

- **WHEN** the master VTH config repair step runs on a fresh install
- **THEN** 9 seed cases (Omgevingsvergunning, Toezichtzaak, Handhavingszaak) SHALL exist as structured OpenRegister data, queryable by zaaktype and status

#### Scenario: Master repair step is idempotent

- **WHEN** the master VTH config repair step runs twice
- **THEN** templates, LHSO cells, and seed cases SHALL NOT be duplicated, and templates SHALL be loaded before seed cases that reference them

