## ADDED Requirements

### Requirement: A team may let a resident read who handles the case

A case MUST carry `assigneePublicName`. It SHALL hold the display name of the case's assignee when the team the case is assigned to (`organisatieRol` bound by `ncGroupId`) has `publishesHandlerName` true, and SHALL be empty otherwise. `publishesHandlerName` MUST default to false. `assigneePublicName` MUST be on the citizen case fields and MUST NOT be on the citizen detail fields.

#### Scenario: A team that opts in
- **GIVEN** team Registratie with `publishesHandlerName` true
- **AND** a case of that team assigned to Sanne Verhoeven
- **WHEN** the case is saved
- **THEN** `assigneePublicName` is "Sanne Verhoeven"

#### Scenario: The default keeps the handler internal
- **GIVEN** a team that does not set `publishesHandlerName`
- **WHEN** a case of that team assigned to a colleague is saved
- **THEN** `assigneePublicName` is empty
- **AND** the resident's facts list shows no new row
