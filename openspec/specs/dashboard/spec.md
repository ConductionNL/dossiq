---
status: in-progress
openspec_changes:
  - add-server-side-kpi-aggregation
  - dashboard-tiles
retrofit_extensions:
  - REQ-DASH-016
  - REQ-DASH-017
  - REQ-DASH-018
---

# Dashboard Specification

## Purpose

**Superseded 2026-09-13 (dashboard-my-work-split):** the app's landing page is
now My Work (`openspec/specs/my-work/spec.md`, route `/`), not the Dashboard.
The Dashboard moved to `/dashboard` and answers "how is the team doing":
KPI cards, status and type distribution charts, and the stalled-cases panel.
The personal-workload surface (open tasks, deadlines, open cases) moved onto
My Work, because a handler opening the app wants "what do I do first today",
not the team-wide aggregate. REQ-DASH-005 below is kept for its scenario
detail but its panel now lives on My Work, not the Dashboard — see that
spec's Requirements for the current widget set.

The dashboard provides an at-a-glance overview of case management activity across the team: KPI cards with headline metrics, status and type distribution charts, and quick actions. The dashboard aggregates data across all cases visible to the current user (respecting RBAC via OpenRegister).

**Feature tiers**: MVP (KPI cards, status chart, quick actions, empty state, refresh); V1 (average processing time KPI, case type breakdown chart, SLA compliance widget)

## Data Sources

All dashboard data comes from OpenRegister queries against the `dossiq` register:
- **Cases**: schema `case` — filtered by non-final status for "open", by `deadline < today` for "overdue", by `endDate` within current month for "completed this month"
- **Tasks**: schema `task` — filtered by `assignee == currentUser` and status `available` or `active`
- **Activity**: Nextcloud Activity API (`OCP\Activity\IManager`) — filtered by app `dossiq`, last 10 events
- **SLA metrics**: derived from case type `processingDeadline` vs actual processing time per case

## Requirements

### Requirement: REQ-DASH-001: KPI Cards Row [MVP]

The dashboard MUST display a row of five KPI cards at the top, providing headline metrics for the current user's case management workload. The fifth card shows SLA Compliance.

#### Scenario DASH-001a: Open cases count with today indicator
- GIVEN there are 24 cases with non-final status visible to the current user
- AND 3 of those cases were created today (startDate == today)
- WHEN the user views the dashboard
- THEN the system MUST display a KPI card titled "Open cases"
- AND the card MUST show the count "24"
- AND the card MUST show a sub-label "+3 today"
- AND the count MUST only include cases whose current status is not marked `isFinal`

#### Scenario DASH-001b: Overdue cases count with action indicator
- GIVEN there are 3 cases where `deadline < today` and status is not final
- WHEN the user views the dashboard
- THEN the system MUST display a KPI card titled "Overdue" ("Te laat" in Dutch, as boards DqDashboard and DqMyTeam name it)
- AND the card MUST show the count "3"
- AND the card MUST show a warning sub-label "action needed" to indicate urgency
- AND clicking the card MUST navigate to the Cases view filtered by `overdue=true`

#### Scenario DASH-001c: Completed this month with average processing days
- GIVEN 12 cases reached a final status during the current calendar month
- AND those 12 cases had an average duration of 18 days (from `startDate` to `endDate`)
- WHEN the user views the dashboard
- THEN the system MUST display a KPI card titled "Completed this month"
- AND the card MUST show the count "12"
- AND the card MUST show a sub-label "18 days on average"

#### Scenario DASH-001d: My tasks count with due-today indicator
- GIVEN the current user has 7 tasks assigned with status `available` or `active`
- AND 2 of those tasks have `dueDate == today`
- WHEN the user views the dashboard
- THEN the system MUST display a KPI card titled "My tasks"
- AND the card MUST show the count "7"
- AND the card MUST show a sub-label "2 due today"

#### Scenario DASH-001e: SLA Compliance KPI card
- GIVEN 82 out of 100 completed cases this month were within their SLA target
- WHEN the user views the dashboard
- THEN the system MUST display a fifth KPI card titled "SLA Compliance"
- AND the card MUST show "82%"
- AND clicking the card MUST navigate to the doorlooptijd dashboard

#### Scenario DASH-001f: Zero values in KPI cards
- GIVEN no cases exist in the system
- WHEN the user views the dashboard
- THEN each KPI card MUST show "0" as the count (or "—" for SLA Compliance)
- AND sub-labels MUST either show "0 today" / "none" or be omitted gracefully
- AND the cards MUST NOT show errors or broken layouts

#### Scenario DASH-001g: No average when nothing closed this month
- GIVEN no case with both a start and an end date closed during the current calendar month
- WHEN the user views the dashboard
- THEN the "Completed this month" card MUST show "0" as the count
- AND the card MUST omit its "days on average" sub-label (the server answers `avgProcessingDays: null`, and the tile declares `captionEmptyText: ""`)
- AND the card MUST NOT read "0 days on average" or a sub-label without its number

### REQ-DASH-010: Doorlooptijd Navigation Link [V1]

The doorlooptijd analytics view (page `Doorlooptijd`, route `/doorlooptijd`, "Lead time" / "Doorlooptijd") SHALL be reachable from the dashboard and from the Reports page. The navigation's former Analytics entry is retired in both menu profiles (`menu-layout.json` and `menu-layout.simple.json` list it under `removals`, `removalsReplacedBy` names Reports), so the dashboard header carries no separate Doorlooptijd tab.

#### Scenario DASH-010a: Doorlooptijd reached from the SLA Compliance card and the Reports page
- GIVEN a user whose role shows the SLA Compliance card (controller, beheerder or admin)
- WHEN the user clicks the SLA Compliance card on the dashboard
- THEN the system MUST navigate to the `/doorlooptijd` route
- AND the Reports page MUST list a "Lead time" entry that navigates to the same route
- AND the dashboard header and the navigation MUST NOT carry a separate Analytics or Doorlooptijd entry

### Requirement: REQ-DASH-002: Cases by Status Chart [MVP]

The dashboard MUST display a horizontal bar chart showing the distribution of open cases across status types.

#### Scenario DASH-002a: Status distribution with multiple statuses
- GIVEN open cases distributed as: Ontvangen (8), In behandeling (6), Besluitvorming (5), Bezwaar (3), Afgehandeld today (2)
- WHEN the user views the dashboard
- THEN the system MUST display a horizontal bar chart titled "Cases by Status"
- AND each bar MUST show the status name on the left and the count on the right
- AND bars MUST be ordered by status order from case types for consistency
- AND each bar's length MUST be proportional to its count relative to the maximum

#### Scenario DASH-002b: Statuses with zero cases
- GIVEN a status type "Bezwaar" exists but no cases currently have that status
- WHEN the user views the status chart
- THEN the system MAY omit statuses with zero cases from the chart
- OR the system MAY show them with an empty bar and count "0"

#### Scenario DASH-002c: Multiple case types with same-named statuses
- GIVEN case type "Omgevingsvergunning" has status "In behandeling" (3 cases)
- AND case type "Subsidieaanvraag" also has status "In behandeling" (4 cases)
- WHEN the user views the status chart
- THEN the system MUST aggregate cases by status name across case types
- AND the chart MUST show "In behandeling" with count 7

#### Scenario DASH-002d: Status chart bars share one colour
Amended to board DqDashboard (design-system screens-src/zuiddrecht, 'Zaken per status'): every bar is drawn in the one primary colour; the label and the count tell the statuses apart, not the colour.

- GIVEN the status chart displays 4 status types
- WHEN the user views the chart
- THEN every bar MUST use the same primary theme colour
- AND each bar MUST carry its status label and its count as text
- AND the bar colour MUST meet WCAG AA non-text contrast (3:1) against the bar track

#### Scenario DASH-002e: Status chart click navigation
- GIVEN a status bar "In behandeling" with count 7
- WHEN the user clicks on the bar
- THEN the system SHOULD navigate to the Cases view filtered by `status=In behandeling`

### REQ-DASH-003: Cases by Type Chart [V1]

The dashboard SHALL display a bar chart showing the distribution of open cases by case type.

#### Scenario DASH-003a: Case type distribution
- GIVEN open cases distributed as: Omgevingsvergunning (10), Subsidieaanvraag (7), Klacht (4), Melding (3)
- WHEN the user views the dashboard
- THEN the system MUST display a bar chart titled "Cases by Type"
- AND each bar MUST show the case type title and the count
- AND bars MUST be ordered by count descending

#### Scenario DASH-003b: Case type with no open cases
- GIVEN a published case type "Bezwaarschrift" exists but has no open cases
- WHEN the user views the case type chart
- THEN the system MAY omit types with zero open cases
- OR the system MAY show them with a zero-count bar

#### Scenario DASH-003c: Click through to filtered case list
- GIVEN a bar "Omgevingsvergunning" with count 10
- WHEN the user clicks on the bar
- THEN the system MUST navigate to the Cases view filtered by `type=Omgevingsvergunning`

### REQ-DASH-004: Overdue Cases Panel [MVP]

**Superseded (dashboard-tiles; reconciled 10 Dec 2026, cov-unit-7 NOTE):** the
Dashboard carries no overdue panel. Overdue work is reached through the Overdue
KPI card (`kpi-overdue`, DASH-001b), whose click opens the Cases list filtered
on `deadline[lt]=@today` (REQ-DASH-020 keeps that filter), the saved views
"Mine, overdue" and "Unclaimed, overdue", and in the simple profile the
deadline signals tile (REQ-DASH-V1-001, overdue above at-risk). The scenarios
below describe the retired panel and are retained for history, not as the
current contract.

The dashboard MUST display a panel listing cases that have exceeded their processing deadline.

#### Scenario DASH-004a: Overdue cases list with details
@e2e exclude REQ-DASH-004 is superseded (no overdue panel); overdue work is the Overdue KPI card (DASH-001b), the overdue saved views and the simple deadline signals tile (REQ-DASH-V1-001), which carry their own tests.
- GIVEN the following overdue cases:
  | identifier | title                    | caseType             | daysOverdue | assignee |
  |------------|--------------------------|----------------------|-------------|----------|
  | 2024-042   | Bouwvergunning Keizersgr | Omgevingsvergunning  | 5           | Jan      |
  | 2024-038   | Subsidie innovatie       | Subsidieaanvraag     | 2           | Maria    |
- AND case #2024-045 "Klacht behandeling" is due tomorrow (not yet overdue)
- WHEN the user views the dashboard
- THEN the system MUST display an "Overdue Cases" panel
- AND the panel MUST list each overdue case showing: identifier, title, case type, days overdue, and handler name
- AND cases MUST be sorted by days overdue descending (most overdue first)
- AND case #2024-045 MUST NOT appear in this panel (it is not yet overdue)

#### Scenario DASH-004b: Overdue case visual severity
@e2e exclude REQ-DASH-004 is superseded (no overdue panel); overdue work is the Overdue KPI card (DASH-001b), the overdue saved views and the simple deadline signals tile (REQ-DASH-V1-001), which carry their own tests.
- GIVEN a case that is 5 days overdue
- AND a case that is due tomorrow (1 day remaining)
- WHEN the user views the overdue panel
- THEN overdue cases MUST be displayed with a red indicator
- AND cases due within 1 day MAY be displayed with a yellow/warning indicator in a separate "at risk" section or alongside overdue cases

#### Scenario DASH-004c: Overdue panel with "view all" link
@e2e exclude REQ-DASH-004 is superseded (no overdue panel); overdue work is the Overdue KPI card (DASH-001b), the overdue saved views and the simple deadline signals tile (REQ-DASH-V1-001), which carry their own tests.
- GIVEN there are 8 overdue cases
- WHEN the user views the dashboard
- THEN the panel MUST show all overdue cases (or a scrollable list if many)
- AND the panel MUST include a "View all overdue" link that navigates to the case list filtered by overdue status

#### Scenario DASH-004d: No overdue cases
@e2e exclude REQ-DASH-004 is superseded (no overdue panel); overdue work is the Overdue KPI card (DASH-001b), the overdue saved views and the simple deadline signals tile (REQ-DASH-V1-001), which carry their own tests.
- GIVEN all open cases have `deadline >= today`
- WHEN the user views the dashboard
- THEN the overdue panel MUST display a positive message (e.g., "No overdue cases") or be hidden
- AND the KPI card for overdue MUST show "0"

#### Scenario DASH-004e: Overdue panel row click navigates to case
@e2e exclude REQ-DASH-004 is superseded (no overdue panel); overdue work is the Overdue KPI card (DASH-001b), the overdue saved views and the simple deadline signals tile (REQ-DASH-V1-001), which carry their own tests.
- GIVEN the overdue panel shows case "2024-042"
- WHEN the user clicks on the row
- THEN the system MUST navigate to the case detail view for "2024-042"

### REQ-DASH-005: My Work Preview [MVP]

**Superseded 2026-09-13 (dashboard-my-work-split):** this panel is no longer
on the Dashboard. It now lives on My Work (route `/`) as three widgets — My
work (open tasks), Deadlines, Open Cases — kept as separate object-tables
rather than one merged cases+tasks panel. The scenarios below describe the
pre-split panel shape and are retained for history, not as the current
contract; see `openspec/specs/my-work/spec.md` for what ships today.

The dashboard MUST display a preview of the current user's personal workload, showing the top 5 most urgent items.

#### Scenario DASH-005a: My Work preview shows top 5 items
@e2e exclude REQ-DASH-005 is superseded (dashboard-my-work-split); the preview lives on My Work, see openspec/specs/my-work/spec.md and its tests.
- GIVEN the current user is handler on 3 cases and has 4 tasks assigned
- WHEN the user views the dashboard
- THEN the system MUST display a "My Work" preview panel showing the top 5 items
- AND items MUST be sorted by priority (urgent first), then deadline/dueDate (soonest first)
- AND each item MUST show: entity type badge ([CASE] or [TASK]), title, case type or parent case reference, deadline/dueDate, and overdue status if applicable

#### Scenario DASH-005b: My Work preview link to full view
@e2e exclude REQ-DASH-005 is superseded (dashboard-my-work-split); the preview lives on My Work, see openspec/specs/my-work/spec.md and its tests.
- GIVEN the My Work preview is displayed
- WHEN the user clicks "View all my work"
- THEN the system MUST navigate to the full My Work view

#### Scenario DASH-005c: My Work preview with no items
@e2e exclude REQ-DASH-005 is superseded (dashboard-my-work-split); the preview lives on My Work, see openspec/specs/my-work/spec.md and its tests.
- GIVEN the current user has no assigned cases or tasks
- WHEN the user views the dashboard
- THEN the My Work preview MUST display a message such as "No items assigned to you"

#### Scenario DASH-005d: My Work item click navigates to detail
@e2e exclude REQ-DASH-005 is superseded (dashboard-my-work-split); the preview lives on My Work, see openspec/specs/my-work/spec.md and its tests.
- GIVEN a task "Review docs" in the My Work preview
- WHEN the user clicks the item
- THEN the system MUST navigate to the task detail view

#### Scenario DASH-005e: My Work overdue highlighting
@e2e exclude REQ-DASH-005 is superseded (dashboard-my-work-split); the preview lives on My Work, see openspec/specs/my-work/spec.md and its tests.
- GIVEN a case in My Work with deadline 3 days ago
- WHEN displayed in the preview
- THEN the item MUST show "3 days overdue" with a red/error visual indicator
- AND the overdue badge MUST be distinguishable from non-overdue items

### REQ-DASH-006: Recent Activity Feed [MVP]

**Superseded (dashboard-tiles; reconciled 10 Dec 2026, cov-unit-7 NOTE):** the
Dashboard carries no activity feed and dossiq keeps no feed of its own. The
simple profile's My work shows Recent activity (`simple-recent-activity`),
Nextcloud's own Activity dashboard widget read through its items API; a case's
own events are its History tab. The scenarios below describe the retired feed
and are retained for history, not as the current contract.

The dashboard MUST display a feed of the last 10 case management events.

#### Scenario DASH-006a: Activity feed shows recent events
@e2e exclude REQ-DASH-006 is superseded (no activity feed on the Dashboard); Recent activity is the simple My work widget simple-recent-activity and a case's events are its History tab.
- GIVEN the following recent events occurred:
  1. Case #042 status changed to "In behandeling" by Jan (10 min ago)
  2. Decision recorded on Case #036 "Vergunning verleend" by Maria (1 hour ago)
  3. Task "Review docs" completed by Pieter (2 hours ago)
  4. Document "Situatietekening" uploaded on Case #042 (yesterday)
- WHEN the user views the dashboard
- THEN the system MUST display a "Recent Activity" feed
- AND the feed MUST show the last 10 events ordered by timestamp descending (most recent first)
- AND each event MUST show: event description, actor name, and relative timestamp
- AND the event types displayed MUST include: status changes, task completions, decisions, document uploads

#### Scenario DASH-006b: Activity feed "view all" link
@e2e exclude REQ-DASH-006 is superseded (no activity feed on the Dashboard); Recent activity is the simple My work widget simple-recent-activity and a case's events are its History tab.
- GIVEN the activity feed is displayed
- WHEN the user clicks "View all activity"
- THEN the system MUST navigate to a full activity view or the Nextcloud activity app filtered to Dossiq events

#### Scenario DASH-006c: Activity feed with no events
@e2e exclude REQ-DASH-006 is superseded (no activity feed on the Dashboard); Recent activity is the simple My work widget simple-recent-activity and a case's events are its History tab.
- GIVEN no Dossiq activity events have been recorded
- WHEN the user views the dashboard
- THEN the activity feed MUST display a message such as "No recent activity"

#### Scenario DASH-006d: Activity event links to source
@e2e exclude REQ-DASH-006 is superseded (no activity feed on the Dashboard); Recent activity is the simple My work widget simple-recent-activity and a case's events are its History tab.
- GIVEN an activity event "Case #042 status changed to In behandeling"
- WHEN the user clicks the event
- THEN the system MUST navigate to the case detail for case #042

#### Scenario DASH-006e: Activity feed groups same-day events
@e2e exclude REQ-DASH-006 is superseded (no activity feed on the Dashboard); Recent activity is the simple My work widget simple-recent-activity and a case's events are its History tab.
- GIVEN 5 events occurred today and 3 events occurred yesterday
- WHEN the user views the activity feed
- THEN events SHOULD be grouped under date headers ("Today", "Yesterday", date labels)
- AND within each group events MUST be ordered by timestamp descending

### Requirement: REQ-DASH-007: Quick Actions [MVP]

The dashboard MUST provide a quick action to start a case.

Amended 11 Dec 2026 to board DqDashboard and the shipped `Dashboard` page (reconciliation after the cov-pw-5 NOTE): the board draws one header button, Nieuwe zaak, and no New task or refresh button. A task belongs to a case and is created on it; Refresh lives in the page's Actions menu (DASH-032b, DASH-032e).

#### Scenario DASH-007a: New Case button
- GIVEN the user is on the dashboard
- WHEN they click the "+ New Case" button
- THEN the system MUST open the case creation dialog
- AND the case creation dialog MUST allow case type selection and title entry

#### Scenario DASH-007b: No task button on the dashboard
- GIVEN the user is on the dashboard
- THEN the header MUST NOT offer a New task button
- AND a task MUST be created on its case, not from the dashboard

#### Scenario DASH-007c: Quick action visibility
- GIVEN the user is on the dashboard
- THEN the "+ New Case" button MUST be prominently visible as the primary action in the header area
- AND the page's Actions menu MUST offer Refresh, which reads every section again

### REQ-DASH-008: Dashboard Data Scope [MVP]

The dashboard MUST aggregate data across all cases visible to the current user, respecting RBAC.

Checked live 11 Dec 2026 (reconciliation after the cov-unit-7 NOTE; NC 34, PostgreSQL 16, OpenRegister main, dossiq development, `occ dossiq:demo:seed`): `GET /apps/dossiq/api/dashboard/kpis` counts through OpenRegister's object reads, so it answers what the rights matrix lets the reader read and nothing more, and its cache is keyed per reader (`KpiController`). There is no team scope toggle: a team-only view is the Queue's "Your team's queue" (REQ-DASH-029).

#### Scenario DASH-008a: Dashboard respects user permissions
- GIVEN 19 seeded cases, 14 of them open, and a handler "Jan" who may read none of them
- WHEN Jan views the dashboard
- THEN Open cases, Late, Completed this month and My tasks MUST read 0, and Cases by status and Cases by type MUST show no bar
- AND once one open, overdue case is assigned to Jan, Open cases and Late MUST read 1 on the next load, the same count OpenRegister's case list answers Jan
- AND the system MUST NOT expose data from cases Jan cannot access

#### Scenario DASH-008b: Admin sees all cases
- GIVEN an admin user has access to all cases in the system
- WHEN the admin views the dashboard
- THEN all dashboard metrics MUST reflect all of them (measured: 14 open, 5 late, 4 completed this month, the 14 open cases OpenRegister's list answers the admin)

#### Scenario DASH-008c: Team scope
- GIVEN a handler whose teams hold cases through the case type's rights (`assignedGroup`)
- WHEN the handler views the dashboard
- THEN the KPI cards MUST count every case the handler may read, their teams' cases included, and the page subtitle MUST say so ("How the team is doing · <month>, all teams you are in")
- AND the dashboard MUST NOT offer a personal/team/all toggle; the unclaimed work of the handler's own teams is the Queue's "Your team's queue" (REQ-DASH-029) and the Dashboard's "Your teams' queue" card

### REQ-DASH-009: Empty State [MVP]

The dashboard MUST stay usable and explain itself when no cases exist.

Amended 11 Dec 2026 to the product, checked live on a fresh install (reconciliation after the cov-unit-7 NOTE): the welcome and the setup guidance are the first-time setup wizard (`openspec/specs/first-time-setup`) for an administrator and the getting-started tour (REQ-SETUP-012) for everyone else, not an empty-state panel on the Dashboard. The Dashboard itself shows its cards with zeros and each card's own empty text.

#### Scenario DASH-009a: Fresh installation with no data
- GIVEN Dossiq was just installed and no cases exist
- WHEN an administrator opens Dossiq
- THEN the setup wizard MUST open on "Welcome" ("Set up Dossiq, step 1 of 5": Welcome, Example data, Organisation, Case types, Done), explaining what Dossiq does
- AND every KPI card MUST show "0" without errors, and Cases by status and Cases by type MUST show no bar, only their footnote
- AND the list cards MUST show their empty texts ("All cases active", "Follow a case to find it here", "Cases you open show up here")

#### Scenario DASH-009b: Cases exist but user has no access
- GIVEN cases exist but the current user has no RBAC access to any of them
- WHEN the user views the dashboard
- THEN the dashboard MUST show zero values and empty cards
- AND the cards MUST say what is empty in their own words ("No open cases on your name", "You have no open tasks", "Nothing is waiting for your teams"); there is no separate page-level message
- AND a first visit MUST offer the getting-started tour ("Welcome to Dossiq", step 1 of 6)

#### Scenario DASH-009c: Admin empty state shows setup guidance
- GIVEN Dossiq is freshly installed and the user is an admin
- WHEN the admin opens Dossiq
- THEN the setup wizard MUST lead through example data, the organisation and the case types to switch on
- AND after the wizard the case types MUST stay reachable under Advanced, Case types in the menu

### REQ-DASH-032: Dashboard Refresh Behavior [MVP]

Renumbered 10 Dec 2026 from a second REQ-DASH-010, whose scenario ids clashed with REQ-DASH-010 Doorlooptijd Navigation Link (scenarios DASH-010a..e became DASH-032a..e).

The dashboard MUST load data on mount and support manual refresh.

#### Scenario DASH-032a: Dashboard loads data on mount
- GIVEN the user navigates to the dashboard
- WHEN the dashboard component mounts
- THEN the system MUST fetch all dashboard data (KPI metrics, chart data, overdue list, my work items, activity feed) from the API using `Promise.allSettled` for resilient parallel fetching
- AND the system MUST show loading skeletons or spinners while data is being fetched
- AND the system MUST NOT display stale data from a previous session

#### Scenario DASH-032b: Manual refresh
- GIVEN the user is viewing the dashboard
- WHEN they choose Refresh in the page's Actions menu
- THEN the system MUST re-fetch all dashboard data from the API
- AND the data displayed MUST reflect the current state after refresh completes

Amended 11 Dec 2026 to board DqDashboard (reconciliation after the cov-pw-5 NOTE): the board draws no refresh button in the header, so Refresh is the Actions menu item and has no spinning button of its own.

#### Scenario DASH-032c: API error during dashboard load
- GIVEN the OpenRegister API is temporarily unavailable
- WHEN the user navigates to the dashboard
- THEN the system MUST display an error message (e.g., "Unable to load dashboard data")
- AND the system MUST provide a retry option
- AND the system MUST NOT display partial or misleading data

#### Scenario DASH-032d: Auto-refresh interval
- GIVEN the user is viewing the dashboard
- WHEN 5 minutes have elapsed since the last data load
- THEN the system MUST automatically re-fetch dashboard data
- AND the auto-refresh MUST NOT interrupt user interaction (no full-page reload)
- AND the interval timer MUST be cleared when the component unmounts

#### Scenario DASH-032e: Partial data load failure resilience
- GIVEN the KPI endpoint fails while the cases API answers
- WHEN the user views the dashboard
- THEN the charts and lists MUST still show their data
- AND each KPI tile that could not be read MUST show a dash, with the failure as its title, never a 0 or an empty card
- AND the page's Actions menu MUST offer Refresh, which reads every section again
- AND the system MUST NOT block the entire dashboard due to a single section failure

Amended 11 Dec 2026 to the shipped page (reconciliation after the cov-pw-5 NOTE): the activity feed this scenario named is retired (REQ-DASH-006), and a failed section has no retry of its own; Refresh is the retry. Checked live (kpis answering 500): the five KPI tiles show a dash, Cases by status and Cases by type keep their bars, and Refresh brings the figures back.

### REQ-DASH-011: Average Processing Time KPI [V1]

The dashboard SHALL display the average processing time across completed cases.

#### Scenario DASH-011a: Average processing time calculation
- GIVEN 12 cases were completed this month with durations: 14, 16, 18, 20, 22, 15, 17, 19, 21, 13, 19, 22 days
- WHEN the user views the dashboard
- THEN the "Completed this month" KPI card MUST show the average duration as "18 days on average", with one decimal where the mean has one (measured live 11 Dec 2026: "45.8 days on average")
- AND the average MUST be calculated as the arithmetic mean of `endDate - startDate` for all cases completed in the current calendar month

#### Scenario DASH-011b: No completed cases this month
- GIVEN no cases have reached a final status in the current calendar month
- WHEN the user views the dashboard
- THEN the "Completed this month" KPI card MUST show "0"
- AND the average sub-label MUST be omitted (DASH-001g)

#### Scenario DASH-011c: Average processing time trend
- GIVEN last month's average was 22 days and this month's is 18 days
- WHEN the user views the KPI card
- THEN the system MAY show a trend indicator (e.g., green down arrow indicating improvement)
- Not built (11 Dec 2026): the card shows no trend; the month-by-month line is the Lead time page's "Average processing time per month"

### REQ-DASH-012: SLA Compliance Widget [V1]

The dashboard SHALL display an SLA compliance metric showing the percentage of cases completed within their processing deadline.

Checked live 11 Dec 2026 (reconciliation after the cov-unit-7 NOTE): the tile is "Within deadline" / "met their deadline" in the simple profile and "SLA Compliance" in the full one, shown only to controllers, beheerders and admin (REQ-WRD-01). It counts this month's closed cases that carry a deadline, the same window as Completed this month, not the last 30 days. The per-case-type rates are on the Lead time page ("Within the norm per case type", "Compliance by case type"). The threshold colours of DASH-012a are the tile's `variantWhen` rules in both profiles (11 Dec 2026, live: 50% reads red). Still open: the warning on a case type below target (DASH-012b); the Lead time rows are drawn in one colour today.

#### Scenario DASH-012a: SLA compliance percentage
- GIVEN 50 cases with a deadline were closed this month
- AND 42 of those were closed on or before their deadline
- WHEN the user views the dashboard
- THEN the SLA widget MUST show "84% on time" (42/50)
- AND the widget MUST use a green indicator for >= 80%, yellow for 60-79%, red for < 60%
- AND a figure that is not there (No data) MUST carry no colour

#### Scenario DASH-012b: SLA compliance by case type
- GIVEN SLA compliance rates: Omgevingsvergunning 90%, Subsidieaanvraag 75%, Klacht 60%
- WHEN the user opens the Lead time page from the tile
- THEN the system SHOULD show per-case-type compliance rates
- AND case types below target MUST be highlighted with a warning indicator

#### Scenario DASH-012c: No completed cases for SLA
- GIVEN no case with a deadline was closed this month
- WHEN the user views the SLA widget
- THEN the system MUST show "No data" (`emptyText` on the tile, `slaCompliance` null)
- AND the widget MUST NOT show 0% (which would be misleading)

### REQ-DASH-013: Workload Distribution [V1]

**Relocated (reconciled 10 Dec 2026 after the cov-unit-7 NOTE):** the Dashboard carries no workload widget. The team's workload is the "Team today" side panel of the team queue view (`queue-team-today`, library `team-workload` over `GET /apps/dossiq/api/work-queue/workload`): open cases per handler against a capacity of 12, and My work's team chips. Since 11 Dec 2026 the endpoint answers each handler's `overdueCount` (open, deadline before today) and an `unassigned` tally, and the panel draws the overdue part of each bar in red with "· {count} overdue" after the count (DASH-013b) and an "Unassigned" row last (DASH-013a; library `overdueField`/`unassignedPath`, nextcloud-vue#3469). The unassigned tally covers every open case the endpoint reads, not only the reader's team. Not built: highlighting handlers above the average load; a bar turns red from 90% of the capacity instead.

The dashboard SHALL display how cases are distributed across team members to enable workload balancing.

#### Scenario DASH-013a: Workload by handler
- GIVEN open cases assigned as: Jan (8), Maria (6), Pieter (4), Unassigned (6)
- WHEN the user views the workload widget
- THEN the system MUST display a horizontal bar chart showing cases per handler
- AND unassigned cases MUST be shown separately as "Unassigned"
- AND a handler near their capacity MUST stand out: the bar turns red from 90% of the capacity of 12

Amended 11 Dec 2026 (cov-pw-5 NOTE): highlighting handlers above the team's average load is not built and is dropped from this scenario; the capacity bar is what the Team today panel draws.

#### Scenario DASH-013b: Workload with overdue breakdown
- GIVEN Jan has 8 cases total, 3 of which are overdue
- WHEN the user views the workload widget
- THEN Jan's bar MUST show a split: 5 normal + 3 overdue (distinct color)
- AND this allows managers to identify overloaded handlers with overdue work

#### Scenario DASH-013c: Workload widget admin only
- GIVEN a non-admin user views the dashboard
- THEN the workload distribution widget SHOULD be hidden or show only the user's own workload
- AND only admin/manager users SHOULD see the full team workload distribution

### REQ-DASH-014: Dashboard Layout [MVP]

The dashboard MUST follow a configurable grid layout using `CnDashboardPage` from `@conduction/nextcloud-vue`.

#### Scenario DASH-014a: Default layout structure
- GIVEN the user views the dashboard for the first time
- THEN the page MUST display, in this order in the default layout:
  1. A header with the New case action and the page Actions menu (Refresh, documentation)
  2. A KPI row of five cards: Open cases and Overdue (3 columns each), Completed this month, My tasks and SLA compliance (2 columns each)
  3. Cases by status and Cases by type, side by side (6 columns each)
  4. Stalled cases, Cases you follow and Recently opened (4 columns each)
  5. The domain rows below them (my complaints, milestone progress, advice figures and bottlenecks), each shown only where it has something to say
- AND the layout MUST be responsive, collapsing to a single column on narrow viewports

Amended 10 Dec 2026 to the shipped `Dashboard` page (`src/manifest.json`, reconciliation after the cov-unit-7 NOTE): the My Work preview, the Overdue Cases panel and the Recent Activity feed this scenario listed are superseded (REQ-DASH-005, -004, -006), and the Signalering row lives on as the Nextcloud dashboard widgets of REQ-DASH-015 and the simple profile's tiles (REQ-DASH-V1-001/002).

#### Scenario DASH-014b: Navigation header
- GIVEN the user is on the dashboard
- THEN the menu MUST hold Dashboard, My work and Queue; under Cases: All cases, Work board, Tasks and Objects; under Relations: Contacts and Organisations; and Help and guidance and Advanced at its foot, Advanced holding Personal settings, Case types, Attributes, Templates and the other settings, with Admin settings for an administrator only
- AND there is no Decisions entry: a decision is reached from its case
- AND the Dashboard entry MUST be marked as the current page (`aria-current="page"`)

Amended 11 Dec 2026 to the shipped simple profile (`src/menu-layout.simple.json`), checked live for an administrator and a handler.

#### Scenario DASH-014c: One layout, the administrator's
- GIVEN an administrator arranges the Dashboard's cards through buildiq
- WHEN any reader opens the dashboard later
- THEN they MUST see that arrangement
- AND readers MUST NOT get an in-page Edit layout button, a personal arrangement or a "Reset layout" option

Amended 11 Dec 2026 to the product: a page's layout is the administrator's and the same for every reader (Ruben, 18 Oct 2026; `_layoutNote` on the Dashboard page in `src/manifest.json`, `allowEdit` false, no `userLayout`). Arrangements readers saved before are no longer read.

### REQ-DASH-015: Nextcloud Dashboard Widgets [MVP]

The system MUST register Nextcloud-native dashboard widgets for display on the main Nextcloud dashboard. Six ship (`lib/Dashboard/DashboardWidgetList.php`): Cases overview, My work, Deadline signals, Task reminders, Stalled cases and Start case.

Amended 10 Dec 2026 (reconciliation after the cov-unit-7 NOTE): the "My Tasks" widget is My work (the reader's open tasks and cases), and overdue cases are listed by Deadline signals (overdue above at-risk, REQ-DASH-V1-001), not by a widget of their own.

#### Scenario DASH-015a: Cases Overview widget
- GIVEN the user has Dossiq installed
- WHEN the user views the main Nextcloud dashboard
- THEN a "Cases overview" widget MUST be available for selection
- AND the widget MUST list the reader's open cases, the nearest deadline first, each with its title and "#<case number>"
- AND clicking a case MUST open that case in Dossiq, and "View all" MUST open All cases

Amended 11 Dec 2026 to the product, checked live on Nextcloud 34 (`src/dashboardWidgetsApp.js`): the widget lists cases instead of showing counts; the counts are the in-app Dashboard's KPI cards.

#### Scenario DASH-015b: My work widget
- GIVEN the user has cases and tasks assigned in Dossiq
- WHEN the My work widget is displayed on the Nextcloud dashboard
- THEN it MUST summarise them as REQ-DASH-023 says: one row counting the open cases on their name and one counting their open tasks with how many are late and due today
- AND each row and the "Go to My work" button MUST open the My work page

Amended 11 Dec 2026: the widget is a summary, not a top-5 task list (REQ-DASH-023 is the contract, `tests/e2e/my-open-work-widget.spec.ts`); the tasks due within three days are listed by the Task reminders widget.

#### Scenario DASH-015c: Overdue cases in the Deadline signals widget
- GIVEN there are 5 overdue cases and 4 more due within three days
- WHEN the Deadline signals widget is displayed on the Nextcloud dashboard
- THEN it MUST list the overdue cases first, each with its title and "<n> days overdue", then the ones due today ("Due today") and within three days ("<n> days remaining"), at most ten
- AND clicking a case MUST navigate to the case detail in Dossiq

Checked live 11 Dec 2026. The handler is not shown on the row; that part of the earlier text is not built.

### Requirement: REQ-DASH-003 Cases by Type Chart [V1]

The dashboard SHALL render `CaseTypeChart.vue`: a horizontal CSS bar chart of open cases grouped by case type, sorted by count descending. Clicking a bar MUST navigate to the Cases view filtered by that case type. It follows the same CSS bar chart pattern as the Cases by Status chart.

#### Scenario DASH-003a: Cases distributed across multiple case types
- GIVEN open cases distributed as: Omgevingsvergunning (10), Subsidieaanvraag (7), Klacht (4), Melding (3)
- WHEN the user views the main dashboard
- THEN the system MUST display a horizontal bar chart titled "Cases by Type"
- AND each bar MUST show the case type title on the left and the count on the right
- AND bars MUST be sorted by count descending (most cases first)
- AND each bar's width MUST be proportional to its count relative to the maximum count

#### Scenario DASH-003b: Click bar navigates to filtered case list
- GIVEN the Cases by Type chart is visible
- WHEN the user clicks on the bar labelled "Omgevingsvergunning"
- THEN the system MUST navigate to the Cases view with a `caseType` filter applied to "Omgevingsvergunning"

#### Scenario DASH-003c: No open cases
- GIVEN no open cases exist
- WHEN the user views the Cases by Type chart
- THEN the chart MUST display a message "No open cases" rather than an empty chart area

<!-- A second "REQ-DASH-010 Doorlooptijd Navigation Link" stood here, with a DASH-010a that
required an "Analytics" sidebar item and a "View Analytics" link to /dashboard/analytics. Neither
exists: the Analytics entry is retired in both menu profiles and no /dashboard/analytics route is
declared. Removed 10 Dec 2026; the requirement is the REQ-DASH-010 under REQ-DASH-001 above. -->

### Requirement: REQ-DASH-V1-001 Signalering: Deadline Alerts Widget [V1]

The widget is titled "Termijnsignalen" in Dutch, as board DqNextcloudDashboard draws it; a late case reads "N dagen te laat".

`DeadlineAlertsWidget.vue` SHALL display cases approaching or past their processing deadline. The warning threshold MUST be 3 days (configurable via `IAppConfig` in V2). It integrates `getDeadlineAlerts()` from `signaleringHelpers.js`.

#### Scenario DASH-V1-001a: Cases approaching deadline within warning threshold
- GIVEN 2 open cases with deadlines within the next 3 days and 1 case with deadline in 5 days
- WHEN the user views the dashboard Signalering section
- THEN the Deadline Alerts widget MUST display the 2 at-risk cases
- AND each case row MUST show: case identifier, title, case type name, days remaining
- AND cases MUST be sorted by days remaining ascending (most urgent first)
- AND the case with 5 days remaining MUST NOT appear in the widget

Built 11 Dec 2026 on the Nextcloud Dashboard widget: the line under the title reads "#<identifier> · <case type>" and the trailing text the days remaining or overdue (board DqNextcloudDashboard).

#### Scenario DASH-V1-001b: Overdue cases displayed above at-risk cases
- GIVEN 2 overdue cases (3 days overdue, 1 day overdue) and 1 at-risk case (due tomorrow)
- WHEN the user views the Deadline Alerts widget
- THEN overdue cases MUST appear above at-risk cases, in one list as board DqNextcloudDashboard draws it (no separate section heading)
- AND an overdue case's trailing text MUST use the error colour ("3 days overdue")
- AND an at-risk case's trailing text MUST use the warning colour ("Due today", "1 day remaining")
- AND both severity levels MUST be communicated by both color AND text label (not color alone)
- AND overdue cases MUST be sorted by days overdue descending

Amended 11 Dec 2026 (cov-pw-5 NOTE): the widget orders by deadline ascending, so the most overdue case is first and at-risk cases follow; `due.soonWithin: 3` draws today and the next three days in the warning colour (nextcloud-vue#3480, CnNcDashboardList `cn-nc-dashboard-list__due--warning`).

#### Scenario DASH-V1-001c: No deadline alerts
- GIVEN all open cases have deadlines more than 3 days away or have no deadline
- WHEN the user views the Deadline Alerts widget
- THEN the widget MUST display the message "Geen termijnsignalen" (en "No deadline alerts"), as board DqNextcloudDashboard draws it
- AND the widget MUST NOT show an error state or broken layout

#### Scenario DASH-V1-001d: Click on alert row navigates to case detail
- GIVEN the Deadline Alerts widget is showing cases
- WHEN the user clicks a case row
- THEN the system MUST navigate to the case detail view for that case

### Requirement: REQ-DASH-V1-002 Signalering: Task Due Reminders Widget [V1]

The widget is titled "Taakherinneringen" in Dutch, as board DqNextcloudDashboard draws it.

`TaskDueRemindersWidget.vue` SHALL show the current user's tasks with due dates within 3 days or past due. It integrates `getTaskReminders()` from `signaleringHelpers.js`. Tasks without a `dueDate` MUST be excluded.

#### Scenario DASH-V1-002a: Tasks approaching due date
- GIVEN the current user has 3 tasks with due dates within the next 3 days and 2 tasks due in 7 days
- WHEN the user views the Task Due Reminders widget
- THEN the widget MUST display the 3 urgent tasks
- AND each task row MUST show: title, parent case reference, days remaining or "Due today", priority badge
- AND tasks MUST be sorted by due date ascending

Built 11 Dec 2026 on the Nextcloud Dashboard widget: the line under the title reads "Case <identifier> · <priority>", the priority as text rather than a badge, as board DqNextcloudDashboard draws it.

#### Scenario DASH-V1-002b: Overdue tasks shown with error indicator
- GIVEN the current user has 2 tasks past their due date (2 days overdue, 1 day overdue)
- WHEN the user views the Task Due Reminders widget
- THEN overdue tasks MUST appear above upcoming tasks
- AND overdue tasks MUST display "N days overdue" with a red/error visual indicator

#### Scenario DASH-V1-002c: Tasks without due dates excluded
- GIVEN a task assigned to the current user has no `dueDate` set
- WHEN the system computes task reminders
- THEN that task MUST NOT appear in the Task Due Reminders widget

#### Scenario DASH-V1-002d: No task reminders
- GIVEN the current user has no tasks with due dates within the warning threshold
- WHEN the user views the Task Due Reminders widget
- THEN the widget MUST display "No task reminders"

### Requirement: REQ-DASH-V1-003 Signalering: Stalled Cases Widget [V1]

The widget is titled "Stilstaande zaken" in Dutch, and a row reads "N dagen stil", as board DqNextcloudDashboard draws "31 dagen stil".

`StalledCasesWidget.vue` SHALL identify open cases with no `updatedAt` change in 7+ calendar days. It integrates `getStalledCases()` from `signaleringHelpers.js`.

#### Scenario DASH-V1-003a: Stalled cases identified by inactivity
- GIVEN an open case "Melding overlast" last updated 10 days ago
- AND an open case "Bezwaar omgevingsvergunning" last updated 3 days ago
- WHEN the user views the Stalled Cases widget (threshold: 7 days)
- THEN the widget MUST display "Melding overlast" with "10 days without update"
- AND "Bezwaar omgevingsvergunning" MUST NOT appear in the widget
- AND cases MUST be sorted by days since last update descending

#### Scenario DASH-V1-003b: Click stalled case navigates to detail
- GIVEN a stalled case is displayed
- WHEN the user clicks it
- THEN the system MUST navigate to the case detail view

#### Scenario DASH-V1-003c: No stalled cases
- GIVEN all open cases were updated within the last 7 days
- WHEN the user views the Stalled Cases widget
- THEN the widget MUST display "Geen stilstaande zaken" (en "No stalled cases")

### Requirement: REQ-DASH-V1-004 Woo Deadline Tracking Panel [V1]

`WooDeadlinePanel.vue` SHALL list open cases whose case type title contains "Woo" (case-insensitive). It MUST display a statutory deadline countdown with traffic-light severity. Woo responses are due within 4 weeks (28 days) with a single 2-week (14-day) extension. It integrates `getWooCases()` from `signaleringHelpers.js`.

#### Scenario DASH-V1-004a: Woo cases shown with countdown
- GIVEN 3 open cases with a case type named "Woo-verzoek"
- AND case A has 5 days remaining, case B has 15 days remaining, case C has 2 days remaining
- WHEN the user views the Woo Deadline panel
- THEN all 3 cases MUST appear sorted by days remaining ascending
- AND case C (2 days) MUST show severity "critical" (orange indicator)
- AND case A (5 days) MUST show severity "warning" (yellow indicator)
- AND case B (15 days) MUST show severity "ok" (green indicator)
- AND each row MUST show: identifier, title, initiator name (if available), days remaining

#### Scenario DASH-V1-004b: Overdue Woo case shown with error severity
- GIVEN a Woo case whose deadline passed 2 days ago
- WHEN the user views the Woo Deadline panel
- THEN the case MUST show severity "overdue" with a red/error indicator
- AND the row MUST show "2 days overdue" text

#### Scenario DASH-V1-004c: No Woo cases
- GIVEN no open cases have a Woo case type
- WHEN the panel loads
- THEN the panel MUST display "No open Woo requests" and NOT show an error

#### Scenario DASH-V1-004d: Click navigates to case detail
- GIVEN a Woo case row is displayed
- WHEN the user clicks the row
- THEN the system MUST navigate to the case detail view for that case

<!-- REQ-DASH-V1-005 "Process Analytics View" stood here: a ProcessAnalytics.vue page at
/dashboard/analytics with an SLA rate KPI, a per-case-type breakdown, a weekly throughput chart, a
date range filter and an empty state. That page is retired and no /dashboard/analytics route is
declared; the same figures live on the Lead time page (`Doorlooptijd`, /doorlooptijd), which the
SLA compliance tile opens, and are specified in openspec/specs/doorlooptijd-dashboard/spec.md
(SLA compliance rate widget, breakdown by case type, monthly trend, date range filter, empty state).
Removed 11 Dec 2026 (reconciliation after the cov-pw-5 NOTE). -->

### Requirement: REQ-DASH-V1-006 Workflow Board View [V1]

The Cases list in board view (`/cases?_view=board`, the library's CnBoardView, board DqWorkBoard)
SHALL provide a Kanban board with one column per non-final status type, case cards in each column,
and a status transition control that MUST be operable by both drag-and-drop AND keyboard alone —
drag-and-drop MUST NOT be the only path to advance a case's status. The former `/workflow-board`
address MUST redirect there, so a bookmark never lands elsewhere.

> Amended when the bespoke `WorkflowBoard.vue` retired in favour of the Cases board. The columns
> come from the statusType rows (`columnFields[].source`), merged by name, narrowed to one case type
> while the list is filtered on one; a move goes through `moveCaseStatus` and the targets through
> `caseStatusTargets`.

#### Scenario DASH-V1-006a: Board columns reflect status types

- GIVEN status types: Ontvangen (order 1), In behandeling (order 2), Besluitvorming (order 3), each non-final
- WHEN the user views the Workflow Board
- THEN the board MUST display 3 columns in order: Ontvangen, In behandeling, Besluitvorming
- AND each column header MUST show the status name and the count of cases in that status

#### Scenario DASH-V1-006b: Case cards show key information

- GIVEN case "2026-0042 Omgevingsvergunning - Bakkersdijk 12" in status "In behandeling"
- WHEN the user views the Workflow Board
- THEN the case card MUST show: case identifier, title (truncated if necessary), case type badge, assignee name, and deadline with color indicator

#### Scenario DASH-V1-006c: Drag to advance case status

- GIVEN case "2026-0042" is in the "Ontvangen" column
- WHEN the user drags the card to the "In behandeling" column and drops it
- THEN the system MUST update the case's `status` to the "In behandeling" statusType ID
- AND the card MUST move to the "In behandeling" column
- AND a column the case cannot reach MUST refuse the card while it is in the air, faded, and when a
  guard is what holds the case the column MUST show the guard's reason under its header
- AND a column whose status type declares a `capacity` and is full MUST refuse the card before
  anything is posted, and its header MUST read the count against the limit
- AND if the update fails (e.g., permission denied), the card MUST return to its original column

#### Scenario DASH-V1-006d: Click on case card navigates to detail
- GIVEN a case card is visible on the board
- WHEN the user clicks the card (not drags it)
- THEN the system MUST navigate to the case detail view for that case

#### Scenario DASH-V1-006e: Empty column
- GIVEN no cases are currently in the "Besluitvorming" status
- WHEN the user views the Workflow Board
- THEN the "Besluitvorming" column MUST still be displayed with count "0"
- AND the column body MUST show an empty state placeholder

#### Scenario DASH-V1-006f: Keyboard-only status transition (NEW)

- GIVEN case "2026-0042" is in the "Ontvangen" column and the user is navigating with only a
  keyboard (no mouse/touch)
- WHEN the user focuses the case card and presses `M` (or opens the card's menu button), then picks
  "In behandeling" from the card's menu
- THEN the system MUST update the case's `status` to the "In behandeling" statusType ID via the
  same persistence path as the drag-and-drop scenario (optimistic move, the offered transition
  posted to the status-transition engine; on failure the card reverts and the board says the
  refusal in its alert, in the engine's own words)
- AND the card MUST move to the "In behandeling" column
- AND the card's existing "open case detail" keyboard activation (Enter on the card's title)
  MUST remain unaffected by the move gesture
- AND the move MUST be discoverable without the `M` gesture: the card carries a focusable menu
  button that opens the same menu

> Superseded the tabbable "Move to…" menu this scenario originally specified. That menu listed
> every board column, and columns are merged by status NAME across every case type on the
> instance — two hundred entries on a real register, nearly all of them statuses the case cannot
> reach. The keyboard path is preserved as the `M` key; the list is now the engine's offer for
> that one case.

#### Scenario DASH-V1-006h: The card menu says what the case can reach (NEW)

- GIVEN a case whose workflow offers two transitions, one of them held by a failing guard
- WHEN the user opens the card's menu, with its menu button or by pressing `M` on the card
- THEN only the statuses `/api/case/{id}/available-transitions` offers MUST be selectable; every
  other column MUST be marked not allowed
- AND a transition whose guards failed MUST be listed, unselectable, showing the guard's reason

#### Scenario DASH-V1-006g: Drag path shares the move (NEW)

- GIVEN a mouse/touch user
- WHEN they drag a card between columns as in Scenario DASH-V1-006c
- THEN the drop MUST go through the same transition path as the keyboard move of Scenario
  DASH-V1-006f: the engine's offer for that case, the same POST, revert and the board's alert on refusal
- AND the card's click (Scenario DASH-V1-006d) and its selection checkbox MUST keep working: a
  press without movement is a click, and the checkbox is never a drag handle

> What is kept across the board's rewrites is the write path: one move, whichever gesture asks for
> it.

### Requirement: REQ-DASH-FIX-001 Application.php Widget Registration [FIX]

The system SHALL register the three existing Nextcloud Dashboard widget classes (`CasesOverviewWidget`, `MyTasksWidget`, `OverdueCasesWidget`) in `Application.php` via `$context->registerDashboardWidget()`. It MUST fix `CasesOverviewWidget`'s route reference from the non-existent `.dashboard.index` to the correct `.dashboard.page`.

#### Scenario DASH-FIX-001a: Widgets appear in Nextcloud Dashboard
- GIVEN the user navigates to the Nextcloud Dashboard (`/apps/dashboard`)
- WHEN widgets have been registered in Application.php
- THEN the Dossiq widgets (Cases Overview, My Tasks, Overdue Cases) MUST be available for the user to add
- AND the widgets MUST load without routing errors

#### Scenario DASH-FIX-001b: CasesOverviewWidget deep link resolves correctly
- GIVEN the user has added the Cases Overview widget to their Nextcloud Dashboard
- WHEN the widget renders and the user clicks a link in it
- THEN the system MUST navigate to the correct Dossiq route (`.dashboard.page`)
- AND a 404 or broken navigation MUST NOT occur

### Requirement: One work table with days left and row actions (REQ-DASH-019)
The Dashboard page SHALL show your open tasks in one table with the columns title, case and days left. You see each task once. Each row SHALL offer Pick up and Complete as row actions where the widget vocabulary supports them, and SHALL open the task otherwise.

#### Scenario: Your tasks appear once with days left
- **GIVEN** you have three open tasks, one of them due tomorrow
- **WHEN** you open the Dashboard
- **THEN** the My work table lists the three tasks once each, and the row due tomorrow reads "1 days remaining" or "Due today" depending on the clock
- @e2e covered by `tests/e2e/dashboard-tiles.spec.ts` (tasks.md 3.1)

#### Scenario: You complete a task from the row
- **GIVEN** a task in status active assigned to you
- **WHEN** you choose Complete on its row
- **THEN** the task leaves the table and the case's task count drops by one
- @e2e exclude blocked on nextcloud-vue row actions for object-table; until then the row opens TaskDetail, whose lifecycle buttons `tests/e2e/case-detail-kpis-and-tabs.spec.ts` already covers

### Requirement: View all keeps the tile's filter (REQ-DASH-020)
Every table on the Dashboard SHALL carry a View all link whose route query equals the table's own filter. You land on a list showing the same rows the tile showed, not the whole index.

#### Scenario: View all from the deadlines table
- **GIVEN** nine cases past their deadline and thirty open cases
- **WHEN** you follow View all on the Deadlines table
- **THEN** the Cases index opens with the deadline filter applied and lists the cases within the deadline window only
- @e2e covered by `tests/e2e/dashboard-tiles.spec.ts` (tasks.md 3.1)

### Requirement: KPI tiles render on a fresh load (REQ-DASH-021)
The five stat tiles SHALL render their values on the first load of the Dashboard in a new browser session. You never see "Widget not available" for a tile whose endpoint answers.

#### Scenario: A fresh load of the Dashboard shows every KPI tile
- **GIVEN** a new browser context with no page visited before
- **WHEN** you open `/apps/dossiq/dashboard`
- **THEN** the tiles Open cases, Overdue, Completed this month, My tasks and SLA compliance each show a number
- @e2e covered by `tests/e2e/dashboard-tiles.spec.ts` (tasks.md 3.1)
- Superseded 2026-09-13 (dashboard-my-work-split): opening `/apps/dossiq/`
  now lands on My Work, not the Dashboard — see
  `openspec/specs/my-work-landing/spec.md`'s "My Work is the default landing
  page" requirement for that scenario.

### Requirement: The case type list on New case is sorted and filtered (REQ-DASH-022)
The New case form SHALL list case types ordered by title, without drafts and without types whose validity has ended. You pick from a list you can scan.

**Build note (task 2.5).** Only the drafts clause is shipped. The other two need an upstream change and are recorded in design D5 and tasks 2.5a / 2.5b, so the one scenario below is split rather than left claiming coverage it does not have.

#### Scenario: Draft case types are absent
- **GIVEN** a draft case type and a published one
- **WHEN** you open New case and expand the case type field
- **THEN** the draft does not appear and the published one does
- @e2e covered by `tests/e2e/dashboard-tiles.spec.ts` (tasks.md 3.1)

#### Scenario: Expired types are absent, and the rest are alphabetical
- **GIVEN** a case type whose `validUntil` is yesterday and a case type with no `validUntil`
- **WHEN** you open New case and expand the case type field
- **THEN** the expired one is absent, the open-ended one is present, and the list reads alphabetically
- @e2e exclude blocked upstream twice over. OpenRegister's filter grammar ANDs every operator on a property with no OR key, so "validUntil is null OR on or after today" cannot be expressed and the achievable `validUntil[gte]` would drop every open-ended type instead. Separately, nextcloud-vue's reference picker sends `_limit` and the relation filter only, never `_order`, so the list cannot be sorted from either the manifest or the schema. Shipping either as a manifest key would validate, ship and do nothing. See design D5, tasks 2.5a and 2.5b.

#### Scenario: Recently used types come first
- **GIVEN** you created a case of type Melding openbare ruimte last week
- **WHEN** you open New case
- **THEN** that type is at the top of the list
- @e2e exclude blocked on nextcloud-vue `recentFirst` for a reference field; no dossiq-side interim, the sorted list is the behaviour until then

### Requirement: Every dossiq widget declares who may see it (REQ-WRD-01)

Every widget dossiq declares in `src/manifest.json` SHALL carry the roles
that may see it. A structural test SHALL fail when a dossiq widget
declares no roles and carries no reason-bearing allowlist entry, and SHALL
fail when an allowlisted widget gains a declaration without its entry being
removed. A dashboard widget definition SHALL be read from `config.widgets`,
from `widgets`, and from the `widgets` of every view in `config.views`. A
placement (`widgetKey` with grid coordinates) SHALL NOT count as a
definition.

#### Scenario: a widget without a declaration fails the build

- **GIVEN** a new widget declared with no roles
- **WHEN** the structural test runs
- **THEN** it SHALL fail, naming the widget and its page

#### Scenario: a widget for everyone says so

- **GIVEN** a widget every reader may see
- **WHEN** it is allowlisted with that reason
- **THEN** the structural test SHALL pass

#### Scenario: A widget inside a view is checked

- GIVEN a dashboard page whose view "team" declares a widget `team-sla`
  with `roles: ["dossiq-teamleider"]`
- WHEN the widget roles are read
- THEN `team-sla` is among the dashboard widgets
- AND a reader without `dossiq-teamleider` gets the verdict `hidden`

#### Scenario: Moving widgets into views leaves the allowlist true

- GIVEN the landing page shows `my-work` and `deadlines` in its "mine" view
- WHEN the allowlist test asks which allowlisted widgets are gone
- THEN neither is reported as gone

### Requirement: A widget answers nothing to a reader who may not see it (REQ-WRD-02)

The check SHALL be on the widget's data read, not in the browser. A reader
holding none of a widget's declared roles SHALL receive none of its data,
whatever the page requests. The page SHALL be laid out without the widget
and SHALL NOT render it as an empty box.

#### Scenario: a case handler does not receive the financial tile
@e2e tests/e2e/widget-roles-declared.spec.ts

- **GIVEN** a widget declared for the financial role
- **WHEN** a case handler opens the page
- **THEN** the widget SHALL NOT be rendered
- **AND** the page payload SHALL carry none of its data

#### Scenario: the rest of the page still works
@e2e tests/e2e/widget-roles-declared.spec.ts

- **GIVEN** the same reader and page
- **WHEN** they open it
- **THEN** every widget they do hold a role for SHALL be rendered

#### Scenario: no empty box
@e2e tests/e2e/widget-roles-declared.spec.ts

- **GIVEN** a reader who may not see one widget on a page
- **WHEN** they read the page
- **THEN** no placeholder SHALL be shown where it would have been

#### Scenario: asking for it directly still refuses

- **GIVEN** a reader holding none of a widget's roles
- **WHEN** they call the widget's data endpoint directly
- **THEN** it SHALL refuse

### Requirement: A role that resolves to nothing hides the widget (REQ-WRD-03)

A widget declaring a role that cannot be resolved SHALL NOT be rendered,
and the failure SHALL be reported to an administrator. It SHALL NOT default
to visible.

#### Scenario: a renamed role does not open a figure to everyone
@e2e tests/e2e/widget-roles-declared.spec.ts

- **GIVEN** a widget declaring a role that no longer exists
- **WHEN** any reader opens the page
- **THEN** the widget SHALL NOT be rendered

Proven on the server since 11 Dec 2026: the e2e removes the `beheerders` group the SLA Compliance tile declares and, as the administrator (who holds its other roles), finds `slaCompliance` absent from the kpis payload and the tile gone in both menu profiles, then restores the group and its members. It used to feed the page a doctored manifest as a case handler, who never sees the tile, so it could not fail.

#### Scenario: an administrator is told

- **GIVEN** a widget with an unresolvable role
- **WHEN** an administrator reads the configuration report
- **THEN** it SHALL name the widget and the missing role

### Requirement: The simple cases list leads with three counted views and six columns (REQ-DASH-026)
In the simple structure the cases list MUST lead with the views Alles, Mijn
zaken and Termijn deze week, each with a count, as board DqCases draws them, and
MUST keep every other lens reachable behind the overflow chip after them. It
MUST show the columns Zaak (the title with the case number under it), Type,
Status, Behandelaar, Team and Termijn.

#### Scenario: Three views and the rest behind the chip
@e2e exclude The counts need library 2.60.0 on a live instance; the lenses, their order and their filters are asserted in simpleListAndDashboard.spec.js.
- **GIVEN** the simple structure
- **WHEN** a handler opens the cases list
- **THEN** the strip MUST show Alles, Mijn zaken and Termijn deze week with a count each
- **AND** every other lens MUST be offered behind the overflow chip, which names how many it holds ("Nog 18 filters")

### Requirement: A deadline that ends today is late in the simple structure (REQ-DASH-027)
In the simple structure a case whose deadline is today MUST be marked late on
the board, in the list and in the week strip. In the full structure the board
MUST keep its own rule.

#### Scenario: A card due today
@e2e exclude The rule and the card's reading of it are asserted in simpleListAndDashboard.spec.js.
- **GIVEN** the simple structure and a case whose deadline is today
- **WHEN** a handler opens the board
- **THEN** the card MUST be marked overdue

#### Scenario: The full structure keeps its rule
@e2e exclude Asserted in simpleListAndDashboard.spec.js.
- **GIVEN** the full structure and a case whose deadline is today
- **WHEN** a handler opens the board
- **THEN** the card MUST show a warning, not overdue

### Requirement: The simple pages draw the Zuiddrecht boards' header, cards and footer (REQ-DASH-028)
In the simple structure the dashboard MUST draw the greeting on the page ground
with a "My work | My team" switch, MUST draw First today without a second card
around it, MUST draw the four counts stacked and MUST show no widget Actions
menus. The case page MUST draw its header as a card holding the stages, and
MUST place the banner stack in the side column. The cases list MUST show its
title, the count of rows and the case number under the title. The board MUST
NOT offer a Dashboard button. The navigation footer MUST hold Settings and Help
only. The full structure MUST keep every one of these pages as it was.

#### Scenario: The dashboard header and First today
@e2e exclude Library opt-ins asserted on the built manifest in simpleListAndDashboard.spec.js; the coordinator compares the page with DqDashboard live.
- **GIVEN** the simple structure
- **WHEN** a handler opens the dashboard
- **THEN** the greeting MUST sit on the page ground with My work and My team at its right
- **AND** My team MUST open the team queue
- **AND** First today MUST be drawn without a card around its own card

#### Scenario: The case page header
@e2e exclude Asserted on the built manifest in simpleCasePage.spec.js; compared with DqCase live.
- **GIVEN** the simple structure
- **WHEN** a handler opens a case
- **THEN** the stages MUST sit inside the header card
- **AND** favourite, follow and attention MUST be in the side column, not above the tabs

#### Scenario: The full structure is unchanged
@e2e exclude A comparison of the built pages with the manifest, asserted in simpleListAndDashboard.spec.js and simpleCasePage.spec.js.
- **GIVEN** the full structure
- **WHEN** the pages are built
- **THEN** the dashboard, the case page, the list and the board MUST equal what the manifest declares

### Requirement: My open work is a start page widget that any dashboard can render (REQ-DASH-023)
dossiq MUST offer one dashboard widget "Mijn werk" (English source "My work") that summarises the signed-in person's open work from the one personal queue, as board DqNextcloudDashboard draws it: a row counting the open cases on their name, with how many they hold as substitute, and a row counting their open tasks, with how many are late and how many are due today. A kind with nothing open MUST be left out. Each row MUST link to the My work page. The widget MUST answer through Nextcloud's widget item API, so a host that renders items shows it without dossiq's JavaScript. It MUST offer a button "Naar Mijn werk" (English source "Go to My work") that leads to the My work page. dossiq MUST NOT offer separate My tasks or Overdue cases widgets beside it.

#### Scenario: The start page shows my cases and leads to my work
@e2e tests/e2e/my-open-work-widget.spec.ts

- **GIVEN** a handler with two open cases assigned to them and one open task
- **WHEN** they open a start page that holds the widget "Mijn werk"
- **THEN** the widget MUST read "2 open zaken op uw naam" and "1 open taak"
- **AND** "Naar Mijn werk" MUST open the My work page

#### Scenario: Items reach a host without dossiq's bundle
@e2e tests/e2e/my-open-work-widget.spec.ts

- **GIVEN** the same handler
- **WHEN** a client calls `/ocs/v2.php/apps/dashboard/api/v2/widget-items` for the widget
- **THEN** the response MUST carry the cases row and the tasks row, each linking to My work

#### Scenario: More work than fits
@e2e exclude The summary has at most two rows; tests/Unit/Dashboard/MyOpenWorkWidgetTest.php counts late, today and substitute work.

- **GIVEN** a handler with twelve open items
- **WHEN** the widget answers
- **THEN** it MUST still answer one row per kind, counting all twelve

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

@e2e tests/e2e/dashboard-layout-is-the-administrators.spec.ts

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

### Requirement: The Recently opened tile shows when, whatever its width (REQ-DASH-030)

The Recently opened tile SHALL keep its date column visible inside the tile. It
SHALL show the case title with the case number under it, and the date at the end
of the row; a long title SHALL wrap rather than push the date out of the tile.

#### Scenario: The date stays visible in a narrow tile
@e2e exclude {a layout measurement; the column setup is asserted in tests/vitest/recentTileViewedAt.spec.js and measured live at 1440px}

- **GIVEN** the Dashboard at 1440px wide, where the tile is about 340px
- **WHEN** the reader has opened a case with a long title
- **THEN** the date column SHALL be inside the tile
- **AND** the case number SHALL show under the title

### Requirement: The workflow board page config declares no half register/schema pair

No custom page in the manifest or a structure profile SHALL declare only one
of `config.register` and `config.schema`.

> The WorkflowBoard custom page this was written for has retired: the workflow
> board is the Cases list in board view, an index page that declares both. The
> rule for every other custom page stands.

#### Scenario: Opening the workflow board
<!-- @e2e exclude Manifest shape; proven by tests/vitest/customPageTypesConfig.spec.js and live on :8099 (console without the CnPageRenderer warning). -->
- **GIVEN** a user opens the workflow board
- **WHEN** the page renders
- **THEN** the console holds no `declares only one of config.register / config.schema` warning

<!-- BEGIN retrofit-2026-05-24-dashboard -->

<!-- Widget implementation surface (retrofit) -->

### Requirement: REQ-DASH-016: The Nextcloud dashboard SHALL provide CasesOverview, MyTasks and StartCase widgets

@e2e exclude NC dashboard widget registration (IWidget PHP classes); widget deep-link is app-boot plumbing covered by PHPUnit.

`CasesOverviewWidget`, `MyTasksWidget` and `StartCaseWidget` SHALL each implement `OCP\Dashboard\IWidget` with stable kebab-case ids (`dossiq-cases-overview`, `dossiq-my-tasks`, `dossiq-start-case`), localised titles via `IL10N::t()`, deterministic `getOrder()` return values, MDI-style `getIconClass()`, and an in-app `getUrl()` deep link. Each widget's `load()` SHALL register the corresponding webpack-built Vue bundle via `Util::addScript()` + `Util::addStyle()` — no server-side data computation in PHP.

#### Scenario: StartCase widget exposes deep-link to the case-creation flow
- **WHEN** a user clicks the Start Case widget tile
- **THEN** the dashboard SHALL navigate to the URL returned by `StartCaseWidget::getUrl()` (which deep-links to `/cases/new`)

### Requirement: REQ-DASH-017: DashboardController SHALL expose the in-app dashboard data endpoints

@e2e exclude Backend PHP DashboardController spec; endpoint payload structure covered by PHPUnit controller tests.

`OCA\Dossiq\Controller\DashboardController` SHALL serve the in-app dashboard surface (not the Nextcloud dashboard system, which is widget-driven and loads client-side). The controller SHALL provide endpoints for the dashboard landing-page Vue to fetch its initial state (KPIs, layout, widget data) so the SPA can render without spinning up multiple per-widget HTTP requests.

#### Scenario: Initial dashboard payload
- **WHEN** an authenticated user opens the in-app dashboard (`/dashboard`)
- **THEN** `DashboardController` SHALL respond with a single payload containing the user's saved layout plus the data each widget needs to render its first frame

### REQ-DASH-018: All three workflow widgets SHALL be registered at app boot via Application

@e2e exclude NC Application::register() PHP bootstrap spec; widget picker registration covered by PHPUnit.

`OCA\Dossiq\AppInfo\Application::register()` SHALL register `CasesOverviewWidget`, `MyTasksWidget`, and `StartCaseWidget` with the Nextcloud dashboard container so they appear in the dashboard widget picker. Registration order SHALL match the canonical `getOrder()` return values.

#### Scenario: Widgets appear in the dashboard picker
- **WHEN** an authenticated user opens the dashboard widget picker
- **THEN** all three workflow widgets SHALL be listed alongside the signalering widgets

<!-- END retrofit-2026-05-24-dashboard -->

<!-- Dashboard page render (UI surface) -->

### REQ-DASH-UI-01: The in-app dashboard page SHALL render its shell on navigation

The Dossiq dashboard landing page (`CnDashboardPage`, route `/`) SHALL mount and
render a stable shell — the "Dashboard" page heading, its action controls, and the
widget grid container — regardless of whether the underlying OpenRegister
aggregation endpoints return data. This is a real, browser-verifiable UI surface
and is covered by a Playwright test that navigates to the dashboard via the
sidebar and asserts the rendered shell (data rows themselves remain
data-dependent and are excluded above).

#### Scenario: Dashboard page renders heading and widget grid
- **GIVEN** an authenticated user on the Dossiq app
- **WHEN** they click the "Dashboard" entry in the app sidebar
- **THEN** the main content MUST show a level-1 "Dashboard" heading (the page title CnPageHeader renders)
- **AND** the widget grid container MUST render (showing the configured widget tiles or their unavailable-placeholder shells)

## Non-Functional Requirements

- **Performance**: Dashboard MUST load within 2 seconds for up to 1000 cases. Individual API calls SHOULD complete within 500ms. Data is fetched using `Promise.allSettled` with a limit of 1000 cases, 100 case types, 500 status types, and 100 tasks.
- **Accessibility**: All KPI cards MUST have appropriate ARIA labels. Charts MUST have text alternatives. The dashboard MUST meet WCAG AA standards. All clickable elements MUST be keyboard-navigable.
- **Localization**: All labels, messages, and date formatting MUST support English and Dutch localization using `t('dossiq', ...)`.
- **Caching**: Dashboard data MAY be cached client-side for up to 60 seconds to reduce API load, but MUST be refreshable on demand via the refresh button.

### Current Implementation Status

**Substantially implemented (MVP).** The dashboard is fully functional with KPI cards, status chart, My Work preview, and quick actions.

**Implemented:**
- Dashboard page (`src/views/Dashboard.vue`) using `CnDashboardPage` from `@conduction/nextcloud-vue` with configurable grid layout.
- KPI cards row (4 cards): Open Cases (with count), Overdue (with warning styling when > 0), Completed This Month (count), My Tasks (count). Cards use material design icons (FolderOpen, AlertCircle, CheckCircle, ClipboardCheckOutline).
- KPI cards with sub-labels: "+N today", "action needed"/"all on track", "avg N days"/"no data", "N due today"/"none due today". Implemented in `src/views/dashboard/KpiCards.vue`.
- Cases by Status horizontal bar chart with proportional bar widths, status labels, counts, and color coding. Empty state: "No open cases". Implemented in `src/views/dashboard/StatusChart.vue`.
- My Work preview panel showing top 5 items (cases and tasks) with entity type badges ([CASE]/[TASK]), title, reference, deadline text, overdue highlighting. "View all my work" link navigates to MyWork route. Implemented in `src/views/dashboard/MyWorkPreview.vue`.
- Quick actions: "+ New Case" button (primary) in the header area; Refresh in the page Actions menu (amended 11 Dec 2026 to board DqDashboard, DASH-007).
- Case creation dialog (`CaseCreateDialog`) and Task creation dialog (`TaskCreateDialog`) integrated.
- Dashboard data loading via `Promise.allSettled` for resilient parallel fetching: cases (limit 1000), caseTypes (limit 100), statusTypes (limit 500), tasks (filtered by current user, limit 100).
- KPI computation (`src/utils/dashboardHelpers.js::computeKpis`) calculating open count, overdue count, completed this month count, task count.
- Status aggregation (`src/utils/dashboardHelpers.js::aggregateByStatus`).
- My Work items generation (`src/utils/dashboardHelpers.js::getMyWorkItems`).
- Empty state with welcome message (different for admin vs regular user).
- Error display with retry button.
- Auto-refresh every 5 minutes (`setInterval`).
- Loading state with `globalLoading` flag and `icon-spinning` animation.
- Grid layout with DEFAULT_LAYOUT: 4 KPI tiles (3 cols each) in row 1, cases-by-status (6 cols) and my-work (6 cols) in row 2.
- Navigation to case/task detail on work item click.
- Clickable KPI cards navigating to filtered views (Open Cases -> Cases with status=open, Overdue -> Cases with overdue=true, Completed -> Cases with status=completed, My Tasks -> Tasks view).
- Three Nextcloud Dashboard widgets registered as PHP classes: `CasesOverviewWidget` (`lib/Dashboard/CasesOverviewWidget.php`), `MyTasksWidget` (`lib/Dashboard/MyTasksWidget.php`), `OverdueCasesWidget` (`lib/Dashboard/OverdueCasesWidget.php`).
- Widget entry points: `src/casesOverviewWidget.js`, `src/myTasksWidget.js`, `src/overdueCasesWidget.js`.
- Widget Vue components: `src/views/widgets/CasesOverviewWidget.vue`, `src/views/widgets/MyTasksWidget.vue`, `src/views/widgets/OverdueCasesWidget.vue`.
- Dashboard helper components: `src/views/dashboard/KpiCards.vue`, `src/views/dashboard/StatusChart.vue`, `src/views/dashboard/OverduePanel.vue`, `src/views/dashboard/MyWorkPreview.vue`, `src/views/dashboard/ActivityFeed.vue`.

**Not yet implemented or partial:**
- REQ-DASH-003: Cases by Type chart (V1).
- REQ-DASH-004: Overdue Cases panel as separate panel in the two-column layout (overdue is shown as KPI card count but not as a detailed list panel with case details in the main dashboard -- the `OverduePanel.vue` component exists but may not be wired into the main dashboard layout).
- REQ-DASH-006: Recent Activity feed (the `ActivityFeed.vue` component exists but is not visually present in the `Dashboard.vue` template -- no `#widget-activity` slot).
- REQ-DASH-011: Average Processing Time KPI (V1) -- the `kpis` object has `avgDays` field and the KPI card supports displaying "avg N days" but the actual calculation may not be complete.
- REQ-DASH-012: SLA Compliance widget (V1) -- not implemented.
- REQ-DASH-013: Workload Distribution widget (V1) -- not implemented.
- RBAC scoping -- dashboard fetches all cases (limit 1000) without explicit RBAC filtering (relies on OpenRegister's built-in access control).
- Layout responsiveness (single-column collapse on narrow viewports).

### Standards & References

- **WCAG AA**: KPI cards need ARIA labels, charts need text alternatives.
- **Nextcloud Dashboard API**: Three IWidget implementations for Nextcloud-native dashboard integration.
- **Nextcloud Activity API (`OCP\Activity\IManager`)**: Activity feed data source (mentioned in spec, `ActivityFeed.vue` component exists).
- **GEMMA**: Dashboard follows zaakgericht werken management information patterns.
- **Competitor reference**: Dimpact ZAC provides a dashboard with case counts, overdue warnings, and team workload views. Flowable Platform includes case KPI dashboards with SLA compliance metrics and workload distribution.

### Requirement: A dashboard can show a KPI as a gauge (REQ-CRS-35)

A reader arranging a dashboard SHALL be able to add a KPI as a gauge that shows the value against its target. The gauge SHALL show the value and the target in words as well.

Rows: `10.1` (dossiq matrix).

#### Scenario: A gauge against its target
@e2e exclude a figure against a seeded target the e2e instance does not hold; covered by tests/vitest/kpiTargetGauge.spec.js
- **GIVEN** a KPI of 80 percent on time against a target of 90
- **WHEN** a reader adds it as a gauge
- **THEN** the gauge shows 80 against 90 and reads "80% of target 90%"
