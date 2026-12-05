# search-result-declared Specification

## Purpose
A dossiq record found through the Nextcloud search bar sits under dossiq and says what it is, through OpenRegister's one search provider.

## Requirements

### Requirement: A dossiq record reads as itself in the Nextcloud search bar (REQ-SRD-001)

Dossiq SHALL claim its (register, schema) pairs through the `deepLinks` block of `src/manifest.json`, so
OpenRegister shows its records under dossiq's own search identity, and SHALL NOT register a search provider of its
own. The schemas `case`, `caseType`, `decision`, `kvkCompany` and `brpPerson` SHALL declare
`x-openregister-search-result`, naming only text or date properties of their own schema (no uuid): a case its title and
start date, a case type its title, identifier and version date, a decision its title and decision date, an
organisation its trade name and KvK number, a person its display name only. A person's citizen service number SHALL
NOT be a result's title or subline.

#### Scenario: a handler searches for a case

- **GIVEN** a case titled "Dakkapel Lindelaan 12" with number ZK-2026-0042 that the reader may read
- **WHEN** the reader types "Dakkapel" in the Nextcloud search bar
- **THEN** the result sits under dossiq, is titled "Dakkapel Lindelaan 12" and its subline names the number, deadline and handler

#### Scenario: a person is found without their citizen service number

- **GIVEN** a person record with a display name and a citizen service number
- **WHEN** the person matches a search
- **THEN** the result is titled with the display name and shows no citizen service number
