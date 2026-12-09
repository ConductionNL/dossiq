## ADDED Requirements

### Requirement: The requester search asks integriq when it has the register (REQ-IS-6)

When integriq is installed and lists the `brp` (person) or `kvk` (company) property source, the requester picker SHALL search and resolve that kind through integriq's property-source routes. Otherwise it SHALL use dossiq's own lookup. The selection the picker emits SHALL be the same either way, and a person lookup SHALL pass dossiq's BSN guard and audit record first.

#### Scenario: integriq has BRP

- **GIVEN** integriq lists the property source `brp`
- **WHEN** a handler types a BSN in the requester picker
- **THEN** the suggestions SHALL come from integriq's `brp/suggest`
- **AND** the case SHALL store `requester`, `initiatorType` `person`, `initiatorSourceId` and `initiatorDisplayName` as before

#### Scenario: integriq is not installed

- **GIVEN** integriq is not installed
- **WHEN** a handler searches a company by KvK number
- **THEN** the search SHALL use `POST /api/companies/lookup` as before
