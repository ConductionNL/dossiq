## ADDED Requirements

### Requirement: The case type page lists the forms that open it (REQ-CTBF-01)

The Fields tab of the case type page SHALL list every form of another app that opens a case of the type. Each form is listed with its owning app, and either how many fields it maps or its first finding. Its state is shown as "Mapping fits", or as the finding's code when the mapping no longer fits the case schema or the case type's intake requirements. The list SHALL be judged the way publishing judges it (`BoundFormsCheck`), fitting forms included. `GET /api/case-types/{id}/bound-forms` SHALL answer 404 for a case type the caller may not read.

#### Scenario: a fitting and a broken form

- **GIVEN** portaliq forms Aanvraag omgevingsvergunning (12 fields mapped, fits) and Melding sloop (required field soortBouwwerk unmapped), both bound to case type Omgevingsvergunning
- **WHEN** an administrator opens the Fields tab of Omgevingsvergunning
- **THEN** Aanvraag omgevingsvergunning reads "portaliq · 12 fields mapped" with "Mapping fits"
- **AND** Melding sloop reads its finding with `required-unmapped`

#### Scenario: no forms

- **GIVEN** a case type no form of another app opens
- **WHEN** its Fields tab is opened
- **THEN** the card reads "No form of another app opens this case type"
