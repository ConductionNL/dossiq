# Delta: dashboard-widgets-on-demand

## ADDED Requirements

### Requirement: A Dashboard without dossiq widgets loads no dossiq translations

The script every Dashboard loads for dossiq's widgets SHALL be added without
dossiq's translation catalogue. The catalogue in the page's language SHALL load
once, before the first dossiq widget the Dashboard draws is mounted.

#### Scenario: No dossiq widget on the layout

- **GIVEN** a Dutch user whose Dashboard layout holds no dossiq widget
- **WHEN** the Dashboard loads
- **THEN** `apps/dossiq/l10n/nl.js` is not requested

#### Scenario: A dossiq widget on the layout

- **GIVEN** a Dutch user whose Dashboard layout holds the cases overview widget
- **WHEN** the Dashboard draws it
- **THEN** `apps/dossiq/l10n/nl.js` is requested once, before the widget mounts, and the widget shows its Dutch texts

#### Scenario: The catalogue does not load

- **GIVEN** the catalogue answers with an error
- **WHEN** the Dashboard draws a dossiq widget
- **THEN** the widget mounts with its English texts
