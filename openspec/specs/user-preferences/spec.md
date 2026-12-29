---
status: done
status-note: Synced 2026-12-08 from the archived change carried-user-preferences (dossiq#8584).
---
# user-preferences Specification

## Purpose

A reader's stored preferences travel with dossiq's own page, so the first render reads them without a request per key.

## Requirements

### Requirement: The page carries the reader's preferences (REQ-UPR-001)

Dossiq's own logged-in page SHALL carry `user_preferences` in its initial state:
`{values: {<lookup key>: <value>}}` with every non-empty preference the reader
stored through `PUT /api/preferences/{key}`, keyed by the preference key
lower-cased with every character outside `[a-z0-9-]` removed, at most 64
characters (nextcloud-vue's `storedPreferenceKey`). When two stored keys reduce
to the same lookup key, or the values exceed 64 KB, the page SHALL carry nothing,
so every read asks the endpoint.

#### Scenario: The column layout is carried
@e2e exclude covered in part by tests/Unit/Listener/WalkthroughSeenInitialStateListenerTest.php::testDossiqsPageCarriesTheStoredPreferences and tests/Unit/Service/Onboarding/CarriedUserPreferencesTest.php::testCarriesStoredPreferencesByLookupKey (phpunit): the initial state carries `columns.Cases` as `columnscases`; that the Cases list reads it without calling the endpoint is the component library's behaviour and is not tested here
@e2e exclude covered by tests/Unit/Service/Onboarding/CarriedUserPreferencesTest.php::testCarriesStoredPreferencesByLookupKey (phpunit: a stored `columns.Cases` is carried in the initial state as `values.columnscases` with its value); the Cases list reading the carried value instead of calling the API is nextcloud-vue's own, not asserted here

- **GIVEN** the reader stored `columns.Cases`
- **WHEN** a dossiq page renders
- **THEN** its initial state carries `user_preferences.values.columnscases` with that value
- **AND** the Cases list reads it without `GET /api/preferences/columns.Cases`

#### Scenario: Colliding keys
@e2e exclude covered by tests/Unit/Service/Onboarding/CarriedUserPreferencesTest.php::testCollidingKeysCarryNothing (phpunit)

- **GIVEN** the reader stored both `case.view` and `caseview`
- **WHEN** a dossiq page renders
- **THEN** no `user_preferences` is carried
