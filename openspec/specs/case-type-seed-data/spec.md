---
status: done
note: Implemented and archived 2026-06-13 (change case-types-01-seed-and-stores). Sub-entity stores registered + seed data shipped; type slugs are consistently camelCase across dossiq.
---

# case-type-seed-data Specification

## Purpose
Registers Pinia object stores for the five case-type sub-entities (resultType, roleType, propertyDefinition, documentType, decisionType) and ships seed data in `dossiq_register.json`, so the case-type admin tabs can query each entity by `caseType`.

## Requirements

### Requirement: Sub-entity object stores MUST be registered
The system SHALL register object stores for the five case-type sub-entities so the
admin tab UI (members 03, 04) can query them by `caseType`.

#### Scenario: Sub-entity stores are queryable
- GIVEN the Dossiq frontend has loaded
- WHEN `objectStore.getObjects({ caseType: uuid })` is called for each of
  `result-type`, `role-type`, `property-definition`, `document-type`,
  `decision-type`
- THEN each store MUST return the objects linked to that case type
- AND no console errors MUST occur on app load
- AND all five type names MUST be kebab-case (ADR-015)
- AND no duplicate registrations MUST exist across `OBJECT_TYPES` or `ENTITY_STORES`

### Requirement: Case type seed data MUST be imported via the repair step
The system SHALL provide pre-seeded realistic Dutch case types imported via the
repair step. Seed data enables automated browser testing and manual QA without
requiring manual setup.

#### Scenario: Seed data imported on first install
- GIVEN a fresh Dossiq installation running the repair step for the first time
- WHEN `ConfigurationService::importFromApp('dossiq', data, version, false)` is called
- THEN the following case types MUST exist in the `dossiq` register:
  - "Omgevingsvergunning" (processingDeadline: P56D, isDraft: false)
  - "Subsidieaanvraag" (processingDeadline: P13W, isDraft: false)
  - "Klachtbehandeling" (processingDeadline: P6W, isDraft: false)
  - "Bezwaarschrift" (processingDeadline: P6W, isDraft: false)
- AND each case type MUST have at least 3 linked status types (one with `isFinal = true`)
- AND each case type MUST have at least 3 linked result types

#### Scenario: Seed data is idempotent
@e2e exclude covered by tests/Unit/Repair/CaseFlowSeedDataRepairStepTest.php::testAStatusThatAlreadyExistsIsNotRecreated, ::testACaseTypeStoredByAnEarlierRunIsFoundBySlug and ::testARerunKeepsAValueAnAdministratorChangedOnASeededCaseType (phpunit): a second run creates no second case type and no second status, keeps a value an administrator changed, and throws nothing
- GIVEN an installation where seed data was already imported
- WHEN the repair step runs again (e.g., after an update)
- THEN the system MUST NOT create duplicate case types
- AND existing customisations to the seeded case types MUST be preserved
- AND no errors MUST be thrown

#### Scenario: Seed case types are publishable
- GIVEN the 4 seeded case types
- WHEN the backend publish validation runs against each (member 02, REQ-CT-02b)
- THEN all 4 MUST pass validation without errors
  (each has: ≥1 status type, ≥1 isFinal status type, validFrom set)

### Requirement: Translation keys MUST be declared for both languages
The system SHALL declare all user-visible string keys consumed by the case-types
tab UI in both English and Dutch, with no key gaps.

#### Scenario: en/nl key sets match
- GIVEN the new case-types translation keys (tab labels, form field labels,
  archivalAction options)
- WHEN comparing the key sets of `l10n/en.json` and `l10n/nl.json`
- THEN the two key sets MUST be identical (no gaps)
- AND `en.json` values MUST equal their keys (English source)
- AND `nl.json` MUST provide Dutch translations

### Requirement: A rerun of the case-flow seed finds its case types by slug (REQ-SEED-010)

The case-flow seed SHALL look up a case type an earlier run stored by the
slug the seed gives it, in the object's metadata, and SHALL NOT create a
second case type for a slug that already exists. It SHALL fall back to the
title only for a seed row that carries no slug.

#### Scenario: a second repair run creates no second case type
@e2e exclude a repair step with no screen; covered in tests/Unit/Repair/CaseFlowSeedDataRepairStepTest.php::testACaseTypeStoredByAnEarlierRunIsFoundBySlug and tests/Unit/Repair/CaseFlowSeedIndexTest.php::testACaseTypeIsLookedUpBySlugInTheMetadata

- **GIVEN** an earlier run stored "Omgevingsvergunning kleine bouwactiviteit" with slug `omgevingsvergunning-kleinbouw`, its title kept as a language map
- **WHEN** the repair step runs again
- **THEN** it SHALL find that case type by its slug
- **AND** it SHALL NOT create a second one

### Requirement: An install with a seeded case type stored twice keeps one current copy

An upgrade SHALL keep the newest copy of a seeded case type current and SHALL point every older copy of the same seed
slug, version and organisation at it through `supersededBy`, so the new case picker offers one. It SHALL NOT delete a copy or move a
case, and SHALL leave versions of a case type, copies already superseded, and another organisation's copies alone.

#### Scenario: Omgevingsvergunning kleine bouwactiviteit stored twice
@e2e exclude covered by tests/Unit/Repair/SupersedeDuplicateSeededCaseTypesTest.php::testTheOlderCopyIsSupersededByTheNewer (phpunit)

- **GIVEN** two copies with slug `omgevingsvergunning-kleinbouw`, version 1, stored at 14:08 and 23:34 on 10 October
- **WHEN** the repair runs
- **THEN** the 14:08 copy is superseded by the 23:34 copy, and its cases stay on it

### Requirement: The shipped configuration finds rows a package recorded by schema id

The provenance ledger SHALL record a row's schema by slug, mapping a configured schema id to its slug, and reading the ledger for a slug SHALL also find rows recorded under that slug's configured schema id.

#### Scenario: VTH and Woo installed
- GIVEN the ledger holds case type rows under targetSchema 165, the configured case type schema
- WHEN the shipped configuration lists case types
- THEN it lists them with their set and version (vth 1.4, woo-verzoek 2.1)
