# case-linked-card Specification

## Purpose
What dossiq does for case linked card. The requirements were first written by the change `case-linked-card` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-case-linked-card/`) and cover: The case page lists its links in one side card; The full profile keeps the linked card and the money panels.

## Requirements

### Requirement: The case page lists its links in one side card

The case page SHALL place a `linked` widget titled "Linked" (nl "Gekoppeld") in its side column, right after Handling,
listing the leaves `filinq-documents`, `pipelinq-requests`, `shillinq-financial-documents-panel`,
`shillinq-contracts-panel`, `planninq-projects` and `dossiq-contract-links` in that order. It SHALL NOT place `planninq-projects` as a widget of its own.

#### Scenario: a Woo case with no fees, contract or projects
@e2e exclude the sentence is drawn by the `linked` widget of @conduction/nextcloud-vue, not by dossiq: tests/vitest/caseLinkedCard.spec.js ('says "Nothing linked yet" when nothing is linked...' and 'names the finance leaf "fees and payments" in its own words...') proves the configuration it is drawn from (the empty text, the nouns and their Dutch translations). Not asserted here: the rendered line "Leges en betalingen, contract en projecten: niets gekoppeld" and the "Nieuw project" and "Openen in Planninq" offers; those need a browser run.

- **GIVEN** a case with no payment requests, contract or projects
- **THEN** the Gekoppeld card reads "Leges en betalingen, contract en projecten: niets gekoppeld", the line of the drawn board DqCase
- **AND** the card gets that line from its leaves' nouns (the library's "{things}: nothing linked"), so the manifest names the nouns `fees and payments`, `contract` and `projects` and no empty text of its own
- **AND** the leaves' own actions, such as the planninq project actions, stay offered
- **AND** `tests/vitest/specsMatchPages.spec.js` checks the placement and the nouns

### Requirement: The full profile keeps the linked card and the money panels

The full profile SHALL place the same `linked` widget in the grid cell the Projects widget had. The money placements
SHALL name the leaves shillinq registers for rendering, `shillinq-payment-requests-panel` and `shillinq-contracts-panel`.

#### Scenario: an administrator on the full structure
@e2e exclude a manifest profile read; covered by tests/vitest/caseLinkedCard.spec.js ('sits in the grid cell the Projects widget had, with the same leaves': the full profile places the Linked card in the grid; 'case-payment-requests places shillinq-financial-documents-panel' and 'case-contract places shillinq-contracts-panel': the fees and contract panels are placed) (vitest)

- **GIVEN** `menu_structure` set to the full profile
- **THEN** the case page shows the Linked card in its grid, and the fees and contract panels render
