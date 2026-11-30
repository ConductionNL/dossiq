# case-page Delta: case-type-picks-its-tabs

## ADDED Requirements

### Requirement: A case type picks the tabs of its cases

A case type MAY list `tabs`, ids of the case page's tabs. A case of a type that lists tabs SHALL show those tabs, in that order, and no others; each listed tab SHALL still follow its own condition. A case of a type that lists none, or lists only ids the page does not have, SHALL show every tab as before. Every tab of the case page SHALL carry an id a case type can name.

#### Scenario: An inschrijving shows its own tabs
@e2e exclude covered by tests/vitest/caseTypePicksItsTabs.spec.js over the assembled manifest and nextcloud-vue's tabsFrom tests; the KvK case types that set tabs are lane C1's packages

- **GIVEN** a case type Inschrijving eenmanszaak with `tabs` ["overview", "case-files", "case-tasks-card", "case-timeline-panel"]
- **WHEN** a handler opens a case of that type
- **THEN** the tab strip reads Overview, Files, Tasks, History, in that order, and no other tab

#### Scenario: A case type without tabs
@e2e exclude covered by tests/vitest/caseTypePicksItsTabs.spec.js

- **GIVEN** a case type that lists no `tabs`
- **WHEN** a handler opens a case of that type
- **THEN** the case shows every tab, as before

### Requirement: The case type editor offers the case page keys

The case type page SHALL offer a Case page card whose edit dialog holds exactly `tabs`, `sideCards`, `headerActions` and `primaryAction`, in both the full and the simple structure.

#### Scenario: An administrator sets the tabs
@e2e exclude covered by tests/vitest/caseTypePicksItsTabs.spec.js

- **WHEN** an administrator opens a case type and its Case page card
- **THEN** they can set the tabs, side cards, header buttons and primary button of its cases there
