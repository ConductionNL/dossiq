# kvk-register Specification

**Status:** done
**OpenSpec changes**: [brp-kvk-register-sets](../../changes/archive/2026-07-06-brp-kvk-register-sets/) _(archived 2026-07-06)_
**Scope:** KvK company register set (schema + fictitious seed data) in OpenRegister
**Depends on:** `external-integrations-test-environments` (live KvK adapter + network-gated contract lane — owns the real-API side; seed rows here are its contract fixtures)
**Standards:** KvK Zoeken API (field naming), GEMMA Zaakafhandel (initiator betrokkene), ZGW ZRC Rol `niet_natuurlijk_persoon`, Schema.org `schema:Organization`
**Feature tier:** MVP

## Purpose

The KvK company register set in OpenRegister: the `kvkCompany` schema and its
fictitious seed rows, named after the KvK Zoeken API so the live adapter and the
seed data describe the same company the same way.

## Requirements

### Requirement: KvK company register schema exists in OpenRegister

The dossiq register configuration SHALL provide a `kvkCompany` schema (ADR-037 fragment
`lib/Settings/register.d/25-brp-kvk.json`) following KvK Zoeken API field naming: `kvkNummer`
(string, 8 digits), `handelsnaam`, `rechtsvorm`, and `adres` (straatnaam, huisnummer, postcode,
plaats). The schema SHALL carry `x-schema-org: schema:Organization` and map to the ZGW Rol
betrokkene `niet_natuurlijk_persoon`. The schema is a simplified test model named after the API
conventions — it SHALL NOT claim or require a live KvK connection.

#### Scenario: Schema imports via the Repair step

@e2e exclude Repair-step/OR-import behaviour with no browser surface; schema shape and KvK Zoeken naming proven by PHPUnit (BrpKvkRegisterSetsTest); live import happens in the deploy lane.

- **GIVEN** a dossiq install with OpenRegister active
- **WHEN** the register configuration is (re-)imported via the Repair step
- **THEN** the `kvkCompany` schema MUST exist in the dossiq register with the KvK Zoeken field names
- **AND** re-running the import MUST leave existing rows valid (idempotent, additive)

### Requirement: Seed companies are the published fictitious test companies

The register set SHALL seed 10 fictitious `kvkCompany` rows via the fragment's
`components.objects`, including at minimum the KvK-published fictitious test companies KVK
**69599084, 68750110, 69599068, 55344526** (the pinned fixtures of the KvK contract lane owned by
`external-integrations-test-environments`), padded to 10 from the same published fictitious set —
never invented KvK numbers. Each row's description SHALL identify it as official fictitious test
data.

#### Scenario: Pinned fixture companies are seeded

@e2e exclude Import-time data presence (API-layer): the four pinned numbers + 10-row count are pinned by PHPUnit (BrpKvkRegisterSetsTest::testSeedCompaniesIncludePinnedFixtures); the UI path over the same data is covered by the company-search e2e test in brp-kvk-initiator.spec.ts.

- **WHEN** the register configuration is imported on a fresh instance
- **THEN** 10 `kvkCompany` rows MUST exist and be searchable through the OpenRegister objects API
- **AND** the rows MUST include KVK numbers 69599084, 68750110, 69599068, and 55344526

#### Scenario: Seed companies resolve against the KvK test API

@e2e exclude Network-gated fixture-parity check against api.kvk.nl/test — owned by the external-integrations-test-environments KvK contract lane (contract tests, not Playwright UI). Seeds were fetched verbatim from the test Zoeken API at pin time (2026-07-06, incl. handelsnamen/adressen).

- **GIVEN** the network-gated KvK contract lane configured against `api.kvk.nl/test`
- **WHEN** a seeded company's KvK number is queried there
- **THEN** the test API MUST return the same fictitious company (same kvkNummer and handelsnaam)

### Requirement: A first registration records every trade name and its SBI codes

Every case type of the `handelsregister-inschrijving` package SHALL carry a list field
`handelsnamen` (entries of type string) and a list field `sbiActiviteiten` whose entries SHALL be
one of the SBI codes the case type lists in `items.enum`. Both fields are configuration in the
package; no class, schema or route is named after the Handelsregister.

#### Scenario: A clerk adds a second trade name
@e2e exclude a declaration read; covered by tests/Unit/Settings/KvkRegistrationCaseTypeFieldsTest.php::testTheCaseKeepsEveryTradeNameInOrder (phpunit)

- GIVEN registration case HR-2026-0412 of case type `kvk-inschrijving-eenmanszaak`
- WHEN the clerk edits the case and enters "Bakkerij De Gouden Korst" and "De Gouden Korst Banket" under Handelsnamen
- THEN the case answers `handelsnamen` with both names, in that order

#### Scenario: SBI codes come from the code list
@e2e exclude a declaration read; covered by tests/Unit/Settings/KvkRegistrationCaseTypeFieldsTest.php::testTheSbiCodesComeFromTheCodeList (phpunit)

- GIVEN the same case
- WHEN the clerk picks "10711 Brood- en banketbakkerijen" and "47241 Winkels in brood en banketbakkerswerk" under Activiteiten (SBI)
- THEN the case answers `sbiActiviteiten` with both codes
- AND the form offers only the codes of the list

### Requirement: The company record keeps the facts a portal shows of it

The `kvkCompany` schema SHALL declare `tradeNames`, `registrationChannel`, `activityDescription`,
`representationNote`, `contactDetails` (phone, email, website, messageBox) and `pendingChange` (title,
reportedOn, caseReference), and on its items `activityCodes[].kind`, `activityCodes[].note`,
`establishments[].tradeNames`, `establishments[].postalAddress` and `establishments[].addressShielding`. All are
optional; a record without them MUST save and read as before.

#### Scenario: The seed writes the company's contact details
@e2e exclude covered by tests/Unit/Settings/KvkCompanyRecordDetailsTest.php::testTheSeedWritesTheCompanysPhoneNumber (phpunit)
- **WHEN** a client patches Bakkerij De Gouden Korst with `contactDetails.phone` "033 123 45 67 (voorbeeldnummer)"
- **THEN** reading the record returns that phone number instead of dropping the property

#### Scenario: A record without the new fields
@e2e exclude covered by tests/Unit/Settings/KvkCompanyRecordDetailsTest.php::testARecordWithOnlyItsIdentityValidates (phpunit)
- **WHEN** an example set writes a company with only kvkNumber, tradeName and legalForm
- **THEN** it saves without a validation error

### Requirement: A company record says when the register last changed it

The kvkCompany schema SHALL declare `lastChangedAt` (date-time), the moment the register last changed the entry. It MUST be optional.

#### Scenario: Gouden Korst changed this morning
@e2e exclude covered by tests/Unit/Settings/KvkCompanyRecordDetailsTest.php::testTheRecordWritesTheBoardFacts (phpunit)
- **WHEN** the seed writes Bakkerij De Gouden Korst with lastChangedAt today 09:14
- **THEN** reading the record answers lastChangedAt with that moment

#### Scenario: A record without it
@e2e exclude covered by tests/Unit/Settings/KvkCompanyRecordDetailsTest.php::testARecordWithOnlyItsIdentityValidates (phpunit)
- **WHEN** a company record has no lastChangedAt
- **THEN** it still validates
