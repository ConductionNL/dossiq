# cases-filter-labels-for-views Specification

## Purpose
What dossiq does for cases filter labels for views. The requirements were first written by the change `cases-filter-labels-for-views` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-cases-filter-labels-for-views/`) and cover: The cases list names waiting and handler as the board.

## Requirements

### Requirement: The cases list names waiting and handler as the board

The Cases page SHALL name the `waitingOnApplicant` filter "Status: wacht op inwoner" and the `assignee` filter
"Behandelaar" for a Dutch reader, on the Active line, under a saved view and in the edit dialog's criteria.

#### Scenario: Wacht op inwoner
@e2e exclude a label declaration read; covered by tests/vitest/filterLabelsChips.spec.js ('reads Status: wacht op inwoner for waitingOnApplicant') (vitest)
- GIVEN the saved view "Wacht op inwoner" (waitingOnApplicant true)
- THEN its criteria read "Status wacht op inwoner"

### Requirement: The cases list names a label filter Label

The Cases page SHALL name the `tags` filter "Label" on the Active line, so a link with `tags=wijk-noord` reads "Label: wijk-noord", as board DqCases draws it.

#### Scenario: A label filter on the Active line
@e2e exclude a label declaration read; covered by tests/vitest/casesLabelChip.spec.js::names the tags filter Label, in Dutch too (vitest)
- **GIVEN** the cases list filtered on the label wijk-noord
- **THEN** the Active line reads "Label: wijk-noord" with its own remove button
