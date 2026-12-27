# case-type-overview-cards Specification

## Purpose
The case type Overview and phase board carry the cards and links the boards draw.

## Requirements

### Requirement: The case type Overview shows the board's cards

The Overview tab SHALL show Statuses, Rules, Rights, Personal data and Translations in that order, Personal data and
Translations side by side. The Rules card SHALL list the case schema's rules from OpenRegister with an On or Off pill.

#### Scenario: Overview
@e2e exclude covered by tests/vitest/caseTypeOverviewCards.spec.js ("shows the board's cards in its order") (vitest)

- **GIVEN** a case type page on Overview
- **THEN** it shows Statussen, Regels, Rechten, Privacy and Vertalingen, as on board DqCaseTypeOverview

### Requirement: The phase board opens the case type's workflow

The phase board SHALL carry a header link "View as flow" to `WorkflowDefinitionDetail` with the case type's
`workflowDefinition` as its id.

#### Scenario: Phases and tasks
@e2e exclude covered by tests/vitest/caseTypeOverviewCards.spec.js ("links View as flow to the case type's workflow canvas") (vitest)

- **GIVEN** a case type with a workflow, on Phases and tasks
- **THEN** "Bekijken als flow" opens that workflow
