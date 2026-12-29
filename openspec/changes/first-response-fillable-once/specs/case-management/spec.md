## ADDED Requirements

### Requirement: A case's first response is filled once

The case schema SHALL declare `firstResponseAt` `immutable` and not `readOnly`, so an update MAY
fill it while the stored case has none, and SHALL be refused when it changes a stored value.

#### Scenario: An empty first response is filled by an update
- **GIVEN** a stored case without `firstResponseAt`
- **WHEN** an update writes it
- **THEN** the write is not refused on `firstResponseAt`
- @e2e exclude schema declaration without UI of its own; covered by PHPUnit (CaseFirstResponseFillableOnceTest)

#### Scenario: A stored first response is not changed
- **GIVEN** a stored case with `firstResponseAt`
- **WHEN** an update writes another value
- **THEN** the write is refused on `firstResponseAt`
- @e2e exclude schema declaration without UI of its own; covered by PHPUnit (CaseFirstResponseFillableOnceTest)

#### Scenario: The same first response again passes
- **GIVEN** a stored case with `firstResponseAt`
- **WHEN** an update writes the same value
- **THEN** the write is not refused on `firstResponseAt`
- @e2e exclude schema declaration without UI of its own; covered by PHPUnit (CaseFirstResponseFillableOnceTest)
