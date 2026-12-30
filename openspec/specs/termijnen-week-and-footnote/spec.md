# termijnen-week-and-footnote Specification

## Purpose
The deadline report pages: the description names the week shown, and the quarterly report ends with a summary of the decided terms. Created by change termijnen-week-and-footnote (2026-10-30).

## Requirements

### Requirement: The quarterly report summarises the decided terms

The quarterly report SHALL carry `summaryRows`: one row with `period`, `quarter`, `year`, `decided` (terms met or
missed), `withinTerm` (terms met) and `share` (the whole percentage met), and no row when nothing was decided.
DqDeadlines SHALL draw it under the quarterly table as "Kwartaal {quarter} van {year}: {decided} zaken beslist,
{withinTerm} binnen de wettelijke of verlengde termijn ({share} %)."

#### Scenario: three of four decided terms met
@e2e exclude covered by tests/Unit/Service/DeadlineReportingServiceTest.php::testQuarterlyReportSummarisesTheDecidedTerms (phpunit)

- **GIVEN** four terms in 2026-Q2 that were decided, three of them in time
- **THEN** `summaryRows` is `[{ period: "2026-Q2", quarter: 2, year: 2026, decided: 4, withinTerm: 3, share: 75 }]`

### Requirement: The deadline page names the week

The TermijnDashboard description SHALL read "{today|week} · all teams" ("Week 43 · alle teams", as board DqDeadlines draws it).

#### Scenario: the deadline page in week 43
@e2e exclude covered by tests/vitest/reportDashboardsDeclaration.spec.js::names the week and the quarter's decided terms, as board DqDeadlines does (vitest)


- **GIVEN** today falls in ISO week 43
- **WHEN** the deadline page opens
- **THEN** its description reads "Week 43 · alle teams"
