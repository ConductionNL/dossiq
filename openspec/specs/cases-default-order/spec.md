# cases-default-order Specification

## Purpose
The cases list is in the order it says it is in: when it opens, it is sorted by deadline, nearest first.

## Requirements

### Requirement: The cases list opens sorted by deadline

The Cases page SHALL declare `defaultOrder: "deadline"`, a column it shows, so the list opens ordered by deadline and
the Deadline header carries `aria-sort="ascending"`.

#### Scenario: DqCases
@e2e exclude covered by tests/vitest/casesDefaultOrder.spec.js::opens sorted by deadline, as its count line says (vitest)

- **GIVEN** the cases list opened without an order in the address
- **THEN** the rows are ordered by deadline, earliest first, and the Deadline ("Termijn") header is marked sorted
