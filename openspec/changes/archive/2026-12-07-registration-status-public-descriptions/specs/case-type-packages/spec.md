## ADDED Requirements

### Requirement: A first registration's statuses carry words for the applicant
Every status type in the `handelsregister-inschrijving` package SHALL carry a `publicDescription` in Dutch and
English, written for the applicant, so a portal can say what the status means without publishing the handler's
`description`.

#### Scenario: The applicant opens a registration under assessment
- **GIVEN** the `handelsregister-inschrijving` package is installed
- **AND** a registration case is in status Beoordeling
- **WHEN** the applicant's portal reads the case
- **THEN** `statusPublicDescription` reads "Je opgave is gecontroleerd. We nemen nu een besluit."
- **AND** the case's steps carry that description on the Beoordeling step

#### Scenario: The handler's description stays inside
- **GIVEN** a status type of the package
- **WHEN** a portal reads its public description
- **THEN** it reads the `publicDescription`, never the internal `description`
