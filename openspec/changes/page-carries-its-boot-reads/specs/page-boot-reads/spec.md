# Delta: page-boot-reads

## ADDED Requirements

### Requirement: Every dossiq page carries the reads its shell asks at boot

The SPA page SHALL carry, in its initial state, the answers of the GETs every
page's shell sends at boot: `GET /api/manifest`, `GET /api/settings`,
`GET /api/me/team` and `GET /api/preferences/cn_saved_view_menu`, answered
for the signed-in user through the same controller actions, and, for an
administrator only, the setup status as nextcloud-vue's `setup_status`. A
read that does not answer 200, or fails, SHALL be left out so the browser
asks it. The browser SHALL answer the first GET of each carried path from
the page and send every later one to the server.

#### Scenario: A reader opens a dossiq page

- **GIVEN** a signed-in reader
- **WHEN** any dossiq page loads
- **THEN** none of the four reads is sent as a request; the page answers them from its initial state

#### Scenario: The settings change after load

- **GIVEN** a page that served the settings from its initial state
- **WHEN** the settings are read again (after a save or a refresh)
- **THEN** the read goes to the server

#### Scenario: A reader who is not an administrator

- **GIVEN** a reader without admin rights
- **WHEN** a dossiq page loads
- **THEN** no setup status is carried, and the shell asks it as before
