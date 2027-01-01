## ADDED Requirements

### Requirement: Process mining figures are a report template

Dossiq MUST ship the report template `process-mining` in OpenRegister's `report-templates` register. The template MUST compute the time per status, the visits per status, the transitions, the weekly throughput and the throughput time of cases from the case's status history, for the period of the render and the case type given as its parameter.

#### Scenario: The template gives the same figures
@e2e exclude covered by tests/Unit/Service/ProcessMining/ProcessMiningTemplateParityTest.php (phpunit: the template's section settings, and the old classes against the engine's documented counting on a fixture; an engine-rendered check follows with the move of the screen and route in ConductionNL/dossiq#10441)

- **GIVEN** a fixture of cases with their status changes, and the figures the current process mining code produces for it
- **WHEN** the template `process-mining` renders through the engine for the same period and case type
- **THEN** every figure MUST equal the old output, except the differences this change names under "Deliberate differences"

#### Scenario: Only readable cases are counted
@e2e exclude the engine reads every section with the rights of whoever renders it; tested in OpenRegister's report engine (ConductionNL/openregister#17184, status history as a data source, and docs/Features/report-template-status-history.md), not in dossiq

- **GIVEN** a user who can read some cases of a case type but not others
- **WHEN** the user renders the template
- **THEN** only the cases the user can read MUST be counted
