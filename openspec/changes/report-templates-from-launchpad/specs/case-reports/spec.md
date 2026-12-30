## ADDED Requirements

### Requirement: Dossiq ships the case reports launchpad used to compute

Dossiq MUST ship the reports "Open cases by handler" and "Cases per area" as
templates of OpenRegister's report engine, with the titles, descriptions,
sources and groupings launchpad's definitions had.

#### Scenario: Open cases by handler

- **GIVEN** the merged Dossiq configuration
- **WHEN** the template `dossiq-open-cases-by-handler` is read
- **THEN** it counts the cases with `isFinalStatus` false per `assignee`, without a date field

#### Scenario: Cases per area

- **GIVEN** the merged Dossiq configuration
- **WHEN** the template `dossiq-cases-per-area` is read
- **THEN** it counts the cases started in the period by `startDate`, in total and per `district`
