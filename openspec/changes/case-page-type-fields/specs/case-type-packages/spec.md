## ADDED Requirements

### Requirement: The case page shows the fields its case type adds (REQ-CTP-FIELDS-01)

The case details card SHALL show each field its case type defines and the case answers as a row after the standard rows, labelled from its property definition. A case type that defines no fields SHALL add no row and no empty section.

#### Scenario: A case shows its case type's own fields


- **GIVEN** a case of case type Issue whose `properties` hold repository `example-org/example-repo` and issue number 42
- **WHEN** a handler opens the case page
- **THEN** the case details card SHALL show Repository and Issue number as rows after the standard rows

#### Scenario: A case type without own fields shows nothing extra


- **GIVEN** a case whose case type defines no property definitions
- **WHEN** a handler opens the case page
- **THEN** the card SHALL show only the standard rows
