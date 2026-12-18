# federated-case-collaboration

## ADDED Requirements

### Requirement: Only The Case Snapshot Is Federatable, And A Share Names Its Payload

The `caseFederatedShare` schema SHALL declare `configuration.federatable: true`, and no other dossiq schema SHALL
declare it, so OpenRegister refuses a federated share of the live case or any other record. A federated case share
SHALL name what crosses as `["data"]`: the snapshot's fields and document references, never its files or timeline.
Dossiq SHALL register no cloud federation provider of its own.

#### Scenario: a case summary is shared

- **GIVEN** a handler shares a case summary with `bob@partner.example`
- **WHEN** dossiq asks OpenRegister for the outgoing share
- **THEN** the share points at the `caseFederatedShare` snapshot with `permissions: read` and `crosses: ["data"]`, and
  OpenRegister accepts it because the schema declares itself federatable

#### Scenario: the live case cannot be federated

- **GIVEN** a share request for an object of the `case` schema
- **WHEN** OpenRegister checks it
- **THEN** it is refused, because `case` does not declare `federatable`
