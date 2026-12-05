## ADDED Requirements

### Requirement: The beschikking lifecycle is declared on the register (REQ-BES-014)

The beschikking schema SHALL declare its states, its permitted transitions and the fields each state freezes in `x-openregister-lifecycle`, and `supersededBy` SHALL be declared `immutable`, so OpenRegister refuses an undeclared move, a content edit after signing and a second successor pointer on every write route.

#### Scenario: A content edit through the object API is refused by the declaration

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** an administrator writes `rationale` through OpenRegister's object API
- **THEN** the write SHALL be refused naming `rationale` and the signed state
- **AND** the stored `rationale` SHALL be unchanged

#### Scenario: A process event is still written

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** `deliveryDate` is written through OpenRegister's object API
- **THEN** the write SHALL succeed

#### Scenario: An undeclared move is refused

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** `currentStatus` is written as `archived`
- **THEN** the write SHALL be refused and the status SHALL stay `signed`

#### Scenario: The successor pointer is written once

- **GIVEN** a beschikking whose `supersededBy` holds a value
- **WHEN** a different value is written
- **THEN** the write SHALL be refused
