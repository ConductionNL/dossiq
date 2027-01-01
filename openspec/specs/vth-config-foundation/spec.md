---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# vth-config-foundation Specification

## Purpose
Seeds the enforcement matrix of the Landelijke Handhavingsstrategie through the `lhs-matrix` package: one active matrix of 48 cells on three axes and the 16-cell behaviour by consequence grid the enforcement recommendation reads, idempotently on every install and upgrade. The VTH case types, flows and checklists are the `vth` package (see vth-workflow-templates).
## Requirements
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
