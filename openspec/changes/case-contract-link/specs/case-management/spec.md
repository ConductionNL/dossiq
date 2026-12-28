## ADDED Requirements

### Requirement: A synced case shows a link to its outside issue

The case detail page SHALL show an "Open in <source>" link read from the case's contract, and SHALL NOT store the URL on the case.

#### Scenario: A synced case shows its link
- **WHEN** the case page opens for a case with a contract that has `originUrl`
- **THEN** it shows "Open in <source>" linking to that URL

#### Scenario: An unsynced case shows nothing
- **WHEN** the case page opens for a case without a contract
- **THEN** no link and no empty block is shown
