## ADDED Requirements

### Requirement: Conduction's issues run as a case type (REQ-CTP-ISSUE-01)

The package `conduction-issues` SHALL ship one case type `conduction-issue` with the statuses Nieuw, Opgepakt, In behandeling, In review, Opgelost and Gesloten, and the fields type, prioriteit, component, klant, melder, behandelaar, sprint and externeSleutel. It SHALL contain no issue-specific code.

#### Scenario: An issue follows the Jira-like flow

- **GIVEN** an issue in status In review
- **WHEN** the reviewer approves it
- **THEN** the case SHALL move to Opgelost, and from there to Gesloten or back to In behandeling

#### Scenario: A former Jira key is searchable

- **GIVEN** an issue with externeSleutel WOO-589
- **WHEN** a user searches for WOO-589
- **THEN** the issue SHALL be found
