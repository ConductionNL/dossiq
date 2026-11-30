# Delta for dashboard

## REMOVED Requirements

### Requirement: REQ-DASH-030 A reader keeps their own arrangement of a dashboard

**Reason**: Ruben decided on 18 Oct 2026 (manifest Dashboard `_layoutNote`) that a page's layout is the administrator's, changed through buildiq and the same for every reader. No dossiq page declares `config.userLayout` and none has an in-page Edit button, so this requirement described behaviour the app deliberately does not have; its e2e test was red on every live run (live-launchpad-1, 29 Nov 2026). Removed by the coordinator's decision of 29 Nov 2026 21:45Z, option (a).

**Migration**: None for data: arrangements readers saved before 18 Oct are no longer read. `tests/vitest/layoutIsBuildiqs.spec.js` pins that no page declares `userLayout`. `tests/e2e/a-dashboard-the-reader-arranges.spec.ts` is retired.

## MODIFIED Requirements

### Requirement: REQ-DASH-031 The lists a handler wants are offered to the administrator by name

The Dashboard page SHALL declare `config.userWidgets` carrying the case lists
a handler would ask for and cannot configure: the cases they follow, and their
team's queue. They SHALL be offered by name to the ADMINISTRATOR, in the
"Add widget" dialog under the buildiq button (nextcloud-vue
`buildiq-adds-page-presets`), because the page's layout is the administrator's
and the same for every reader (REQ-DASH-030 removed). A reader SHALL NOT be
offered an add-widget dialog.

A preset SHALL carry its own type, title, register, schema and filter, so the
administrator adds it in one step and is asked for neither a register nor a
schema: a widget type that asks for one is a widget the administrator has to
rebuild from the schema, and a wrong filter arrives as a blank card rather
than a refusal.

#### Scenario: An administrator adds a list they did not have to configure

- **GIVEN** an administrator on the Dashboard in buildiq edit mode
- **WHEN** they open "Add widget" under the buildiq button
- **THEN** they SHALL be offered "Cases you follow" and "Your team's queue"
- **AND** adding one SHALL put the list on the page for every reader without asking for a register or a schema

@e2e exclude The dialog is nextcloud-vue's (tests/dialogs/CnAddWidgetModalPresets.spec.js, tests/components/CnBuildiqEditButtonPresets.spec.js); dossiq declares the presets, asserted in tests/vitest/dashboardUserLayout.spec.js. A browser run needs an administrator in buildiq edit mode.

#### Scenario: A reader is offered no add-widget dialog

- **GIVEN** a handler without buildiq rights on the Dashboard
- **WHEN** the page renders
- **THEN** it SHALL show no Add widget button and no in-page Edit button

@e2e exclude Pinned by tests/vitest/layoutIsBuildiqs.spec.js (no page declares userLayout) and tests/vitest/dashboardUserLayout.spec.js (no page declares allowEdit true).

### Requirement: REQ-DASH-029 Your team's queue is the unclaimed work of the reader's own teams

The `your-teams-queue` preset in the Dashboard's `config.userWidgets` SHALL
filter `assignedGroup` on `@myGroups` beside the Queue page's own conditions
(`assignee: "IS NULL"`, `isFinalStatus: false`, `statusHiddenInLists: false`,
`isDraft: false`, `isTemplate: false`). A team is a Nextcloud group, and
`@myGroups` resolves to the ids of the groups the reader is in. While those
load, and for a reader in no group, the list SHALL NOT fetch and SHALL show
its prompt, never every team's work.

This narrows REQ-DASH-031 (archived as REQ-DASH-024), whose second list was the shared queue because no
token could name the reader's groups.

#### Scenario: A handler sees only their own teams' unclaimed cases

- **GIVEN** a handler in the group `behandelaars` and not in `toezicht`
- **AND** an unclaimed open case with `assignedGroup: behandelaars` and one with `assignedGroup: toezicht`
- **WHEN** an administrator has added "Your team's queue" to the Dashboard and the handler opens it
- **THEN** the list SHALL show the first case and SHALL NOT show the second

@e2e exclude The filter is asserted in tests/vitest/dashboardUserLayout.spec.js and its resolution in nextcloud-vue's tests/utils/resolveFilterTokensMyGroups.spec.js; a browser run needs an administrator adding the preset under the buildiq button (nextcloud-vue buildiq-adds-page-presets) and the nextcloud-vue release that carries @myGroups.

#### Scenario: A reader in no team sees a prompt, not every team

- **GIVEN** a reader in no Nextcloud group
- **WHEN** the preset renders
- **THEN** it SHALL show its prompt and SHALL send no request

@e2e exclude Library behaviour, covered by nextcloud-vue's tests/utils/resolveFilterTokensMyGroups.spec.js.
