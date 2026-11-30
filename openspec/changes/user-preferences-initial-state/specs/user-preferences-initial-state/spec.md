# user-preferences-initial-state

## ADDED Requirements

### Requirement: Dossiq's page carries the reader's preferences

Dossiq's own logged-in page SHALL provide `user_preferences` as initial state:
an object of every preference the reader stored through
`PUT /api/preferences/{key}` (key without its storage prefix) to the stored
value (an empty list when none is set, which nextcloud-vue reads as nothing set). Other apps' pages and public pages SHALL get
nothing.

#### Scenario: The reader's preferences ride with the page

- **GIVEN** the reader stored `columns.Cases` = `["title"]`
- **WHEN** dossiq's page renders
- **THEN** `user_preferences` is `{ "columns.Cases": "[\"title\"]" }`

#### Scenario: Other user values are not carried

- **GIVEN** the reader has a dossiq user value `setup_dismissed_version` (not a preference)
- **WHEN** dossiq's page renders
- **THEN** `user_preferences` does not hold it

#### Scenario: Another app's page gets nothing

- **WHEN** the Files page renders
- **THEN** no `user_preferences` is provided
