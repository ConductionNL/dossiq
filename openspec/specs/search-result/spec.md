# search-result Specification

## Purpose
A case and a case type read the same in OpenRegister's search as in dossiq's own: their title over their number, newest first.

## Requirements

### Requirement: A case and a case type say how they read as a search result (REQ-DSR-001)

The `case` schema SHALL declare `x-openregister-search-result` with `titleProperty: title`, `sublineProperty: identifier`
and `orderDateProperty: startDate`, and the `caseType` schema with `titleProperty: title`, `sublineProperty: identifier`
and `orderDateProperty: versionDate`, so OpenRegister's search provider (openregister platform-search-provider
REQ-PSP-002) shows them under dossiq's identity, which it reads from dossiq's deep link claims on both schemas.
Dossiq's own `CaseSearchProvider` SHALL stay registered until OpenRegister's per-app identity shows in Nextcloud's
top bar (openregister platform-search-provider 2.1).

#### Scenario: a case found through OpenRegister's search reads as its title and number
@e2e exclude a declaration read (OpenRegister draws the result); covered by tests/Unit/Settings/SearchResultDeclarationTest.php::testEachSchemaDeclaresItsResult and ::testDossiqClaimsBothSchemas (phpunit)

- **GIVEN** a case titled "Dakkapel Lindenlaan 4" with number 2026-0042
- **WHEN** a handler searches OpenRegister's objects for "Dakkapel"
- **THEN** the result is titled "Dakkapel Lindenlaan 4" with subline 2026-0042, and newer cases come first

#### Scenario: a case type found through OpenRegister's search
@e2e exclude a declaration read (OpenRegister draws the result); covered by tests/Unit/Settings/SearchResultDeclarationTest.php::testEachSchemaDeclaresItsResult (phpunit)

- **GIVEN** a case type "Omgevingsvergunning" with identifier OV-01
- **WHEN** an administrator searches for "Omgevingsvergunning"
- **THEN** the result reads "Omgevingsvergunning" over OV-01, the newest version first
