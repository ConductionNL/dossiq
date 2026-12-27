---
status: done
---
# Doorlooptijd Dashboard Specification

## Purpose

The doorlooptijd (processing time) dashboard provides SLA adherence analytics for case management. It enables team leads and case managers to monitor processing time compliance by case type, identify at-risk cases, and track compliance trends over time. All data is derived from existing case and case type fields in OpenRegister.

**Feature tier**: V1

**ZGW mapping**: Doorlooptijd corresponds to `Zaak.uiterlijkeEinddatumAfdoening` (deadline) and `ZaakType.doorlooptijd` (processing deadline).

## Data Sources

- **Cases**: OpenRegister schema `case` — fields: `startDate`, `endDate`, `deadline`, `plannedEndDate`, `status`, `caseType`
- **Case Types**: OpenRegister schema `caseType` — field: `processingDeadline` (ISO 8601 duration, e.g., `P30D`)
- **Status Types**: OpenRegister schema `statusType` — field: `isFinal` (boolean)

## Requirements

### Requirement: SLA compliance rate widget [V1]

The doorlooptijd dashboard SHALL display an overall SLA compliance rate as a prominent KPI, showing the percentage of completed cases that finished within their case type's `processingDeadline`.


#### Scenario: Overall compliance rate calculation
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/DeadlineComplianceScenariosTest.php::testEightyTwoOfAHundredClosedCasesReadAsEightyTwoPercent (phpunit)
- **WHEN** the user views the doorlooptijd dashboard
- **AND** there are 100 completed cases in the selected date range
- **AND** 82 of those cases had actual processing time (endDate - startDate) less than or equal to their case type's processingDeadline
- **THEN** the on-time percentage of the KPI MUST be 82 (shipped: the KPI carries the percentage only, not an "82 / 100" count)

#### Scenario: No completed cases in range
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testNoCompletedCasesInTheRangeHasNoOverallRate (phpunit)
- **WHEN** the user views the doorlooptijd dashboard
- **AND** there are zero completed cases in the selected date range
- **THEN** the system MUST display "No data" instead of a percentage
- **AND** the system MUST NOT show 0% or error states

#### Scenario: Cases without SLA target
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/DeadlineComplianceScenariosTest.php::testCasesWithoutASlaTargetDoNotCountTowardsTheRate (phpunit)
- **WHEN** a completed case's case type has no `processingDeadline` set
- **THEN** the system MUST exclude that case from SLA compliance calculations
- **AND** the on-time percentage MUST be computed over the cases that have a deadline only (shipped: no "excluded" note is drawn)

### Requirement: SLA compliance breakdown by case type [V1]

The doorlooptijd dashboard SHALL display a breakdown of SLA compliance per case type, allowing users to identify which case types have the best and worst compliance.


#### Scenario: Compliance by case type as a list of percentages
- **WHEN** the user views the doorlooptijd dashboard
- **AND** case type "Vergunning" has 40 completed cases, 35 within SLA
- **AND** case type "Bezwaar" has 30 completed cases, 20 within SLA
- **THEN** the system MUST display a table showing each case type with:
  - Case type name
  - Total completed count
  - Within-SLA count and percentage
  - Average actual processing days
  - Target processing days (from `processingDeadline`)
- **AND** the system MUST display "Naleving per zaaktype" as board DqLeadTime draws it: a list with one row per case type, its name and its within-SLA percentage ("Omgevingsvergunning 50 %"), not a donut chart

#### Scenario: Case type with zero completed cases
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testACaseTypeWithNoCompletedCasesHasNoFiguresAndNoComplianceRow (phpunit)
- **WHEN** a case type has zero completed cases in the selected date range
- **THEN** the system MUST show that case type in the table with "—" for compliance metrics
- **AND** the system MUST NOT include it in the Naleving per zaaktype list

### Requirement: Processing time distribution chart [V1]

The doorlooptijd dashboard SHALL display a histogram showing the distribution of actual processing times for completed cases.


#### Scenario: Distribution histogram with SLA line
- **WHEN** the user views the doorlooptijd dashboard
- **AND** there are completed cases with varying processing times
- **THEN** the system MUST display a bar chart (histogram) with processing time in days on the X-axis and case count on the Y-axis
- **AND** the system MUST group processing times into bins (e.g., 0-7 days, 8-14 days, 15-21 days, 22-28 days, 29-42 days, 43-56 days, 57+ days)
- **AND** when a single case type is selected in the filter, the system MUST show a vertical reference line at the SLA target days

#### Scenario: Filter by case type
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testACaseTypeFilterNarrowsTheTrendAndCarriesItsTargetLine (phpunit)
- **WHEN** the user selects a specific case type from the filter dropdown
- **THEN** the histogram MUST update to show only cases of that type
- **AND** the SLA target line MUST appear at the case type's `processingDeadline` in days

### Requirement: Monthly SLA trend chart [V1]

The doorlooptijd dashboard SHALL display a line chart showing the monthly SLA compliance rate over the selected period, enabling trend analysis.


#### Scenario: 12-month trend line
- **WHEN** the user views the doorlooptijd dashboard with default date range (last 12 months)
- **AND** each month has varying SLA compliance rates
- **THEN** the system MUST display a line chart with months on the X-axis and compliance percentage on the Y-axis
- **AND** each data point MUST show the compliance rate for cases completed in that month
- **AND** the system MUST display a horizontal reference line at 100% for the SLA target

#### Scenario: Month with no completed cases
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testAMonthWithNoCompletedCasesHasNoRateAndNotZero (phpunit)
- **WHEN** a month in the selected range has zero completed cases
- **THEN** the system MUST show that month with no data point (gap in the line)
- **AND** the system MUST NOT show 0% for that month

#### Scenario: Filter trend by case type
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testACaseTypeFilterNarrowsTheTrendAndCarriesItsTargetLine (phpunit)
- **WHEN** the user selects a specific case type from the filter dropdown
- **THEN** the trend line MUST update to show compliance rates only for that case type

### Requirement: At-risk cases panel [V1]

The doorlooptijd dashboard SHALL display a panel listing open cases that are at risk of exceeding their SLA deadline, defined as having less than 25% of the allowed processing time remaining.


#### Scenario: At-risk case identification
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testAnOpenCaseNearItsDeadlineIsAtRiskWithItsFacts (phpunit)
- **WHEN** a case has `startDate` of 25 days ago
- **AND** its case type has `processingDeadline` of `P30D` (30 days)
- **AND** the case status is not final
- **THEN** the system MUST include this case in the at-risk panel (5 days remaining = 16.7% < 25%)
- **AND** the system MUST display: case title, case identifier, case type name, days remaining, and a progress bar showing time consumed

#### Scenario: Already overdue cases in at-risk panel
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/DeadlineComplianceScenariosTest.php::testAnOpenCaseThreeDaysPastItsDeadlineIsOverdueWithNegativeDays (phpunit)
- **WHEN** a case has exceeded its deadline (today > deadline)
- **AND** the case status is not final
- **THEN** the case list MUST rate the case `overdue` and count it in the KPI's overdue figure
- **AND** the list row MUST carry negative days remaining (e.g. -3)

#### Scenario: Case without deadline
@e2e exclude covered by tests/Unit/Service/Reporting/ProcessingTimeReportServiceTest.php::testACaseWithoutAnyDeadlineIsNotAtRisk (phpunit)
- **WHEN** a case's case type has no `processingDeadline`
- **AND** the case has no explicit `deadline` field
- **THEN** the system MUST NOT include the case in the at-risk panel

#### Scenario: At-risk panel sorting
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/DeadlineComplianceTest.php::testTheMostOverdueCaseHeadsTheList (phpunit)
- **WHEN** multiple cases are at risk
- **THEN** the system MUST sort them by urgency: overdue cases first (most overdue at top), then by least remaining time

### Requirement: Average processing time per case type table [V1]

The doorlooptijd dashboard SHALL display a summary table comparing actual average processing time against the SLA target for each case type.


#### Scenario: Performance table with status indicators
- **WHEN** the user views the doorlooptijd dashboard
- **AND** case type "Vergunning" has target 30 days and average actual 24 days
- **AND** case type "Bezwaar" has target 42 days and average actual 48 days
- **THEN** the system MUST display a table with columns: Case Type, Target (days), Avg Actual (days), Compliance %, Status
- **AND** "Vergunning" MUST show a green status indicator (actual < target)
- **AND** "Bezwaar" MUST show a red status indicator (actual > target)

#### Scenario: Table sorting
- **WHEN** the user clicks a column header in the performance table
- **THEN** the system MUST sort the table by that column (toggle ascending/descending)

### Requirement: Date range filter [V1]

The doorlooptijd dashboard SHALL provide a date range filter that controls which completed cases are included in all analytics.

@e2e exclude Date range filter interactions require data to filter; V1 scenarios tested structurally as the filter controls render even with no data.

#### Scenario: Default date range
- **WHEN** the user first visits the doorlooptijd dashboard
- **THEN** the date range MUST default to the last 12 months
- **AND** all charts and tables MUST reflect data from that period

#### Scenario: Custom date range selection
- **WHEN** the user selects a custom date range (e.g., 2025-06-01 to 2025-12-31)
- **THEN** all charts, tables, and KPIs MUST update to reflect only cases completed within that range
- **AND** the at-risk panel MUST always show current open cases regardless of date range

#### Scenario: Quick date range presets
- **WHEN** the user opens the date range picker
- **THEN** the system MUST offer presets: "Last 3 months", "Last 6 months", "Last 12 months", "This year", "All time"

### Requirement: Navigation from main dashboard [V1]

The main dashboard SHALL provide navigation to the doorlooptijd analytics view.


#### Scenario: Link from main dashboard
- **WHEN** the user views the main Dossiq dashboard
- **THEN** the system MUST display a navigation element (tab or link) to access the doorlooptijd dashboard

### Requirement: Doorlooptijd page render [MVP]

The doorlooptijd page SHALL mount and render its page shell on navigation
(`DoorlooptijdDashboard.vue`, route `/doorlooptijd`), independently of whether
case data is present. The dashboard SHALL be composed of focused sub-components
under `src/views/doorlooptijd/components/` — a KPI strip (`DeadlineKpiRow`), the
chart cluster (`ComplianceCharts`: the SLA-by-case-type list, processing-time
histogram, monthly compliance trend, weekly throughput), the at-risk deadline
list (`DeadlineCaseTable`), and the per-case-type breakdown table
(`CaseTypeBreakdown`) — each receiving already-aggregated data as props from the
page-level container, with the chart/table data-shaping logic extracted to a
pure helper module (`chartShaping.js`). Decomposition MUST NOT change the
rendered behaviour, the data fetched, or the displayed strings.

RETITLED 2026-09-11. The heading is the manifest page title, "Processing time",
and has been since page-topology-cleanup (A3) made this a real `type: dashboard`
page whose header comes from the manifest. The scenario below asked for
"Processing Time Analytics", a string no component renders any more: it survives
only as an l10n key. Three tests cited this scenario and all three asserted the
title the page carries, so the requirement was the stale half, not the tests.

#### Scenario: Doorlooptijd page renders heading
- **GIVEN** an authenticated user on the Dossiq app
- **WHEN** they navigate to the doorlooptijd page
- **THEN** the main content MUST render a "Lead time" page heading, as `src/manifest.json` declares the page's title (board DqLeadTime)
- **AND** the page MUST NOT show an Internal Server Error
- **AND** the dashboard body MUST render its widgets, not page chrome alone

> **Corrected 2026-09-12.** This said "Processing Time Analytics", a heading the
> page has not rendered for some time, so the citation on it measured as smoke:
> the test could only prove the page loaded. The manifest's `title` is the
> authority and reads `Processing time`. The widget clause is new, for the same
> reason: a heading and the absence of a 500 is what a shell renders too.

#### Scenario: Dashboard is composed of focused sub-components


- **GIVEN** the doorlooptijd page has mounted with case data present
- **WHEN** the dashboard renders
- **THEN** the page-level container MUST delegate the KPI strip, charts,
  at-risk list, and per-case-type breakdown to dedicated sub-components,
  passing each its already-aggregated data as props
- **AND** the rendered output (KPI values, chart series, table rows, status
  badges, empty states) MUST be identical to the pre-decomposition monolith

### Requirement: A reader outside the lead time audience is told who the page is for

The lead time reports (`GET /api/doorlooptijd/metrics`, `GET /api/reports/processing-time`) are for the reporting
audience (controllers, beheerders, admin). A reader outside it SHALL NOT get an empty page: the page SHALL state, at
the top, "Lead time covers every case, so it is for the controller and beheerder roles." (banner `lt-refused`, shown
when the visibility endpoint answers false for the monthly chart), and the Download header action SHALL show only to
the audience. The audience itself does not change (as the Procesanalyse page, decision 2026-12-06T23:35:28Z: a report
page never answers a refused reader with a blank page).

#### Scenario: A coordinator opens the lead time page
@e2e exclude a role-refusal sentence on a manifest banner; the banner and the Download gate are the same visibleWhen pair as Procesanalyse's pm-refused, verified live on the Zuiddrecht set as pieter (dossiq-coordinators) and as admin
- **GIVEN** a user in `dossiq-coordinators` and not in controllers, beheerders or admin
- **WHEN** they open the lead time page
- **THEN** the page SHALL show the sentence naming the controller and beheerder roles
- **AND** it SHALL NOT offer Download
- **AND** a controller SHALL see the page's figures and Download, and no such sentence

### Requirement: Empty state [V1]

The doorlooptijd dashboard SHALL handle the case when no data is available gracefully.

#### Scenario: No cases exist
- **WHEN** the user views the doorlooptijd dashboard
- **AND** there are zero cases in the system
- **THEN** the system MUST display an empty state message: "No case data available for doorlooptijd analysis"
- **AND** the system MUST NOT show broken charts or error states

#### Scenario: No case types with SLA targets

@e2e exclude This scenario requires case types to exist in the system but none having a processingDeadline configured; cannot be tested without pre-seeded case types, and with zero case types the "no cases exist" empty state takes precedence.

- **WHEN** all case types have no `processingDeadline` configured
- **THEN** the system MUST display a message: "No SLA targets configured. Set processing deadlines on case types in Settings to enable compliance tracking."

### Requirement: Dwell and processing time count working hours, and say so [V1]

`DwellTimeAnalyzer` SHALL report each interval as working hours on the
organisation calendar and as wall-clock hours. The Process mining and
Processing time pages SHALL show working hours as the headline column,
wall-clock hours beside it, and SHALL name the clock in each column header.
Dwell SHALL be reported per phase and per assignee.

#### Scenario: A weekend is not working time
@e2e exclude covered by tests/Unit/Service/ProcessMining/WorkingClockTest.php::testWithTheEngineTheAnswerIsTheEngines (phpunit)

- **GIVEN** a phase entered Friday 16:00 and left Monday 09:00
- **WHEN** dwell is computed on the organisation calendar
- **THEN** working hours SHALL be 1 and wall-clock hours SHALL be 65

#### Scenario: The page says which clock it counted on
@e2e tests/e2e/dwell-time-clock.spec.ts

- **GIVEN** an instance without the engine calendar
- **WHEN** the report is drawn
- **THEN** the working-hours column SHALL be titled so that it names the
  approximation, and SHALL NOT be titled Working hours

#### Scenario: The page names the clock
@e2e tests/e2e/dwell-time-clock.spec.ts

- **GIVEN** the Process mining page
- **WHEN** you read the dwell table
- **THEN** the headline column SHALL be titled "Werkuren" (en "Working hours")
- **AND** a second column SHALL be titled "Klokuren" (en "Wall-clock hours"), as board DqProcessAnalysis draws them

#### Scenario: Per assignee
@e2e tests/e2e/dwell-time-clock.spec.ts

- **GIVEN** status records by two handlers
- **WHEN** you read the dwell table by handler
- **THEN** both handlers SHALL be listed with their working hours
- **AND** time no status record attributed SHALL be listed under its own row
  rather than dropped

### Requirement: Time in a status is held on the case, sortable and filterable (REQ-SDW-01)

The case SHALL hold the time spent in its current status and the total time
spent in each status it has visited, written as the status changes and
counted on the organisation's working calendar. The work list SHALL sort and
filter on those numbers. The process mining page SHALL read the same numbers
rather than computing a second set.

#### Scenario: A handler sorts the work list by time in status
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** a queue of cases in the same status for different lengths of time
- **WHEN** the handler sorts by time in the current status
- **THEN** the longest-standing case SHALL be first

#### Scenario: The filter finds cases over a threshold
@e2e tests/e2e/what-a-status-declares.spec.ts

- **GIVEN** four cases more than twenty working days in their current status
- **WHEN** the work list is filtered on that threshold
- **THEN** exactly those four SHALL be returned

#### Scenario: The page and the list agree

- **GIVEN** a case with three status visits
- **WHEN** the process mining page and the case are read
- **THEN** the per-status totals SHALL be identical
- **AND** both SHALL be counted on the working calendar

### Requirement: The processing-time averages can be grouped per week, month, quarter or year

The metrics endpoint SHALL accept `granularity` of `week`, `month`, `quarter` or `year` (default `month`) and SHALL
group the averages in `summary.monthlyAvgDays` by it over the period window, oldest group first and today's group last,
labelled `YYYY-Www`, `YYYY-MM`, `YYYY-Qn` or `YYYY`, naming the grouping in `summary.granularity`. Any other value SHALL
be refused with 400. The processing-time page SHALL offer Maand, Kwartaal and Jaar as the grouping, open on Maand, and
keep the one-year window.

#### Scenario: A year per quarter
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/ThroughputSummaryTest.php::testSummaryGroupsTheWindowPerQuarter (phpunit)

- **GIVEN** cases closed in February, July and September 2026, read on 16 October 2026
- **WHEN** the metrics are read with `granularity=quarter`
- **THEN** the groups are 2025-Q4 to 2026-Q4, with the averages in Q1 and Q3

### Requirement: The case-type breakdown can count only recently closed cases
The metrics endpoint MUST accept an optional `breakdownClosedWithin` parameter of the form `<n>m` or `<n>d`. When it
is set, `caseTypeBreakdown` MUST count only closed cases whose end date is on or after today minus that window. When
it is absent, every closed case MUST count, as before. A malformed value MUST be refused with HTTP 400.

#### Scenario: a long case closed long ago no longer sets the average
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/CaseTypeBreakdownTest.php::testBreakdownCountsOnlyCasesClosedOnOrAfterTheDate (phpunit)
- **GIVEN** a case type with one case closed 516 days ago after 182 days
- **AND** another case type with two cases closed last week
- **WHEN** a widget reads the metrics with `breakdownClosedWithin=1m`
- **THEN** `caseTypeBreakdown` lists only the second case type

#### Scenario: without the parameter nothing changes
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/CaseTypeBreakdownTest.php::testBreakdownCountsOnlyCasesClosedOnOrAfterTheDate (phpunit)
- **GIVEN** the same cases
- **WHEN** a widget reads the metrics without `breakdownClosedWithin`
- **THEN** `caseTypeBreakdown` lists both case types

#### Scenario: a malformed window is refused
@e2e exclude covered by tests/Unit/Controller/DoorlooptijdControllerContractTest.php::testMetricsRejectsAMalformedBreakdownWindow (phpunit)
- **WHEN** a client reads the metrics with `breakdownClosedWithin=last month`
- **THEN** the endpoint answers 400 with "breakdownClosedWithin must look like 1m or 30d"

### Requirement: The processing-time summary gives its average to one decimal

The processing-time metrics summary SHALL contain `avgDaysDecimal`: the average of the same closed cases as `avgDays`,
rounded to one decimal, or null when no case closed. `avgDays` SHALL keep its whole-number value.

#### Scenario: an average with a fraction
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/ThroughputSummaryTest.php::testSummaryGivesTheAverageToOneDecimal (phpunit)
- GIVEN five cases closed in the past 12 months that took 3, 4, 3, 3 and 4 days
- WHEN the processing-time metrics are read
- THEN `summary.avgDays` is 3
- AND `summary.avgDaysDecimal` is 3.4

#### Scenario: no closed cases
@e2e exclude covered by tests/Unit/Service/Doorlooptijd/ThroughputSummaryTest.php::testSummaryDecimalAverageIsNullWithoutClosedCases (phpunit)
- GIVEN no case closed in the past 12 months
- WHEN the processing-time metrics are read
- THEN `summary.avgDays` and `summary.avgDaysDecimal` are null
