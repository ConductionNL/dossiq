# case-reference-card Specification

## Purpose
A link to a case pasted in Talk, Text or Deck unfolds as a card through OpenRegister's object reference provider.

## Requirements

### Requirement: A pasted case link unfolds as the case card (REQ-CRC-001)

The `case` schema SHALL declare `x-openregister-card` with `titleProperty: title` and the summary `identifier`,
`deadline` and `assignee`, so OpenRegister's object reference provider draws a pasted link to a case as a card with
the case's title, number, deadline and handler. Every named property SHALL be a text property of the case (no uuid).
Dossiq SHALL NOT register a reference provider of its own, and SHALL NOT declare a card on any other schema.

#### Scenario: a handler pastes a case link in Talk
@e2e exclude a declaration read (OpenRegister draws the card); covered by tests/Unit/Settings/CaseReferenceCardDeclarationTest.php::testCaseDeclaresItsCard (phpunit)

- **GIVEN** a case titled "Dakkapel Lindelaan 12" with number ZK-2026-0042, a deadline and a handler
- **WHEN** a reader who may read the case pastes its link in Talk
- **THEN** the link unfolds as a card titled "Dakkapel Lindelaan 12" with the rows Identifier, Deadline and Assignee

#### Scenario: other dossiq records keep the default card
@e2e exclude a declaration read; covered by tests/Unit/Settings/CaseReferenceCardDeclarationTest.php::testOnlyCasesDeclareACard (phpunit)

- **GIVEN** a link to a task, a decision or a case type
- **WHEN** it is pasted
- **THEN** OpenRegister draws its default card for it
