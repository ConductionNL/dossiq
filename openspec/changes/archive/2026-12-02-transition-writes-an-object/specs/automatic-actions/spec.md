## ADDED Requirements

### Requirement: A transition writes an object in a register

A transition's `automaticActions` SHALL accept the action type `writeObject`, whose config is OpenRegister's
object-write config (`register`, `schema`, `operation`, `match`, `fields` and its other keys). The action SHALL run
OpenRegister's `openregister.object-write` node on the case, with the case's answers available as `answers.<name>`,
as the user who made the move.

#### Scenario: Finishing a registration upserts the organisation

- **GIVEN** a case type whose transition "Inschrijven" declares `{"type": "writeObject", "register": "dossiq", "schema": "kvkCompany", "operation": "upsert", "match": {"kvkNumber": "{{answers.kvkNummer}}"}, "fields": {"kvkNumber": "{{answers.kvkNummer}}", "tradeName": "{{answers.handelsnaam}}"}}`
- **AND** a case whose answers are kvkNummer `99000123` and handelsnaam `Bakkerij De Gouden Korst`
- **WHEN** the clerk moves the case through "Inschrijven"
- **THEN** the kvkCompany object with kvkNumber `99000123` SHALL exist with tradeName `Bakkerij De Gouden Korst`
- **AND** it SHALL be created when none matched, and updated when one did

#### Scenario: Answers are addressed by name

- **WHEN** the case's `properties` list holds `{"name": "handelsnamen", "value": ["A", "B"]}`
- **THEN** `{{answers.handelsnamen}}` SHALL resolve to the list `["A", "B"]`

#### Scenario: The write runs as the actor

- **WHEN** user `sanne` makes the move
- **THEN** the object-write node SHALL run with `runAs` `sanne`

#### Scenario: A failed write does not undo the move

- **WHEN** the object-write node refuses (for example the match resolves to two objects)
- **THEN** the action row SHALL be `ok: false` with the node's message
- **AND** the status move and the other actions SHALL stand

#### Scenario: Without OpenRegister

- **WHEN** OpenRegister's node catalogue is not available
- **THEN** the action SHALL fail with `write_object_needs_openregister`
