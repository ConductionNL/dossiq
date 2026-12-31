# organisation-history-tab Specification

## Purpose
An organisation's page shows what happened to it: a Historie tab lists its status changes and updates, newest first.

## Requirements

### Requirement: An organisation shows its history

`EnvironmentOrganisationDetail` SHALL have a Historie tab (Record history) after Billing that lists the organisation's audit-trail entries
with action `organisation.status_changed` or `organisation.updated`, newest first, each with the user and the date.

#### Scenario: A suspended organisation
@e2e exclude covered by tests/vitest/organisationHistoryTab.spec.js ('reads this organisation\'s audit trail for status changes and updates, newest first', 'names each entry by its action and gives the user and the date') (vitest)

- **GIVEN** an organisation an administrator suspended
- **THEN** its Historie tab lists "Status gewijzigd" with the administrator's name and the date
