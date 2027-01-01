## ADDED Requirements

### Requirement: The consultation report is a report template

Dossiq MUST ship the report template `consultation` in OpenRegister's `report-templates` register. The template MUST list the waiting advice requests whose deadline lies in the period of the render, and MUST count the advice requests created in the period, and the late ones among them, per advisory body.

#### Scenario: The template gives the same figures
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationTemplateParityTest.php (phpunit: the template's sections and the old code on a fixture; an engine-rendered check follows with the move of the screen and routes in ConductionNL/dossiq#10439)

- **GIVEN** a fixture of advice requests and the figures the current consultation report code produces for it
- **WHEN** the template `consultation` renders through the engine for the same period
- **THEN** every figure MUST equal the old output, except the differences this change names under "Deliberate differences"

#### Scenario: Only readable requests are counted
@e2e exclude the engine reads every section with the rights of whoever renders it; tested in OpenRegister's report engine, not in dossiq

- **GIVEN** a user who can read some advice requests but not others
- **WHEN** the user renders the template
- **THEN** only the requests the user can read MUST be counted
