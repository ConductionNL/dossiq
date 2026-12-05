## ADDED Requirements

### Requirement: The beschikking lifecycle is declared on the register (REQ-BES-014)

The beschikking schema SHALL declare its states, its permitted transitions, the fields each state freezes and the states that refuse delete in `x-openregister-lifecycle`, and `supersededBy` SHALL be declared `immutable`, so OpenRegister refuses an undeclared move, a content edit after signing, a second successor pointer and a delete of a signed beschikking on every route. dossiq SHALL hold no copy of these rules: it asks OpenRegister which moves a beschikking may make before a side effect, and answers OpenRegister's refusals with its own 409.

#### Scenario: A content edit through the object API is refused by the declaration

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** an administrator writes `rationale` through OpenRegister's object API
- **THEN** the write SHALL be refused naming `rationale` and the signed state
- **AND** the stored `rationale` SHALL be unchanged

#### Scenario: A process event is still written

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** `dispatch` is written through OpenRegister's object API
- **THEN** the write SHALL succeed

#### Scenario: An undeclared move is refused

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** `currentStatus` is written as `archived`
- **THEN** the write SHALL be refused and the status SHALL stay `signed`

#### Scenario: The successor pointer is written once

- **GIVEN** a beschikking whose `supersededBy` holds a value
- **WHEN** a different value is written
- **THEN** the write SHALL be refused

#### Scenario: A signed beschikking refuses delete on the register

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** it is deleted through OpenRegister's object API, soft or permanently
- **THEN** the delete SHALL be refused with 409 and the successor message, and the beschikking SHALL remain
