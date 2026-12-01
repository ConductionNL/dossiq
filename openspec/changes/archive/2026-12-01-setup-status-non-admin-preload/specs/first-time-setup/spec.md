# first-time-setup Delta: setup-status-non-admin-preload

## ADDED Requirements

### Requirement: A user's page does not ask for the admin-only setup status

The SPA page SHALL preload `setup_status` as `{forbidden: true}` for a signed-in user who is not an administrator, so the shell settles without calling `GET /api/setup/status`. An administrator's page SHALL NOT carry that preload.

#### Scenario: A user opens Dossiq
- **GIVEN** sanne is signed in and is not an administrator
- **WHEN** she opens any Dossiq page
- **THEN** the page's initial state holds `setup_status` = `{forbidden: true}`
- **AND** the shell does not request `/apps/dossiq/api/setup/status`

#### Scenario: An administrator opens Dossiq
- **GIVEN** admin is signed in and is an administrator
- **WHEN** they open any Dossiq page
- **THEN** the page carries no `setup_status` initial state
- **AND** the shell reads the live setup status as before
