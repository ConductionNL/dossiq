---
status: done
status-note: Synced 2026-11-29 from the archived change status-type-phase; the backfill for existing installs read live on 2026-11-29.
---
# process-mining Specification

## Purpose

How the process analysis groups the days a case spends per status: by the phase a status type names, so case types with their own statuses still line up in five generic phases, and how an existing install gets the shipped phases.

## Requirements

### Requirement: Days per phase groups statuses by their phase

A status type MAY name a `phase` (a translatable string, configuration per case type). The "days per phase" matrix
SHALL put a status that names a phase under that phase, adding the days of the statuses of one phase together, and a
status that names none under its own name. When a case type uses phases, its final statuses SHALL be no column.

#### Scenario: Woo-verzoek
@e2e exclude covered by tests/Unit/Settings/ShippedStatusPhasesTest.php::testWooVerzoekDocumentStatusesShareThePhaseBeoordeling and tests/Unit/Service/ProcessMining/DwellTimeAnalyzerTest.php::testAStatusCarriesItsPhase (phpunit)

- **GIVEN** Woo-verzoek's statuses Zoeken documenten, Beoordelen documenten and Lakken name the phase Beoordeling
- **THEN** the matrix has one Beoordeling cell for Woo-verzoek holding their days together, and no Afgehandeld column

### Requirement: Carrying out a decision is the phase Uitvoering

A status that follows the decision while the decision is being carried out (a benefit or youth care running, a
reintegration plan in progress, follow-up, a compliance period, collection) SHALL name the phase `Uitvoering`. Final
statuses still name no phase.

#### Scenario: Bijstandsaanvraag
@e2e exclude covered by tests/Unit/Settings/ShippedStatusPhasesTest.php::testBijstandsaanvraagRunningStatusesAreUitvoering (phpunit)

- **GIVEN** Bijstandsaanvraag's statuses Bijstand loopt and Re-integratie loopt name the phase Uitvoering
- **THEN** the matrix has one Uitvoering cell for Bijstandsaanvraag after Besluit, holding their days together

### Requirement: An existing install gets the shipped phases

The register import creates a shipped object once and leaves a stored one alone, so a status type stored before
`phase` existed keeps none. On every repair run, a status type the register ships with a phase SHALL get that phase
on its stored row (found by the shipped slug) while the stored row names none. A phase an administrator set SHALL be
kept, and nothing SHALL be created.

#### Scenario: An install from before phases
@e2e exclude covered by tests/Unit/Repair/CopyShippedStatusPhasesTest.php::testAStoredStatusWithoutAPhaseGetsTheShippedOneOnce (phpunit)

- **GIVEN** Omgevingsvergunning's "In behandeling" stored without a phase, and shipped with the phase Beoordeling
- **WHEN** the repair step runs
- **THEN** its phase is Beoordeling, and a second run writes nothing
