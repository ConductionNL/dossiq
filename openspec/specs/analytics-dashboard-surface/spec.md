# analytics-dashboard-surface Specification

## Purpose

Dossiq's analytics pages (process mining, terms, lead time) are manifest dashboard pages built from widgets on the shared grid, with the page supplying the heading and filters and no dashboard nested inside a widget.

Archived from `openspec/changes/archive/2026-12-05-page-topology-cleanup/`.

## Requirements

### Requirement: Every analytics dashboard is a manifest dashboard page composed of widgets

Each of procest's three analytics surfaces — deadline monitoring, processing time,
and process mining — SHALL be declared as a `type: "dashboard"` page whose
`config.widgets` and `config.layout` compose the surface out of nc-vue leaf
widgets. A dashboard page SHALL NOT delegate its whole body to a single custom
component, and SHALL NOT be declared as `type: "custom"`.

The page header (title, subtitle, period/filter controls) SHALL be supplied by
the dashboard page type, not re-implemented inside a slot component.

#### Scenario: The three analytics pages share one render path
@e2e exclude covered by tests/vitest/analyticsDashboardPages.spec.js (vitest)

- **GIVEN** the manifest pages `TermijnDashboard`, `Doorlooptijd` and `ProcessMiningDashboard`
- **THEN** each declares `type: "dashboard"`
- **AND** each declares two or more entries in `config.widgets`
- **AND** none declares `type: "custom"` or a top-level `component`

#### Scenario: A dashboard page renders exactly one page heading

- **GIVEN** a user opens any of the three analytics dashboards
- **THEN** the page renders exactly one page heading (`<h1>`), supplied by the page type, as on board DqProcessAnalysis
- **AND** each widget carries its own `<h2>` widget title
- **AND** no widget slot component renders its own page-level heading or subtitle

### Requirement: No dashboard page nests a dashboard inside its own widget slot

A `type: "dashboard"` page SHALL NOT declare a widget whose slot component itself
renders a dashboard page host. A single widget occupying the full grid
(`gridWidth: 12`, `gridHeight: 12`) whose slot renders a complete bespoke
dashboard is the dashboard-in-dashboard antipattern and SHALL NOT ship.

#### Scenario: The dashboard-antipattern gate is green
@e2e exclude CI gate with no screen of its own: `hydra-gate-dashboard-antipattern` runs as part of `quality / Hydra Gates` on every pull request

- **GIVEN** the procest repository
- **WHEN** `hydra-gate-dashboard-antipattern` runs
- **THEN** it reports no findings

#### Scenario: No widget occupies the entire grid alone
@e2e exclude partly covered by tests/vitest/analyticsDashboardPages.spec.js (vitest: the three analytics pages each hold at least two widgets and no custom component; the other dashboard pages are checked by the dashboard-antipattern gate)

- **GIVEN** any `type: "dashboard"` page in the manifest
- **THEN** its `config.layout` contains more than one entry, or its single entry does not span the full 12x12 grid
- **UNLESS** the single entry is a widget of a library type (`work-queue`, as `PersonalQueue`'s `personal-queue`) on a page whose only job is that widget: the rule forbids a bespoke dashboard inside a dashboard page, not a library widget that is the page
- **AND** `tests/vitest/specsMatchPages.spec.js` checks the rule against `src/manifest.json`
