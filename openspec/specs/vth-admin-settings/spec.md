---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# vth-admin-settings Specification

## Purpose
Provides administrators a single VTH configuration page with tabs for Workflows, Leges Rules, Beschikking Templates, Inspection Checklists, and DSO Settings. Administrators can manage the three VTH workflows, build versioned inspection checklists with reorderable typed items and a mobile preview, and configure validated DSO integration settings persisted via the SettingsService.
## Requirements
### Requirement: VTH configuration settings page

The system SHALL provide an admin VTH configuration page with tabs for Workflows, Leges Rules, Beschikking Templates, Inspection Checklists, and DSO Settings.

**Spec ref**: REQ-VTH-008, REQ-VTH-008-A

#### Scenario: Workflow management tab

- **WHEN** an administrator opens the Workflows tab
- **THEN** the three VTH workflows SHALL be listed with version, active status, and activate/deactivate, view (diagram), and download (JSON) actions

### Requirement: Inspection checklist configuration

The system SHALL provide an admin tab to create and edit inspection checklists by case type, with reorderable typed items and versioned saves.

**Spec ref**: REQ-VTH-002-C, REQ-VTH-008-D

#### Scenario: Configure a checklist

- **WHEN** an administrator adds items (question, type, required flag, help text), reorders them, and saves
- **THEN** a new versioned checklist SHALL be created and a mobile preview SHALL be available

### Requirement: DSO settings

The system SHALL provide an admin tab to configure DSO integration settings, persisted via SettingsService.

**Spec ref**: REQ-VTH-008

#### Scenario: Save DSO settings
@e2e exclude spec drift, no test can hold here: the app has no DSO enable flag, no OpenConnector endpoint, no deadline warning thresholds and no beschikking-template selection among its settings keys (`SettingsService::CONFIG_KEYS`), the DSO warning weeks were moved onto the terms by the repair step `MoveOwnDeadlineClocksOntoTerms`, and the DSO intake runs as a shipped package; saving settings is validated by `SettingValueRules` and covered with the rest of the settings saves

- **WHEN** an administrator sets the enable flag, OpenConnector endpoint, deadline warning thresholds, and beschikking-template selections and saves
- **THEN** the settings SHALL be validated (numbers ≥ 0, endpoint a valid URL) and persisted via SettingsService


### Requirement: VTH MUST show the advice and public notice settings beside the checklists

The VTH tab SHALL lay Inspection checklists, Advice and advisers, Public notices and Enforcement strategy out three abreast. Advice and advisers SHALL show the standard term and the reminder from the consultation settings and the active advisory bodies with how each is reached. Public notices SHALL show the template, the publication date rule and the objection period of six weeks after the publication date (Awb 6:7) unless the case type sets its own; a template or rule that is not set SHALL read Not set.

#### Scenario: The advisers
@e2e exclude covered by tests/vitest/settingsBoardBlocks.spec.js ('names the advisers with how they are reached') (vitest)

- **GIVEN** the advisory bodies Welstandscommissie (internal) and Brandweer (external, with an email address)
- **THEN** Advisers reads "Welstandscommissie (internal), Brandweer (external, by email)"

### Requirement: A package shows its configuration on its own admin tab (REQ-VAS-PKG-01)

An installed package that declares an admin tab SHALL get a tab in dossiq's Nextcloud admin settings with the title it declares, listing the configuration it ships in one card "Installed by <package> <version>": a row per kind (its case types, flows, fee rules, decision templates, connections and checklists) with its count and its published and draft state, each row unfolding to its items, each item opening the generic editor for that item. The VTH package SHALL declare the tab board DqVthSettings draws.

#### Scenario: The VTH tab lists what the package installed

- **GIVEN** the VTH package is installed
- **WHEN** an administrator opens dossiq's admin settings
- **THEN** a tab "VTH" SHALL list the six case types, the flows with their draft or published state, the fee rules, the decision templates, the DSO connection state and the three checklists
- @e2e tests/e2e/package-admin-tab.spec.ts

#### Scenario: An uninstalled package has no tab

- **GIVEN** the subsidie package is not installed
- **WHEN** an administrator opens dossiq's admin settings
- **THEN** no subsidie tab SHALL be shown
- @e2e tests/e2e/package-admin-tab.spec.ts

### Requirement: A case that came in through DSO can be forwarded or shared from the case (REQ-VAS-DSO-01)

A case whose source is the DSO SHALL offer "Doorsturen naar ander bevoegd gezag" and "Samenwerking starten" on the case page, calling the DSO routes, and SHALL show the outcome on the case history.

#### Scenario: Forwarding a DSO permit

- **GIVEN** a permit case that came in through the DSO
- **WHEN** the handler forwards it to another authority with a reason
- **THEN** the forward SHALL be sent through the DSO route and the case history SHALL record it
- @e2e exclude the DSO is an external system; asserted with the DSO mock in Newman (`tests/integration/packages/dso-intake.postman_collection.json`)
