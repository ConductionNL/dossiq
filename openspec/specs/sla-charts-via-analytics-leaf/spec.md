# sla-charts-via-analytics-leaf Specification

## Purpose
Draw the doorlooptijd compliance charts as widgets of the manifest dashboard, while the compliance figures are computed on the server as case logic.
## Requirements
### Requirement: Doorlooptijd Charts Are Dashboard Widgets Over Server-Shaped Series

The doorlooptijd (SLA) compliance charts SHALL be widgets of the `Doorlooptijd` dashboard page in
`src/manifest.json`, drawn by `@conduction/nextcloud-vue`'s declarative chart widgets. They SHALL read
the series the server shapes from `/api/reports/processing-time` (one `view` per widget). The browser
SHALL NOT load every case to compute them, and Dossiq SHALL NOT embed a chart library directly.

@e2e exclude The chart render is driven by the library's declarative chart widgets; the series are shaped server-side and locked by phpunit (tests/Unit/Service/Doorlooptijd/DeadlineComplianceTest.php), and the chart sizes by vitest (tests/vitest/doorlooptijdComplianceCharts.spec.js). None is a dossiq-only browser surface.

#### Scenario: Compliance charts are sized and drawn from the dashboard manifest

- **GIVEN** the `Doorlooptijd` dashboard page
- **WHEN** a team lead opens it
- **THEN** the Naleving charts SHALL be drawn 140px high with no room added under them (tests/vitest/doorlooptijdComplianceCharts.spec.js)

#### Scenario: Nothing closed shows full compliance

- **GIVEN** no closed cases match the current filter
- **WHEN** the on-time percentage is computed
- **THEN** it SHALL be 100 (tests/Unit/Service/Doorlooptijd/DeadlineComplianceTest.php::testTheOnTimePercentIsHundredWhenNothingClosed)

---

### Requirement: The Compliance Figures Are Computed On The Server As Case-Domain Logic

`OCA\Dossiq\Service\Doorlooptijd\DeadlineComplianceCalculator` SHALL compute the headline bands
(open, at risk, overdue), the on-time percentage over the last twelve months, the monthly on-time
against late series and the per-case RAG status of the open-case list, from cases that
`CaseEnricher` has enriched. The KPI bands and the list's RAG status SHALL apply the same banding rule.

@e2e exclude This is a pure computation locked by phpunit (tests/Unit/Service/Doorlooptijd/DeadlineComplianceTest.php), not a browser UI surface.

#### Scenario: The KPI counts bands and the on-time percent

- **GIVEN** enriched open and closed cases
- **WHEN** the KPI is computed
- **THEN** the open cases SHALL be counted per band and the on-time percent SHALL be derived from the closed cases (testTheKpiCountsBandsAndTheOnTimePercent)

#### Scenario: The monthly compliance buckets per month

- **GIVEN** closed cases in several months
- **WHEN** the monthly series is computed
- **THEN** each month SHALL hold its on-time and late counts, over twelve months when no range is given (testTheMonthlyComplianceBucketsPerMonth, testTheMonthlyComplianceFallsBackToTwelveMonths)

#### Scenario: The case list rates and sorts open cases

- **GIVEN** open cases with deadlines
- **WHEN** the case list is computed
- **THEN** each case SHALL carry its RAG status and the most overdue case SHALL head the list (testTheCaseListRatesAndSortsOpenCases, testTheMostOverdueCaseHeadsTheList)
