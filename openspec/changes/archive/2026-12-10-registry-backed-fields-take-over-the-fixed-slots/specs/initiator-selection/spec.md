## ADDED Requirements

### Requirement: The requester search asks integriq when it has the register (REQ-IS-6)

When OpenRegister's live lookup for a person (`brp`) or a company (`kvk`) is not connected and integriq is installed, dossiq's requester lookup SHALL resolve the record through integriq's property source and take it over into the register as it does today. Otherwise it SHALL behave as before. The selection the picker emits SHALL be the same either way, and a person lookup SHALL pass dossiq's BSN guard and audit record first.

#### Scenario: integriq has BRP

- **GIVEN** OpenRegister's BRP lookup is not connected and integriq resolves `brp`
- **WHEN** a handler types a BSN that is not in the register yet in the requester picker
- **THEN** the person SHALL come from integriq's `brp` source and be stored as a `brpPerson`
- **AND** the case SHALL store `requester`, `initiatorType` `person`, `initiatorSourceId` and `initiatorDisplayName` as before

#### Scenario: integriq is not installed

- **GIVEN** integriq is not installed
- **WHEN** a handler searches a company by KvK number
- **THEN** the search SHALL answer from the register or OpenRegister's lookup as before
- **AND** without either it SHALL say that no registry is connected
