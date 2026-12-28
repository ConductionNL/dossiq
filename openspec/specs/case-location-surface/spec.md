# case-location-surface Specification

## Purpose

Case locations are shown where cases are: on the case index map and on the case detail page, not on a standalone location list.

Archived from `openspec/changes/archive/2026-12-05-page-topology-cleanup/`.

## Requirements

### Requirement: Case locations are surfaced on the case index map and case detail, not a standalone list

Location data SHALL be surfaced through the `map` view mode on the case index
and through the case detail. The app SHALL NOT declare a standalone
`/settings/locations` index page or a navigation entry for it. The `location`
schema and its case-detail linkage SHALL be preserved — this requirement retires
a page, not data.

#### Scenario: The case index still plots locations
@e2e exclude covered by tests/vitest/caseLocationSurface.spec.js (vitest)

- **GIVEN** the `Cases` index page
- **THEN** its `config.viewModes` includes `map`
- **AND** `config.mapConfig` still declares the geo field and popup field

#### Scenario: The standalone locations page is gone
@e2e exclude covered by tests/Unit/Architecture/RetiredPagesStayGoneTest.php::testTheStandaloneLocationsPageIsGone (phpunit)

- **GIVEN** the manifest
- **THEN** no `Locations` page, no `LocationDetail` route, and no locations menu entry exist

#### Scenario: Location data survives
@e2e exclude no test pins this yet: the `location` schema is not in tests/schemas/schema-version-digests.json (tests/Unit/Settings/SchemaVersionFloorTest.php), so "unchanged" is not asserted, and no test opens a case detail page with a linked location. The map half is covered by tests/vitest/caseLocationSurface.spec.js ('still declares the geo field and the popup field'). The scenario also names the old "procest register"; the register is `dossiq`.

- **GIVEN** the procest register
- **THEN** the `location` schema is unchanged
- **AND** locations linked to a case remain visible on that case's detail page
