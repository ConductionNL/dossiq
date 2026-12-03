# my-work

## ADDED Requirements

### Requirement: An overdue case is marked on its page and in the case list (REQ-CRS-34)

A case past its deadline SHALL be marked overdue on its case page and on its row in the case list. A case due today SHALL NOT be marked overdue.

Rows: `8.2` (dossiq matrix).

#### Scenario: One late, one due today
@e2e exclude the countdown is covered by tests/vitest/deadlineCountdown.spec.js; the header row is in tests/e2e/case-header.spec.ts
- **GIVEN** a case one day past its deadline and a case due today
- **WHEN** you open the case list
- **THEN** only the first row is marked overdue
