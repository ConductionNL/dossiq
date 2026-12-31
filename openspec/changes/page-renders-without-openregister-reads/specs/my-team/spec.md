## ADDED Requirements

### Requirement: The page carries the teams without reading OpenRegister

Dossiq's page MUST NOT read the organisation roles (an OpenRegister search) while it renders. The `me_team` initial state MUST be the answer `GET /api/me/team` last gave the same user, kept for at most ten minutes. When no answer is kept the page MUST carry no `me_team`, and the frontend MUST ask `GET /api/me/team` after the page has loaded.

#### Scenario: OpenRegister is slow and the page still renders
@e2e exclude covered by MyTeamInitialStateListenerTest::testNothingWithoutAKeptAnswer and CarriedTeamsTest (phpunit): a slow OpenRegister cannot be staged in the Playwright environment; the listener no longer has a dependency that reads OpenRegister.

- **GIVEN** an OpenRegister search over the organisation roles that takes longer than a minute
- **AND** no kept answer for Pieter
- **WHEN** Pieter opens `/apps/dossiq/`
- **THEN** the page renders without waiting on that search
- **AND** it carries no `me_team`, so the team queue asks `GET /api/me/team`

#### Scenario: A kept answer travels with the next page
@e2e exclude covered by MyTeamControllerTest::testTheAnswerIsKeptForThePage and MyTeamInitialStateListenerTest::testDossiqsPageCarriesTheKeptAnswer (phpunit).

- **GIVEN** `GET /api/me/team` answered Pieter's teams five minutes ago
- **WHEN** Pieter opens `/apps/dossiq/`
- **THEN** the page carries that answer as `me_team`

#### Scenario: An unreadable answer is not kept
@e2e exclude covered by MyTeamControllerTest::testTheAnswerIsKeptForThePage (phpunit).

- **GIVEN** the organisation roles cannot be read
- **WHEN** `GET /api/me/team` answers 503
- **THEN** nothing is kept, and the next page carries no `me_team`
