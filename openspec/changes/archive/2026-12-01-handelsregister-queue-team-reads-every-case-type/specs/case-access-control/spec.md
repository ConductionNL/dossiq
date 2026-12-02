# case-access-control Delta: handelsregister-queue-team-reads-every-case-type

## ADDED Requirements

### Requirement: A package may name a queue team that handles all its case types

A case type package MAY declare, beside each case type's own handling team, a queue team in `handling.teams`. Its members SHALL read the cases of those case types through the same handling-team rule as the own team (REQ-ACC-10).

#### Scenario: The registration team sees a UBO filing
- **GIVEN** the Handelsregister packages are installed
- **AND** case HR-2026-0399 is a UBO filing handled by the UBO team and assigned to Iris
- **AND** Sanne is in the registration team and not in the UBO team
- **WHEN** Sanne opens the case list
- **THEN** HR-2026-0399 is in it
- **AND** the company page of Groenwerk Van Dijk B.V. lists it under its cases
