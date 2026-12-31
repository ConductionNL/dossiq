## MODIFIED Requirements

### Requirement: Current Implementation Status

The implementation notes MUST name the manifest dashboard page `Dashboard` in `src/manifest.json` and its widgets, and MUST NOT name `src/views/Dashboard.vue` or the removed `src/views/dashboard/` components (`KpiCards`, `StatusChart`, `OverduePanel`, `ActivityFeed`).

#### Scenario: Implementation notes name what renders the dashboard
- **GIVEN** the dashboard spec
- **WHEN** it is searched for the removed dashboard Vue files
- **THEN** it names none of them and points at the manifest dashboard page and its widgets
