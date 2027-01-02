---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# termijn-reporting Specification

## Purpose
Produces termijn and dwangsom reporting for management and audit, including a quarterly KPI report per zaaktype and an annual dwangsom audit report for the jaarrekening, both exportable as CSV/JSON. It also exposes an aggregated dashboard KPI endpoint returning within-termijn percentage, average duration, overrun count, and dwangsom totals, cached and refreshed at least hourly.

## Requirements

### Requirement: Reporting voor management en accountant (REQ-TERM-009)

The system SHALL produce a quarterly termijn-KPI report per zaaktype and an annual dwangsom audit report for the jaarrekening, and SHALL expose an aggregated dashboard KPI endpoint.

#### Scenario: Quarterly KPI report per zaaktype
@e2e exclude covered by tests/Unit/Service/DeadlineReportingServiceTest.php::testQuarterlyReportAggregatesPerType and ::testQuarterlyReportCountsNoticesAndPenaltiesFromAccruals and ::testCsvExportShape (phpunit)

- **GIVEN** an afdelingshoofd requests the kwartaalrapport for a period
- **WHEN** the report is generated
- **THEN** the response SHALL include, per zaaktype, totaal-zaken, percentage-binnen-termijn, gemiddelde-doorlooptijd, aantal-verlengingen, aantal-overschrijdingen, aantal-ingebrekestellingen, and totaal-dwangsom-uitgekeerd
- **AND** the report SHALL be exportable as CSV/JSON with report metadata

#### Scenario: Annual dwangsom audit report
@e2e exclude covered in part by tests/Unit/Service/DeadlineReportingServiceTest.php::testTheAnnualStatementKeepsItsWholeShape and ::testDwangsomAuditReportFiltersByYear (phpunit): the statement for a year lists the payouts paid in it with their reference, amount, payment date, payment reference and status, and sums the count and total amount. Spec drift: the rows carry no case reference, case type, notice-of-default date or order date, and the summary has no count by status
- **GIVEN** an accountant requests the jaaroverzicht for a year
- **WHEN** the report is generated
- **THEN** a CSV/JSON SHALL list all dwangsommen with zaak-referentie, zaaktype, ingebrekestelling-datum, beschikking-datum, dwangsom-bedrag, betaal-datum, betalings-referentie, and status
- **AND** the report SHALL include summary statistics (total records, total amount, count by status)

#### Scenario: Dashboard KPI endpoint returns aggregates
@e2e exclude covered in part by tests/Unit/Service/DeadlineReportingServiceTest.php::testKpiSummary, ::testKpiCarriesTheRunningFiguresOfTheDay and ::testKpiPenaltyTotalCountsTheAccruingAmounts (phpunit): the service answers the term count, the share within term, the average duration, the overrun count, the running figures with the moment they were read, and a penalty total that adds the amounts of the counted terms (164900 for 144200 and 20700); that a definitive amount wins over the accrued one is not pinned, because the seeded rows carry equal values; the route, the hourly cache and the exact key names on the wire are not asserted here

- **GIVEN** the dashboard requests the termijn KPI widget
- **WHEN** `GET /api/dossiq/dashboard/termijn-kpi` is called
- **THEN** the response SHALL return totalCases, withinTermPercent, avgDurationDays, overrunCount, dwangsomTotal, and lastUpdated
- **AND** the aggregate SHALL be cached and refreshed at least hourly
- **AND** the penalty total SHALL add up the accruing amounts of the counted terms: each one's definitive amount, else what it accrued so far

#### Scenario: Quarterly report for one department
@e2e exclude covered by tests/Unit/Service/DeadlineReportingServiceTest.php::testQuarterlyReportFiltersOnTheCaseTypesResponsibleUnit (phpunit)

- **GIVEN** the case type Omgevingsvergunning names `Vergunningen` as its responsible unit, and Woo-verzoek names none
- **WHEN** the kwartaalrapport is asked for department `Vergunningen`
- **THEN** it counts only the terms of Omgevingsvergunning cases: a term's department is the responsible unit of its case's case type

### Requirement: Progress and days left are computed at read time (REQ-TERM-068)

A case SHALL carry a progress figure derived from the phases completed and
the term consumed, and a days-left count, both computed at read time from
the bound terms. Neither SHALL be stored. Both SHALL be on the case page,
and the same computation SHALL feed the list column when the library
offers one.

#### Scenario: a handler triages by progress
@e2e tests/e2e/phase-terms-and-the-internal-target.spec.ts

- **GIVEN** a case two phases into four with half its term consumed
- **WHEN** a handler opens it
- **THEN** it SHALL show a progress figure and a days-left count

#### Scenario: an extension moves the figure without a write
@e2e exclude covered by tests/Unit/Service/ExtensionMovesTheFigureTest.php::testAnExtensionMovesTheDaysLeftOnTheNextReadAndWritesNothing (phpunit)

- **GIVEN** a case showing 4 days left
- **WHEN** its term is extended by 14 days
- **THEN** the next read SHALL show 18 days left
- **AND** no progress value SHALL have been stored

#### Scenario: the list and the case page agree

- **GIVEN** a case rendered in a list and on its page
- **WHEN** both are read
- **THEN** the progress figure SHALL be the same in both

### Requirement: The age of the open workload is answerable per status (REQ-TERM-069)

dossiq SHALL report how old the open workload is now, grouped by status,
over cases that are still open. It SHALL be one aggregation over the
object store and SHALL NOT be a stored report or a nightly job. It SHALL
NOT be computed from closed cases.

#### Scenario: a teamleider sees the age of what is still standing
@e2e exclude covered by tests/Unit/Service/OpenWorkloadAgeTest.php::testAnAgePerStatusOverTheOpenCases (phpunit)
@e2e tests/e2e/phase-terms-and-the-internal-target.spec.ts

- **GIVEN** open cases sitting in three statuses
- **WHEN** the workload age report is read
- **THEN** it SHALL give an age per status over the open cases

#### Scenario: closed cases do not enter the number
@e2e exclude covered by tests/Unit/Service/OpenWorkloadAgeTest.php::testClosedCasesAreFilteredByTheStore (phpunit)

- **GIVEN** a status holding both open and closed cases
- **WHEN** the workload age is read
- **THEN** only the open cases SHALL be counted

#### Scenario: the report is read live

- **GIVEN** a case that has just changed status
- **WHEN** the workload age is read again
- **THEN** the case SHALL be counted under its new status
- @e2e exclude covered by tests/Unit/Service/OpenWorkloadAgeTest.php::testTheReportIsReadLive (phpunit)

### Requirement: The annual audit lists the forfeited payments by case

`GET /api/deadlines/reports/penalty-payments?year=YYYY` SHALL answer, for a caller in the reporting audience, every
penalty payment forfeited in that year, newest forfeit first, each with the case id, number and title, the case type's
title, the requester, the forfeit day (the day the calculation stopped, else its start), the amount in euros and the
payment status, plus the count, the total and the number disputed. A year outside 2020..2100 SHALL be refused with 400,
a caller outside the audience with 403. A payment whose case cannot be read SHALL still be listed with what is known.

#### Scenario: Audit 2026
@e2e exclude covered by tests/Unit/Service/PenaltyPaymentRowsTest.php::testNamesEachPaymentByItsCase and tests/Unit/Service/PenaltyPaymentRowsTest.php::testSummarisesTheYear (phpunit)

- **GIVEN** three payments forfeited in 2026 (one disputed) and one in 2025
- **WHEN** the audit for 2026 is read
- **THEN** it lists the three, newest first, each named by its case, totalling the three amounts, one disputed

### Requirement: The report cards carry their own form

The deadline dashboard SHALL draw the quarterly report with a quarter field and "Rapport laden", and the annual audit
with a year field and "Audit laden", inside their cards; it SHALL NOT offer the quarter and year as page filters.

#### Scenario: Load another quarter

- **WHEN** the reader enters 2025-Q4 and presses "Rapport laden"
- **THEN** the quarterly table reads 2025-Q4

### Requirement: the deadline dashboard lists each notice of default by its case, with its penalty

The deadline dashboard MUST list every notice of default, newest receipt first, with its case (opening the case), the day it came in, its assessment, the penalty it started and where that money stands, read from `GET /api/deadlines/notices` behind the reporting audience gate.

#### Scenario: a fixed penalty
@e2e exclude covered by tests/vitest/termijnenNoticesByCase.spec.js ('words the receipt and the penalty', 'draws the assessment and the money as pills in words, and no money as plain text') (vitest)
- GIVEN notice 2026-4863 Kapvergunning Parkstraat, received 7 August, valid, its penalty fixed at € 1.442
- THEN its row reads "Ontvangen 7 aug", "Geldig", "€ 1.442, vastgesteld" and "Betaalsignaal verstuurd"

#### Scenario: a running penalty
@e2e exclude covered by tests/vitest/termijnenNoticesByCase.spec.js ('words the receipt and the penalty', 'draws the assessment and the money as pills in words, and no money as plain text') (vitest)
- GIVEN a valid notice whose penalty has run since 16 October and stands at € 207
- THEN its row reads "€ 207, loopt sinds 16 okt" and "Bedrag nog niet vast"

#### Scenario: no penalty
@e2e exclude covered by tests/vitest/termijnenNoticesByCase.spec.js ('words the receipt and the penalty', 'draws the assessment and the money as pills in words, and no money as plain text') (vitest)
- GIVEN a notice received while the term still ran
- THEN its row reads "Te vroeg: termijn loopt nog", "Geen" and "Niet van toepassing"

#### Scenario: outside the audience
@e2e exclude covered by tests/Unit/Controller/DeadlineNoticesControllerTest.php::testNoticesRefusesACallerOutsideTheAudience (phpunit)
- GIVEN a caller outside the reporting audience
- THEN the endpoint answers 403 and reads nothing

### Requirement: The term dashboard lists the terms that end first

The term dashboard SHALL draw "Verloopt het eerst" between the notices of default and the quarterly report: the running terms that end first, each with its case, its end date, the share of the term that has passed and the days left. Progress and days left SHALL be computed at read time, as REQ-TERM-068 requires. The card SHALL NOT be drawn while its source does not answer.

#### Scenario: A controller reads the terms that end first
- **GIVEN** running terms on several cases
- **WHEN** a controller opens the term dashboard
- **THEN** the card lists the soonest ending terms with progress and days left
- **AND** a row opens its case

### Requirement: The quarterly term report groups by the case type the term belongs to (REQ-WTR-004)

`DeadlineReportingService::generateQuarterlyReport()` SHALL resolve each term instance's case type
from the case it names (`deadlineInstance.case` to `case.caseType`). When that fails, it SHALL use
the case type of the instance's `deadlineDefinition`. Each `perType` key SHALL be the case type's
identifier, with its title beside it. A term whose case type cannot be resolved either way SHALL
be counted under `unresolved`, and the report SHALL list those instance ids in
`metadata.unresolvedInstances`. No term SHALL be counted under `unknown`.

#### Scenario: Woo terms are reported under the Woo case type
@e2e exclude covered by tests/Unit/Service/DeadlineReportingServiceTest.php::testWooTermsAreGroupedUnderTheWooCaseType (phpunit)
- **GIVEN** three Woo cases and two omgevingsvergunning cases, each with a term instance in 2026 Q4
- **WHEN** GET `/api/termijn/reports/kwartaal?period=2026-Q4` is called
- **THEN** `perType` SHALL hold the Woo request case type with `totaal` 3 and the omgevingsvergunning type with `totaal` 2
- **AND** `perType` SHALL have no key `unknown`

#### Scenario: A term without a resolvable case is visible, not hidden
@e2e exclude covered by tests/Unit/Service/DeadlineReportingServiceTest.php::testNoTermIsReportedUnderUnknown (phpunit)
- **GIVEN** a term instance whose case was deleted and whose definition names no case type
- **WHEN** the quarterly report is generated
- **THEN** it SHALL be counted under `unresolved` and its id SHALL be listed in `metadata.unresolvedInstances`

### Requirement: The report says how many requests arrived and how many terms were met (REQ-WTR-005)

For each case type, the quarterly report SHALL add these counts to the existing keys:
`received` (terms whose `startDate` falls in the quarter), `met` (completed on or before
`endDateCurrent`), `missed` (status `exceeded`, or completed after `endDateCurrent`), `running`
and `suspended`, and `metShare` (met over met plus missed, as a percentage with one decimal). The
existing keys SHALL keep their meaning, because the dashboard reads them.

#### Scenario: Met, missed, running and suspended for Woo
@e2e exclude covered by tests/Unit/Service/DeadlineReportingServiceTest.php::testMetMissedRunningAndSuspendedAreCounted (phpunit)
- **GIVEN** in 2026 Q4 four Woo terms: one completed on time, one completed two days late, one running and one suspended for clarification
- **WHEN** the quarterly report is generated for 2026-Q4
- **THEN** the Woo case type SHALL report `received` 4, `met` 1, `missed` 1, `running` 1, `suspended` 1 and `metShare` 50.0
