## ADDED Requirements

### Requirement: The retention report is computed by the report engine

The retention report SHALL be the report templates `retention`, `retention-overdue` and
`retention-by-year`, shipped by dossiq as seed objects in OpenRegister's report-templates
register, and the app SHALL carry no code that computes its figures.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of closed cases and the figures the former retention report code produced for it
- **WHEN** the template `retention` renders through the engine for the same year
- **THEN** the number to destroy, the number to transfer and the list of that year's cases equal the former output
- **AND** the overdue count of `retention-overdue` and the per-year counts of `retention-by-year` equal it too

#### Scenario: The screen and the route read the engine
- **GIVEN** the retention report in dossiq
- **WHEN** a user opens it or a caller asks for its figures or an export
- **THEN** the figures come from the engine's json render and the exports from its writers
- **AND** only the cases the user may read are counted

#### Scenario: The app's own report code is gone
- **GIVEN** dossiq main after this change
- **WHEN** the tree is searched for `RetentionFigures` and `RetentionReport`
- **THEN** neither class exists and the route answers from the engine render
