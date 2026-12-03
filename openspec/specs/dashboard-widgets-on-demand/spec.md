---
status: done
openspec_changes:
  - dashboard-widgets-on-demand
---

# Dashboard widgets on demand

## Purpose

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page. dossiq's widgets therefore register only their ids on every Dashboard and
load their code, the shared nextcloud-vue chunk and the library stylesheet when
the Dashboard draws one of them, so a Dashboard without dossiq widgets pays
nothing for dossiq.

## Requirements

### Requirement: A Dashboard without dossiq widgets loads none of their code

dossiq's Nextcloud Dashboard widgets SHALL load their components, the shared
nextcloud-vue chunk and the library stylesheet only when the Dashboard draws a
dossiq widget. The script every Dashboard loads for them SHALL only register
the widget ids with `OCA.Dashboard`.

#### Scenario: No dossiq widget on the layout

- **GIVEN** a user whose Dashboard layout holds no dossiq widget
- **WHEN** the Dashboard loads
- **THEN** dossiq-shared-nc-vue.js, dossiq-shared-vendor.js and css/nextcloud-vue.css are not requested

#### Scenario: A dossiq widget on the layout

- **GIVEN** a user whose Dashboard layout holds the cases overview widget
- **WHEN** the Dashboard draws it
- **THEN** the widgets module loads, the library stylesheet is linked once, and the widget renders as before
