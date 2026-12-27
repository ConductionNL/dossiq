## MODIFIED Requirements

### Requirement: The upgrade moves the stored tables (REQ-DTO-002)

The old `decisionTable` schema is retired. On upgrade the system SHALL write every row still stored in that schema to dossiq's app data, `retired/decision-tables.json`, and SHALL report how many it wrote. With no row left it SHALL write no file. A failed write SHALL warn and SHALL NOT fail the upgrade. The system SHALL NOT ship the `decisionTable` schema, its schema-key mapping or the repair that moved its rows.

@e2e exclude repair step; ExportRetiredDecisionTablesTest

#### Scenario: Nothing is left to move

- GIVEN an instance whose old schema holds no rows
- WHEN the upgrade runs
- THEN no file is written and the upgrade says none was left

#### Scenario: Remaining rows are exported

- GIVEN a switched-off table `off` and a refused table `refused` in the old schema
- WHEN the upgrade runs
- THEN `retired/decision-tables.json` holds both rows whole, `off` still switched off, and nothing is written to OpenRegister

#### Scenario: The schema is gone

- GIVEN the register files and the source
- WHEN they are searched for the `decisionTable` schema
- THEN `register.d/95-dmn-decision-tables.json`, the `SchemaSlugMap` entry and the move repair are absent

## ADDED Requirements

### Requirement: The Decision tables card is probed (REQ-DTO-006)

The Decision tables connection SHALL declare no required setting. The system SHALL report it to integriq from a probe of OpenRegister's decision-tables register: `configured` when the register answers, `unavailable` with the reason when it cannot be read. It SHALL report at upgrade and when dossiq or integriq is enabled.

@e2e exclude no screen of its own; IntegrationStatusServiceTest, ReportDecisionTablesConnectionTest, TemplatesConnectionListenerTest

#### Scenario: The register answers

- GIVEN OpenRegister's decision-tables register can be read
- WHEN dossiq reports the card
- THEN integriq receives `dmn` as `configured`

#### Scenario: The register cannot be read

- GIVEN reading OpenRegister's decision-tables register throws
- WHEN dossiq reports the card
- THEN integriq receives `dmn` as `unavailable` with a message saying the register cannot be read
