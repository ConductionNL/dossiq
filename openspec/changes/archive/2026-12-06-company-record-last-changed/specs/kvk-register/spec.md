## ADDED Requirements

### Requirement: A company record says when the register last changed it

The kvkCompany schema SHALL declare `lastChangedAt` (date-time), the moment the register last changed the entry. It MUST be optional.

#### Scenario: Gouden Korst changed this morning
- **WHEN** the seed writes Bakkerij De Gouden Korst with lastChangedAt today 09:14
- **THEN** reading the record answers lastChangedAt with that moment

#### Scenario: A record without it
- **WHEN** a company record has no lastChangedAt
- **THEN** it still validates
