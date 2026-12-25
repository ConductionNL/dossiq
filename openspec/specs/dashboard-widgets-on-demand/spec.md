---
status: done
openspec_changes:
  - dashboard-widgets-on-demand
  - dashboard-widgets-translations-on-demand
---

# Dashboard widgets on demand

## Purpose

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page. dossiq's widgets therefore register only their ids on every Dashboard and
load their code, the shared nextcloud-vue chunk and the library stylesheet when
the Dashboard draws one of them, so a Dashboard without dossiq widgets pays
nothing for dossiq. The script dossiq adds to Mail's page follows the same
rule for its translations (change `dashboard-widgets-translations-on-demand`).

## Requirements

### Requirement: A Dashboard without dossiq widgets loads none of their code

dossiq's Nextcloud Dashboard widgets SHALL load their components, the shared
nextcloud-vue chunk and the library stylesheet only when the Dashboard draws a
dossiq widget. The script every Dashboard loads for them SHALL only register
the widget ids with `OCA.Dashboard`.

#### Scenario: No dossiq widget on the layout loads no widget code

- **GIVEN** a user whose Dashboard layout holds no dossiq widget
- **WHEN** the Dashboard loads
- **THEN** dossiq-shared-nc-vue.js, dossiq-shared-vendor.js and css/nextcloud-vue.css are not requested

#### Scenario: A dossiq widget on the layout loads its code once

- **GIVEN** a user whose Dashboard layout holds the cases overview widget
- **WHEN** the Dashboard draws it
- **THEN** the widgets module loads, the library stylesheet is linked once, and the widget renders as before

### Requirement: A Dashboard without dossiq widgets loads no dossiq translations

The script every Dashboard loads for dossiq's widgets SHALL be added without
dossiq's translation catalogue. The catalogue in the page's language SHALL load
once, before the first dossiq widget the Dashboard draws is mounted.

#### Scenario: No dossiq widget on the layout loads no translations

- **GIVEN** a Dutch user whose Dashboard layout holds no dossiq widget
- **WHEN** the Dashboard loads
- **THEN** `apps/dossiq/l10n/nl.js` is not requested

#### Scenario: A dossiq widget on the layout loads its translations once

- **GIVEN** a Dutch user whose Dashboard layout holds the cases overview widget
- **WHEN** the Dashboard draws it
- **THEN** `apps/dossiq/l10n/nl.js` is requested once, before the widget mounts, and the widget shows its Dutch texts

#### Scenario: The catalogue does not load
@e2e exclude a failed network load no browser run can force; covered by tests/vitest/dashboardWidgetsOnDemand.spec.js ('mounts in English when the catalogue does not load') (vitest)

- **GIVEN** the catalogue answers with an error
- **WHEN** the Dashboard draws a dossiq widget
- **THEN** the widget mounts with its English texts

### Requirement: Mail's page carries no dossiq translations

The script dossiq adds to Mail's page SHALL be added without dossiq's
translation catalogue. The page SHALL carry the case section's title in the
reader's language; the New case dialog SHALL load the catalogue when it opens,
before it renders.

#### Scenario: A Dutch reader opens Mail
@e2e exclude Needs the Mail app on the instance; the script's catalogue-free file name is asserted in tests/Unit/Listener/MailCreateDialogListenerTest.php::testTheScriptIsAddedWithoutTheCatalogue, the carried "Zaak" title in ::testMailsPageCarriesTheTranslatedCaseTitle and tests/vitest/mailCreateDialog.spec.js ('titles the section with the title the page carries').

- **GIVEN** a Dutch reader
- **WHEN** Mail's page loads
- **THEN** `apps/dossiq/l10n/nl.js` is not requested and the panel's case section is titled "Zaak"

#### Scenario: New case from a mail
@e2e exclude Needs the Mail app on the instance; asserted in tests/vitest/mailCreateDialog.spec.js ('asks for no catalogue until the dialog opens, then loads it before the dialog').

- **WHEN** the reader presses "+ New case from this mail"
- **THEN** `apps/dossiq/l10n/nl.js` loads once, before the dialog renders in Dutch
