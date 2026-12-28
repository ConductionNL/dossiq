## ADDED Requirements

### Requirement: The subsidie procedure runs from its package (REQ-SUB-013)

The subsidie procedure SHALL be a case definition package: its case type, flow, decision tables and publication rules. Every step SHALL run on generic capabilities (decision document, frozen record, decision table, money calculation, publication of an outcome, periodic obligation). dossiq SHALL ship no code named after the grant procedure. The routes of the removed grant controllers SHALL keep answering as aliases onto the generic endpoints until 1.0.

#### Scenario: A grant runs from its package

- **GIVEN** a clean instance with dossiq and the `subsidie` package installed
- **WHEN** a handler takes an application from submission through decision, interim report, settlement and recovery
- **THEN** every step SHALL run on the case type, its flow and the generic capabilities (decision document, frozen record, decision table, money calculation, publication)

#### Scenario: The grant code is gone

- **GIVEN** dossiq main after this change
- **WHEN** the tree is searched
- **THEN** `lib/Service/Grant/`, `SubsidieController`, `SubsidieRegisterController` and `GrantRecoveryController` SHALL be gone
- **AND** their routes SHALL still answer as aliases until 1.0
- **AND** the procedure-name baseline `.procedure-code-baseline.json` SHALL have shrunk by their count

#### Scenario: The public grant register still publishes

- **GIVEN** a granted subsidy
- **WHEN** it is decided
- **THEN** it SHALL appear in the public subsidy register through the generic publication of an outcome, as before
