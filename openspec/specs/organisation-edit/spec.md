# organisation-edit Specification

## Purpose
An organisation's name and description can be edited from its page.

## Requirements

### Requirement: An organisation is edited from its page

`EnvironmentOrganisationDetail` SHALL offer Edit in its header: an `open-form` action that reads the organisation from
`/apps/openregister/api/organisations/{uuid}` and saves its name and description there with PATCH.

#### Scenario: Rename an organisation
@e2e exclude covered by tests/vitest/organisationEditAction.spec.js (the open-form action, its PATCH endpoint and its fields) and tests/vitest/organisationHeaderActions.spec.js ("edits the name and description through OpenRegister's organisation endpoint") (vitest); the saved name comes from OpenRegister's own organisation endpoint

- **GIVEN** an organisation's page
- **WHEN** the administrator picks "Bewerken", changes the name and saves
- **THEN** OpenRegister stores the new name and the page shows it
