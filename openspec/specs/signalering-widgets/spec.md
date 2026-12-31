---
status: in-progress
openspec_changes:
  - dashboard-tiles
retrofit_extensions:
  - REQ-001
  - REQ-002
  - REQ-003
---

# Signalering Widgets Specification

## Purpose

The signalering (alerting) widgets provide proactive deadline awareness on the Dossiq dashboard. They surface time-sensitive alerts so case handlers can act before deadlines pass: cases approaching their processing deadline, tasks approaching their due date, and cases that have gone stagnant with no recent activity.

**Feature tier**: V1

## Data Sources

All signalering widget data is computed client-side from the same OpenRegister collections already fetched by the main dashboard:
- **Cases**: schema `case` — filtered by non-final status, deadline proximity, and dateModified recency
- **Tasks**: schema `task` — filtered by current user assignment and due date proximity
- **Case Types**: schema `caseType` — for case type name resolution

## Requirements

### Requirement: Deadline Alerts Widget [V1]

The dashboard SHALL display a Deadline Alerts widget that lists cases approaching their processing deadline and cases already overdue, enabling proactive case management. The widget uses a configurable warning threshold (default: 3 days) to identify "at risk" cases before they become overdue. The widget RENDERS as a titled card ("Deadline Alerts") in the in-app dashboard grid with a data-independent empty-state — these UI surfaces are browser-verifiable; the data-row/sort/navigation behaviours require pre-seeded cases with specific dates and stay excluded per-scenario.

#### Scenario: Cases approaching deadline within warning threshold
@e2e tests/e2e/nc-dashboard-signal-widgets-order.spec.ts
- **WHEN** there are 2 open cases with deadlines within the next 3 days (warning threshold) and 1 case with deadline in 5 days
- **THEN** the Deadline Alerts widget MUST display the 2 at-risk cases
- **THEN** each case MUST show: title, identifier, case type name, days remaining, and assigned handler
- **THEN** cases MUST be sorted by days remaining ascending (most urgent first)
- **THEN** the case with 5 days remaining MUST NOT appear in the widget

#### Scenario: Overdue cases shown above at-risk cases
@e2e tests/e2e/nc-dashboard-signal-widgets-order.spec.ts
- **WHEN** there are 2 overdue cases (3 days overdue, 1 day overdue) and 1 at-risk case (due tomorrow)
- **THEN** the widget MUST display overdue cases in a section above at-risk cases
- **THEN** overdue cases MUST use a red/error severity indicator
- **THEN** at-risk cases MUST use a yellow/warning severity indicator
- **THEN** overdue cases MUST be sorted by days overdue descending (most overdue first)

#### Scenario: No deadline alerts
@e2e tests/e2e/nc-dashboard-signal-widgets.spec.ts
- **WHEN** all open cases have deadlines more than 3 days away (or no deadline)
- **THEN** the widget MUST display "Geen termijnsignalen" (en "No deadline alerts"), as board DqNextcloudDashboard draws it
- **THEN** the widget MUST NOT show an error or empty broken state

#### Scenario: Clicking a deadline alert row navigates to case detail
@e2e tests/e2e/nc-dashboard-signal-widgets.spec.ts
- **WHEN** the user clicks on a case row in the Deadline Alerts widget
- **THEN** the system MUST navigate to the case detail view for that case

#### Scenario: View all link navigates to filtered case list
- **WHEN** the user clicks "View all deadline alerts"
- **THEN** the system MUST navigate to the Cases view filtered to show overdue and at-risk cases

### Requirement: Task Due Reminders Widget [V1]

The dashboard SHALL display a Task Due Reminders widget showing the current user's tasks that are approaching or past their due date, sorted by urgency. The widget RENDERS as a titled card ("Task Due Reminders") in the in-app dashboard grid with a data-independent empty-state — these UI surfaces are browser-verifiable; the data-row/sort/navigation behaviours require pre-seeded tasks and stay excluded per-scenario.

#### Scenario: Tasks approaching due date
@e2e tests/e2e/nc-dashboard-signal-widgets-order.spec.ts
- **WHEN** the current user has 3 tasks with due dates within the next 3 days and 2 tasks due in 7 days
- **THEN** the widget MUST display the 3 urgent tasks
- **THEN** each task MUST show: title, parent case reference, days remaining or "due today", and priority badge
- **THEN** tasks MUST be sorted by due date ascending (most urgent first)

#### Scenario: Overdue tasks shown with error indicator
@e2e tests/e2e/nc-dashboard-signal-widgets-order.spec.ts
- **WHEN** the current user has 2 tasks past their due date (2 days overdue, 1 day overdue)
- **THEN** the widget MUST display overdue tasks above upcoming tasks
- **THEN** overdue tasks MUST show "N dagen te laat" (en "N days overdue") with a red/error visual indicator, as the board `DqNextcloudDashboard` draws "2 dagen te laat"
- **THEN** overdue tasks MUST be sorted by days overdue descending

#### Scenario: No task reminders
@e2e tests/e2e/nc-dashboard-signal-widgets.spec.ts
- **WHEN** the current user has no tasks approaching or past their due date within the warning threshold
- **THEN** the widget MUST display a message such as "No task reminders"

#### Scenario: Clicking a task reminder navigates to task detail
- **WHEN** the user clicks on a task in the Task Due Reminders widget
- **THEN** the system MUST navigate to the task detail view

#### Scenario: Tasks without due dates excluded
@e2e tests/e2e/nc-dashboard-signal-widgets.spec.ts
- **WHEN** a task has no due date set
- **THEN** the task MUST NOT appear in the Task Due Reminders widget

### Requirement: Stalled Cases Widget [V1]

The dashboard SHALL display a Stalled Cases widget identifying cases that have had no status change or activity for a configurable period (default: 7 days), indicating they may need attention. The widget RENDERS as a titled card ("Stalled Cases") in the in-app dashboard grid with a data-independent empty-state ("All cases active") — these UI surfaces are browser-verifiable; the stall-detection/sort/navigation behaviours require time-controlled case data and stay excluded per-scenario.

#### Scenario: Cases with no recent activity
@e2e tests/e2e/dashboard-stalled-cases.spec.ts
- **WHEN** there are 3 open cases with no status change in the last 7 days and 2 open cases that had a status change 2 days ago
- **THEN** the Stalled Cases widget MUST display the 3 stalled cases
- **THEN** each case MUST show: title, identifier, case type name, days since last activity, and assigned handler
- **THEN** cases MUST be sorted by days since last activity descending (most stalled first)
- **THEN** the 2 recently-active cases MUST NOT appear

#### Scenario: Stalled case detection uses dateModified
- **WHEN** a case object has a `dateModified` field with value 10 days ago
- **THEN** the case MUST be identified as stalled (10 days > 7 day threshold)
- **THEN** the widget MUST show "10 days inactive" for that case
- @e2e exclude covered by tests/vitest/caseLastActivityAt.spec.js::"lists only cases idle for more than a week, and View all opens the same cases" (vitest). The lists read `lastActivityAt`, not `dateModified` (case-last-activity-at); the browser walk is tests/e2e/dashboard-stalled-cases.spec.ts

#### Scenario: No stalled cases
@e2e tests/e2e/dashboard-stalled-cases.spec.ts
- **WHEN** all open cases have had activity within the last 7 days
- **THEN** the widget MUST display a positive message such as "All cases active"

#### Scenario: Clicking a stalled case navigates to case detail
@e2e tests/e2e/dashboard-stalled-cases.spec.ts
- **WHEN** the user clicks on a case in the Stalled Cases widget
- **THEN** the system MUST navigate to the case detail view for that case

#### Scenario: Final-status cases excluded from stalled detection
- **WHEN** a case has a final status and no activity in 30 days
- **THEN** the case MUST NOT appear in the Stalled Cases widget (completed cases are not stalled)
- @e2e exclude covered by tests/vitest/caseLastActivityAt.spec.js::"never lists a case with a final status as stalled" (vitest)

### Requirement: Nextcloud Dashboard Signalering Widgets [V1]

The system SHALL register Nextcloud-native dashboard widgets (IWidget) for the signalering components so they appear on the main Nextcloud dashboard.


#### Scenario: Deadline Alerts Nextcloud widget available
@e2e exclude covered in part by tests/Unit/Dashboard/SignaleringWidgetsTest.php::testDeadlineAlertsWidgetId, ::testDeadlineAlertsWidgetOrder and ::testAllWidgetsLinkToDashboard (the widget is registered, ordered and links to the dashboard), tests/Unit/AppInfo/DashboardWidgetListTest.php::testTheSignaleringWidgetsAreListedInTheirOrder and tests/vitest/dashboardWidgetsAppMount.spec.js::'draws deadline signals due within three days in the warning colour (DASH-V1-001b)' (deadline order and the three-day warning) (phpunit, vitest); the top-5 limit is only asserted for the Stalled Cases widget and no browser test opens the widget picker
- **WHEN** the user views the main Nextcloud dashboard widget picker
- **THEN** a "Termijnsignalen" (en "Deadline Alerts") widget MUST be available for selection
- **THEN** the widget MUST show the top 5 at-risk and overdue cases with title, days remaining/overdue, and severity indicator
- **THEN** clicking the widget header MUST navigate to the Dossiq dashboard

#### Scenario: Task Reminders Nextcloud widget available
@e2e exclude covered in part by tests/Unit/Dashboard/SignaleringWidgetsTest.php::testTaskRemindersWidgetId and ::testAllWidgetsLinkToDashboard (the widget is registered and links to the dashboard) and tests/Unit/AppInfo/DashboardWidgetListTest.php::testTheSignaleringWidgetsAreListedInTheirOrder (phpunit); the top-5 list, its due-date text and the click-through to the task have no test
- **WHEN** the user views the main Nextcloud dashboard widget picker
- **THEN** a "Taakherinneringen" (en "Task Reminders") widget MUST be available for selection
- **THEN** the widget MUST show the top 5 urgent tasks with title, due date info, and parent case
- **THEN** clicking a task MUST navigate to the task detail in Dossiq

#### Scenario: Stalled Cases Nextcloud widget available
- **WHEN** the user views the main Nextcloud dashboard widget picker
- **THEN** a "Stilstaande zaken" (en "Stalled Cases") widget MUST be available for selection
- **THEN** the widget MUST show the top 5 most stalled cases with title, days inactive, and handler
- @e2e exclude covered by tests/vitest/dashboardWidgetsAppMount.spec.js::"lists the five most stalled open cases on the Stalled Cases widget" (vitest)

### Requirement: Signalering Helper Functions [V1]

The system SHALL provide dashboard helper functions for computing deadline proximity, stalled case detection, and alert urgency sorting.


#### Scenario: getDeadlineAlerts returns at-risk and overdue cases
@e2e exclude describes code that no longer exists: no file under src/, lib/ or tests/ defines or calls `getDeadlineAlerts`, so no test can assert it. The same results are computed by the dashboard work tables and the stalled-case widget, covered by tests/vitest/dashboardWorkTables.spec.js and tests/vitest/caseLastActivityAt.spec.js. The requirement needs a rewrite to those, tracked with ConductionNL/dossiq#10654.
- **WHEN** called with open cases array, case types array, and warning threshold of 3
- **THEN** the function MUST return an object with `overdue` array and `atRisk` array
- **THEN** overdue items MUST have: id, title, identifier, caseTypeName, daysOverdue, handler
- **THEN** atRisk items MUST have: id, title, identifier, caseTypeName, daysRemaining, handler

#### Scenario: getTaskDueReminders returns urgent tasks for current user
@e2e exclude describes code that no longer exists: no file under src/, lib/ or tests/ defines or calls `getTaskDueReminders`, so no test can assert it. The same results are computed by the dashboard work tables and the stalled-case widget, covered by tests/vitest/dashboardWorkTables.spec.js and tests/vitest/caseLastActivityAt.spec.js. The requirement needs a rewrite to those, tracked with ConductionNL/dossiq#10654.
- **WHEN** called with user's tasks array and warning threshold of 3
- **THEN** the function MUST return an object with `overdue` array and `dueSoon` array
- **THEN** each item MUST have: id, title, caseReference, daysRemaining or daysOverdue, priority

#### Scenario: getStalledCases returns inactive cases
@e2e exclude describes code that no longer exists: no file under src/, lib/ or tests/ defines or calls `getStalledCases`, so no test can assert it. The same results are computed by the dashboard work tables and the stalled-case widget, covered by tests/vitest/dashboardWorkTables.spec.js and tests/vitest/caseLastActivityAt.spec.js. The requirement needs a rewrite to those, tracked with ConductionNL/dossiq#10654.
- **WHEN** called with open cases array, case types array, and stalled threshold of 7
- **THEN** the function MUST return an array of cases with dateModified older than 7 days
- **THEN** each item MUST have: id, title, identifier, caseTypeName, daysSinceActivity, handler

### Requirement: Dashboard Layout Extension for Signalering [V1]

The existing dashboard layout SHALL be extended to include the signalering widgets in a third row below the existing KPI cards, status chart, and My Work preview. The in-app Dashboard page (manifest `pages[0]`) renders the three signalering widgets as titled cards ("Deadline Alerts", "Task Due Reminders", "Stalled Cases") in its widget grid — this default-layout rendering is browser-verifiable.

#### Scenario: Default layout includes signalering row
- **WHEN** the user views the dashboard for the first time after this feature is added
- **THEN** the default layout MUST include a third row with:
  - Deadline Alerts widget (4 grid columns)
  - Task Due Reminders widget (4 grid columns)
  - Stalled Cases widget (4 grid columns)
- **THEN** the existing KPI cards row and status/my-work row MUST remain unchanged

#### Scenario: Signalering widgets respect dashboard grid system
@e2e exclude Grid-column sizing and drag-rearrange persistence are CSS-grid/layout-store internals, not browser-assertable rendering surfaces.
- **WHEN** signalering widgets are displayed
- **THEN** they MUST use the CnDashboardPage grid system with proper widgetId and slot names
- **THEN** users MUST be able to rearrange them like other dashboard widgets

<!-- BEGIN retrofit-2026-05-24-signalering-widgets -->

### REQ-001: Each signalering widget SHALL implement Nextcloud IWidget with id/title/order/icon/url metadata

Each signalering widget SHALL implement Nextcloud IWidget with id/title/order/icon/url metadata.


Each of `DeadlineAlertsWidget`, `TaskRemindersWidget` and `StalledCasesWidget` SHALL implement `OCP\Dashboard\IWidget` (through `DashboardPageWidget`) and expose the canonical metadata via `getId()`, `getTitle()`, `getOrder()`, `getIconClass()` and `getUrl()`. The overdue cases tile is no separate widget any more: it merged into the deadlines table (REQ-SIG-004) and into Mijn werk. The widget id SHALL be stable and FROZEN at the app's former prefix (`procest_deadline_alerts_widget`, `procest_task_reminders_widget`, `procest_stalled_cases_widget`): Nextcloud's Dashboard app stores each user's chosen widgets by id in its own preference namespace, which this app's `MigrateUserPreferences` cannot reach, so a renamed id would silently drop the widget from every dashboard that had it. The title SHALL be returned through `IL10N::t()` so it follows the user locale, and the url SHALL open the Dossiq dashboard.

#### Scenario: Widget id is stable for layout persistence
@e2e exclude covered by tests/Unit/Dashboard/DashboardPageWidgetsGoldenTest.php::testTheWidgetAnswersTheDashboard (phpunit)
- **WHEN** `DeadlineAlertsWidget::getId()` is called
- **THEN** it SHALL return `'procest_deadline_alerts_widget'` (verbatim, not derived from class name or the current app id)
- **AND** its title, order, icon class and url SHALL be the fixed values the Nextcloud dashboard shows

### REQ-002: Each signalering widget SHALL register the shared widget bundle via load()

Each signalering widget SHALL register the shared widget bundle via `load()`.


`IWidget::load()` SHALL queue only the shared registrar script `dossiq-dashboardWidgets-l10nOnDemand` and the `dashboardWidgets` stylesheet, the same for every Dossiq widget: Nextcloud runs `load()` for every enabled widget on every Dashboard, shown or not, so the widget components, the shared nextcloud-vue chunk and the app catalogue load on demand when the first Dossiq widget is drawn (`src/dashboardWidgets.js`). The widget SHALL NOT compute its data payload server-side in `load()`; the Vue component fetches its data after mounting.

#### Scenario: Widget bundle is loaded when dashboard is opened
@e2e exclude covered by tests/Unit/Service/Support/PageAssetsScriptTest.php::testASignaleringWidgetLoadsOnlyTheSharedRegistrar (phpunit)
- **WHEN** a user opens the Nextcloud Dashboard with the Deadline Alerts widget in their layout
- **THEN** `DeadlineAlertsWidget::load()` SHALL queue `dossiq-dashboardWidgets-l10nOnDemand` and the `dashboardWidgets` stylesheet, and nothing else

### REQ-003: All three signalering widgets SHALL be registered at app boot

All three signalering widgets SHALL be registered at app boot.


`OCA\Dossiq\AppInfo\Application::register()` SHALL register the signalering widgets with the Nextcloud dashboard container (through `AppHostRegistrar`, which reads `DashboardWidgetList`) so they appear in the dashboard widget picker. The list order SHALL follow the canonical `getOrder()` return values to avoid layout drift between dashboard picker and saved user layouts.

#### Scenario: Widgets appear in the dashboard picker
@e2e exclude covered by tests/Unit/AppInfo/DashboardWidgetListTest.php::testTheSignaleringWidgetsAreListedInTheirOrder (phpunit)
- **WHEN** an authenticated user opens the dashboard widget picker
- **THEN** all three signalering widgets SHALL be registered, each once
- **AND** they SHALL be listed in the order their `getOrder()` gives (deadline signals, task reminders, stalled cases)

<!-- END retrofit-2026-05-24-signalering-widgets -->

### Requirement: One deadlines table replaces the overdue and deadline alert tiles (REQ-SIG-004)
The Dashboard SHALL show, in one table titled "Termijnsignalen" (English source "Deadline signals") under the line "Te laat, en minder dan een kwart van de termijn over", the open cases that are past their deadline or have less than a quarter of their term left, as board DqDashboard draws it. The term runs from the case's start date to its deadline; a case without a start date signals only once it is late. The table SHALL be ordered by deadline, so the latest case comes first, and show the days left on every row. A row past its deadline SHALL read in the error text colour. You see each case once. With nothing to show, the table SHALL read "Geen termijnsignalen", and its footer link SHALL read "Alle termijnen" and open the cases list on the same filter.

#### Scenario: Overdue and near-deadline cases share one table
- **GIVEN** a case two days past its deadline and a case with two days of a seven-day term left
- **WHEN** you open the Dashboard
- **THEN** the Termijnsignalen table lists both, the overdue one first and in red, and no second tile repeats either row
- @e2e covered by `tests/e2e/dashboard-tiles.spec.ts`

#### Scenario: A long term with days to spare stays out
@e2e exclude covered in part by tests/vitest/dashboardWorkTables.spec.js::'deadline signals hold the late cases and those in the last quarter of their term (REQ-SIG-004)' (the table filters on termSignalFrom up to today) and ::'termSignalFrom is the start date plus three quarters of the term, saved on the case' (so a case with 5 of 56 days left has a signal date still ahead and is not listed) (vitest); no test runs the filter over a real 56-day case
- **GIVEN** an open case with five days of a 56-day term left
- **WHEN** you open the Dashboard
- **THEN** the Termijnsignalen table does not list it

#### Scenario: Closed cases stay out
- **GIVEN** a case in a final status whose deadline is past
- **WHEN** you open the Dashboard
- **THEN** the Termijnsignalen table does not list it
- @e2e covered by `tests/e2e/dashboard-tiles.spec.ts`

### Requirement: Countdown Deadline Column [V1]

You see the days left on each row and filter the list on overdue cases. The
Deadline column on the `Cases` page SHALL render through the countdown cell:
the number of days left until `deadline`, and once the deadline is past the
cell SHALL read as overdue in the signalering red the dashboard tiles use,
with the count of days past. A case without a deadline SHALL show an empty
cell, not zero. The `quickFilters` chip Overdue (`deadline lt @today`,
`isFinalStatus = false`) SHALL show the same cases the `kpi-overdue`
dashboard tile counts, and that tile's link SHALL lead to the Cases page
carrying that same filter, so it no longer drops on the way (triage item 4).
The `deadlines` table `dashboard-tiles` merged from `overdue-cases` and
`deadline-alerts` carries a WIDER window — past due AND due within three
days — so its View all SHALL carry its OWN filter rather than the chip's: a
table that counts one set of cases and a View all that lands on another is
the same dropped filter in the other direction. The column SHALL sort on
`deadline`, not on the rendered text.

**The chip cannot be activated FROM the query** in `@conduction/nextcloud-vue`
2.41: `resolveInitialQuickFilterIndex` reads only the `default` flag, so a
reader arriving from the tile lands on the All chip with the tile's filter
applied through the route query. The list is right and the filter is in the
URL; what is missing is the chip lighting up to say which lens is on. The
requirement therefore asks for the filter to survive the trip, which is the
defect triage item 4 named, and naming a chip from a query is left to a
nextcloud-vue change.

#### Scenario: Days left on each row
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case assigned to the signed-in user due in 3 days
- **WHEN** you open the Cases page
- **THEN** the Deadline cell of that case SHALL read 3 days left

#### Scenario: Past due reads red
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case assigned to the signed-in user whose deadline was 2 days ago
- **WHEN** you open the Cases page
- **THEN** the Deadline cell SHALL read 2 days overdue
- **AND** the cell SHALL carry the overdue styling class

#### Scenario: Overdue shows only open cases past their deadline
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** an open case past its deadline, a closed case past its deadline and an open case due in 3 days
- **WHEN** you choose the chip Overdue
- **THEN** the list SHALL show the open overdue case only

#### Scenario: The Overdue tile keeps its filter
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** the dashboard with the Overdue stat tile counting 1 case
- **WHEN** you follow that tile
- **THEN** the Cases page SHALL open carrying `deadline lt @today` and `isFinalStatus false`
- **AND** the list SHALL show the open overdue case and not the closed overdue one

#### Scenario: The Deadlines table keeps its own, wider filter
@e2e tests/e2e/case-list-lenses.spec.ts

- **GIVEN** the dashboard's Deadlines table, which lists what is past due and what is due within three days
- **WHEN** you follow its View all
- **THEN** the Cases page SHALL open carrying `deadline lte @today+3d` and `isFinalStatus false`, this table's own filter
- **AND** it SHALL NOT carry the Overdue chip's narrower filter, which would show fewer cases than the table just listed

### Requirement: The dossiq dashboard draws the five signal tiles of DqDashboard

The Dashboard SHALL draw, under the case tiles, five signal tiles as library record lists: "Mijn open werk" (the reader's open cases and open tasks, soonest first), "Wachtrij van uw teams" (unclaimed open cases of the reader's own teams, each with Oppakken), "Termijnsignalen" (late cases, then cases in the last quarter of their term), "Taakherinneringen" (the reader's late tasks, then those due within three days) and "Woo-termijnen" (every running Woo request by days to its decision date). The Woo case type SHALL be named by configuration, not in code. A reader in no team SHALL get no team queue rows.

#### Scenario: A handler opens the dashboard
- **GIVEN** a handler with open cases, open tasks and a team with unclaimed cases
- **WHEN** they open the Dashboard
- **THEN** they see the five tiles with the board's titles
- **AND** each unclaimed case of their team offers Oppakken

## Work Queue Page Render (UI surface)

### REQ-SIG-UI-01: The Work Queue page SHALL render its KPI shell and filters

The Work Queue page (`Werkvoorraad.vue`, route `/werkvoorraad`) SHALL mount and
render its stable shell — the "Work Queue" page heading, the KPI strip
(Open Cases, Overdue, Completed This Week, Unassigned), and the queue filter
buttons (All, Unassigned, Overdue) — independently of whether cases are present.
KPI values and queue rows are data-dependent and covered by the widget data
scenarios above; this scenario asserts only the browser-verifiable rendered shell
and filter controls.

#### Scenario: Work Queue page renders KPI strip and filters
- **GIVEN** an authenticated user on the Dossiq app
- **WHEN** they navigate to the Work Queue page
- **THEN** the main content MUST show a level-2 "Work Queue" heading
- **AND** the KPI strip MUST show "Open Cases", "Overdue", "Completed This Week" and "Unassigned" labels
- **AND** the "All", "Unassigned" and "Overdue" queue filter buttons MUST be visible

## Non-Functional Requirements

- **Performance**: Signalering computation adds O(n) iteration over already-loaded cases/tasks. No additional API calls required.
- **Accessibility**: All widget rows MUST be keyboard-navigable. Severity indicators MUST use both color and text for colorblind accessibility.
- **Localization**: All labels MUST support English and Dutch using `t('dossiq', ...)`.
- **Thresholds**: Default warning threshold is 3 days (deadline alerts, task reminders) and 7 days (stalled cases). Defined as named constants for future configurability.

### Current Implementation Status

**Fully implemented (V1).**

**Implemented:**
- Helper functions: `getDeadlineAlerts()`, `getTaskDueReminders()`, `getStalledCases()` in `src/utils/dashboardHelpers.js`
- Threshold constants: `DEADLINE_WARNING_DAYS = 3`, `STALLED_THRESHOLD_DAYS = 7`
- Dashboard components: `src/views/dashboard/DeadlineAlerts.vue`, `src/views/dashboard/TaskDueReminders.vue`, `src/views/dashboard/StalledCases.vue`
- Dashboard integration: widgets registered in `widgetDefs`, layout in `DEFAULT_LAYOUT` row 3, data computed in `loadDashboardData()`
- Nextcloud IWidget classes: `lib/Dashboard/DeadlineAlertsWidget.php`, `lib/Dashboard/TaskRemindersWidget.php`, `lib/Dashboard/StalledCasesWidget.php`
- Nextcloud widget Vue components: `src/views/widgets/DeadlineAlertsWidget.vue`, `src/views/widgets/TaskRemindersWidget.vue`, `src/views/widgets/StalledCasesWidget.vue`
- Webpack entry points: `src/deadlineAlertsWidget.js`, `src/taskRemindersWidget.js`, `src/stalledCasesWidget.js`
- Widget registration in `lib/AppInfo/Application.php` via `registerDashboardWidget()`
