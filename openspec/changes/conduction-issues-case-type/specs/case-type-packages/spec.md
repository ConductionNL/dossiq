## ADDED Requirements

### Requirement: Conduction's issues run as a case type (REQ-CTP-ISSUE-01)

The package `conduction-issues` SHALL ship one case type `conduction-issue` with the statuses Nieuw, Refinement, Opgepakt, In behandeling, In review, Te deployen, Opgelost and Gesloten, and the fields type, prioriteit, component, klant, melder, behandelaar, sprint and externeSleutel. It SHALL contain no issue-specific code.

#### Scenario: An issue follows the Jira-like flow

- **GIVEN** an issue in status In review
- **WHEN** the reviewer approves it
- **THEN** the case SHALL move to Opgelost, and from there to Gesloten or back to In behandeling

#### Scenario: A refined issue and a fix waiting for deployment

- **GIVEN** an issue in Nieuw that needs working out before anyone can pick it up
- **WHEN** a handler refines it
- **THEN** the case SHALL move to Refinement, and from there to Opgepakt, In behandeling or Gesloten
- **AND** a fix approved in In review MAY move to Te deployen first, and from there to Opgelost, or back to In behandeling

#### Scenario: A former Jira key is searchable

- **GIVEN** an issue with externeSleutel WOO-589
- **WHEN** a user searches for WOO-589
- **THEN** the issue SHALL be found
