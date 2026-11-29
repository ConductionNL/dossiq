# zgw-brc Delta: brc-writes-new-besluiten-to-decidiq

**Status**: draft
**Scope**: the BRC besluiten routes on an instance that has a local `decision_schema` and decidiq installed.

## ADDED Requirements

### Requirement: New besluiten are written to decidiq (REQ-BRC-022)

When decidiq is installed and carries its `decision` schema, `BrcController`
SHALL write every NEW besluit into that schema, also when a local
`decision_schema` is configured. The write SHALL go through the decision
delegation seam, so the mandate check applies and a refused or unanswered
delegation writes nothing (REQ-PDCD-002). Without decidiq the besluit SHALL be
written to the local schema, as before.

Existing besluiten in the local schema SHALL NOT be moved, changed or deleted by
this requirement.

#### Scenario: A configured instance writes a new besluit to decidiq

- **GIVEN** an instance with `decision_schema` set and decidiq installed
- **WHEN** a ZGW client POSTs a besluit
- **THEN** the besluit is stored in decidiq's `decision` schema
- **AND** nothing is written to the local schema

#### Scenario: Without decidiq the local schema is used

- **GIVEN** an instance with `decision_schema` set and decidiq absent
- **WHEN** a ZGW client POSTs a besluit
- **THEN** the besluit is stored in the local schema

### Requirement: The BRC reads both stores, decidiq first (REQ-BRC-023)

Show, update, patch, destroy and the audit trail SHALL look a besluit up in
decidiq's register first and in the local `decision_schema` second. The index
SHALL list both stores, decidiq first, and SHALL list a besluit migrated with
`externalReference` `dossiq:<uuid>` once.

#### Scenario: An old besluit stays reachable

- **GIVEN** a besluit stored only in the local schema
- **WHEN** a ZGW client GETs it by UUID
- **THEN** it is returned from the local schema

#### Scenario: A migrated besluit is listed once

- **GIVEN** a besluit in the local schema and its migrated copy in decidiq carrying `externalReference` `dossiq:<that uuid>`
- **WHEN** a ZGW client lists besluiten
- **THEN** the besluit appears once, from decidiq
