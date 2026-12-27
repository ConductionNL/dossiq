# case-type-side-cards-per-tab Specification

## Purpose
The case type page's side column follows the open tab, as the boards draw it.

## Requirements

### Requirement: The case type side column follows the open tab

Every tab of `case-type-panels` SHALL have an id. The side column SHALL show the publish check beside Overview only,
Versions beside every tab but Fields, Data beside every tab but Overview and Fields, History beside Phases and tasks,
and the parent type beside Fields. The Overview body SHALL NOT show the publish check.

#### Scenario: Overview
@e2e exclude covered by tests/vitest/caseTypeSideCardsPerTab.spec.js ("shows the board's cards beside Overview, Phases and tasks and Fields") (vitest)

- **GIVEN** a case type page on Overview
- **THEN** the side column shows Versions and Check, as on board DqCaseTypeOverview

#### Scenario: Fields

- **GIVEN** a case type page on Fields
- **THEN** the side column shows the parent type only

#### Scenario: The tabs take the open tab's height (dossiq#6399)
@e2e exclude covered by tests/vitest/caseTypePanelsTakeTheOpenTabsHeight.spec.js::take the open tab's height and tests/vitest/caseTypePanelsTakeTheOpenTabsHeight.spec.js::keep the full width and their first guess at the height (vitest)

- **GIVEN** the case type page at 1024px wide, where the side cards sit under the tabs
- **WHEN** a tab is open
- **THEN** the side cards SHALL follow directly under that tab's last card, on every tab
- **AND** a tab taller than the tabs' first-paint height (`gridHeight`) SHALL show all of it, without an inner scroll
