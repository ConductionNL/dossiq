# ui-facing-names Specification

## Purpose

What the UI calls and names says what it does, and nobody who used the earlier name loses anything.

## Requirements

### Requirement: A renamed address keeps its old address

Every URL the UI called under a procedure name SHALL be served at a generic URL. The old URL is no longer routed, except
the payment callback's old URL, which SHALL stay routed permanently to the same behaviour with the same authorization.

#### Scenario: An old address is gone and the new one answers
@e2e exclude covered by tests/Unit/AppInfo/RenamedRouteAliasesTest.php::testTheOldUrlIsGoneAndTheNewOneAnswers (phpunit, data provider `deadline quarterly` among the renamed routes): the new address routes to the method and the old one is not routed; the payment callback's old address is the one kept alias (`::testBothUrlsAreRouted`)

- **GIVEN** a caller of `GET /api/termijn/reports/kwartaal?periode=2026-Q1`
- **WHEN** it calls the old address
- **THEN** the address is not routed
- **AND** `GET /api/deadlines/reports/quarterly?period=2026-Q1` answers

#### Scenario: A bookmarked page address lands on the renamed page

- **GIVEN** a bookmark of `/apps/dossiq/woo-reports`
- **WHEN** a user opens it
- **THEN** the browser lands on `/apps/dossiq/document-review-reports`

### Requirement: Stored names follow a rename

A report key, series key, setting key or layout id that is stored or read by someone else SHALL be renamed without loss:
reports carry both keys for one release, series are published under both keys for one release, settings are read under
the new key with a fallback to the old one, and a repair step rewrites stored settings and stored buildiq arrangements.
The repair steps SHALL change nothing on a second run and never overwrite a value written under the new name.

#### Scenario: An arranged widget keeps its place

@e2e exclude covered by tests/Unit/Service/Dashboard/RenamedLayoutIdsTest.php::testEveryIdReferenceFollowsTheRename and ::testTheRewriteIsIdempotent (phpunit)

- **GIVEN** an administrator placed `td-quarterly` on the deadline page in buildiq
- **WHEN** the upgrade runs
- **THEN** the stored arrangement names `deadline-report-quarterly`, and a second run writes nothing
