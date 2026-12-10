# party-pages (delta)

## ADDED Requirements

### Requirement: A party says which source owns it, and a source-owned party offers no plain delete

Dossiq SHALL answer `GET /api/parties/{id}/ownership?schema=<brpPerson|kvkCompany>` for a party the
caller may read with integriq's ownership answer (`mode`, `source`, `synchronization`, `lastSeen`,
`absentAtSource`) plus `sourceOwned` (true when `mode` is `source` or
`source with local additions`). Without integriq it SHALL answer `mode: local`,
`sourceOwned: false`. A party the caller may not read SHALL answer 404. The contact page SHALL show a
Source card for a source-owned person and SHALL NOT offer "Delete contact" for it; the organisation
page SHALL show the same card for a source-owned company.

#### Scenario: A person the BRP synchronisation maintains

- **GIVEN** integriq is installed and its BRP synchronisation owns the person (`mode: source`)
- **WHEN** a handler opens the contact
- **THEN** the side column shows the Source card with the source and synchronisation
- **AND** "Delete contact" is not offered

#### Scenario: An instance without integriq

- **GIVEN** integriq is not installed
- **WHEN** a handler opens a contact
- **THEN** the read answers `mode: local`, `sourceOwned: false`
- **AND** "Delete contact" is offered as before

#### Scenario: A party the caller may not read

- **WHEN** the caller asks the ownership of a person they may not read
- **THEN** the read answers 404 and says nothing about who maintains it
