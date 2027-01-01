## ADDED Requirements

### Requirement: Process mining figures are a report template

Dossiq MUST ship the report template `process-mining` in OpenRegister's `report-templates` register. The template MUST compute the time per status, the visits per status, the transitions, the weekly throughput and the throughput time of cases from the case's status history, for the period of the render and the case type given as its parameter.

#### Scenario: The template gives the same figures
@e2e exclude no screen in this slice; covered by tests/Unit/Service/ProcessMining/ProcessMiningTemplateParityTest.php (phpunit)

- **GIVEN** a fixture of cases with their status changes, and the figures the current process mining code produces for it
- **WHEN** the template `process-mining` renders through the engine for the same period and case type
- **THEN** every figure MUST equal the old output, except the differences this change names under "Deliberate differences"

#### Scenario: Only readable cases are counted
@e2e exclude no screen in this slice; the report engine applies the user's read rights, and the screen that renders the template comes with the follow-up PR

- **GIVEN** a user who can read some cases of a case type but not others
- **WHEN** the user renders the template
- **THEN** only the cases the user can read MUST be counted
