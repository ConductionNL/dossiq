# search-result-records Specification

## Purpose
A decision, an organisation and a person found through OpenRegister's search sit under dossiq and say what they are, beside the case and case type of `search-result`.

## Requirements

### Requirement: A decision, an organisation and a person say how they read as a search result (REQ-SRR-001)

The `decision` schema SHALL declare `x-openregister-search-result` with `titleProperty: title` and
`orderDateProperty: decisionDate`, the `kvkCompany` schema with `titleProperty: tradeName` and
`sublineProperty: kvkNumber`, and the `brpPerson` schema with `titleProperty: displayName` only, so OpenRegister's
search provider shows them under dossiq's identity, which it reads from dossiq's deep link claims on all three. Every
named property SHALL be a text or date property of its own schema (no uuid). A person's citizen service number
SHALL NOT be a result's title or subline.

#### Scenario: an organisation is found by its trade name
@e2e exclude a declaration read (OpenRegister draws the result); covered by tests/Unit/Settings/SearchResultRecordsDeclarationTest.php::testTheDeclaringSchemasAndWhatTheySay and ::testEveryDeclaringSchemaIsClaimedByADeepLink (phpunit)

- **GIVEN** an organisation with trade name "Bakkerij Het Korenveld" and KvK number 12345678
- **WHEN** a handler searches for "Korenveld"
- **THEN** the result sits under dossiq and reads "Bakkerij Het Korenveld" over 12345678

#### Scenario: a person is found without their citizen service number
@e2e exclude covered by tests/Unit/Settings/SearchResultRecordsDeclarationTest.php::testAPersonResultShowsNoCitizenServiceNumber (phpunit)

- **GIVEN** a person record with a display name and a citizen service number
- **WHEN** the person matches a search
- **THEN** the result is titled with the display name and shows no citizen service number
