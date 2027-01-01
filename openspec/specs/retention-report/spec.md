---
status: done
status-note: Synced 2026-12-08 from the archived change retention-report (dossiq#5279).
---
# retention-report Specification

## Purpose

The retention report behind the Archiving card on the reports page: of the closed cases with an archive nomination and action date, what is destroyed and what is transferred in a year, what passed its action date unarchived, and the cases per year their retention period ends.

## Requirements

### Requirement: The retention report counts closed cases by the year their retention period ends

The retention report SHALL count the closed cases that carry an archive nomination (`vernietigen` or `blijvend_bewaren`) and an archive action date. For the chosen year it SHALL give the number of cases destroyed and the number transferred in that year, the number of cases whose action date has passed while their archive status is still `nog_te_archiveren`, the cases per year their action date falls in (destroyed and transferred apart), and the chosen year's cases in order of their action date. A case without a nomination or an action date SHALL NOT be counted. The year SHALL default to the current year.

#### Scenario: A year's destroyed and transferred cases
@e2e exclude covered by tests/Unit/Service/Archival/RetentionReportTest.php::testTheTemplateRenderGivesTheFiguresOfTheFormerCode (phpunit)
- **GIVEN** closed cases due to be destroyed on 1 March 2026 and 1 June 2026, and one to be transferred on 1 September 2026
- **WHEN** the report is read for 2026
- **THEN** it SHALL count 2 to destroy and 1 to transfer, and list the three cases from March to September

#### Scenario: A case past its action date
@e2e exclude covered by tests/Unit/Service/Archival/RetentionReportTest.php::testTheTemplateRenderGivesTheFiguresOfTheFormerCode (phpunit)
- **GIVEN** a closed case to be destroyed on 1 January 2026 whose archive status is still `nog_te_archiveren`
- **WHEN** the report is read on 8 December 2026
- **THEN** it SHALL count that case as past its action date

### Requirement: The retention report is for the reporting audience

`GET /api/reports/retention` SHALL answer only the reporting audience, as the other reports on the reports page, and read the cases as the caller, so a case the caller may not read is not counted. Any other caller SHALL get 403 before the report is computed.

#### Scenario: A reader outside the audience
@e2e exclude covered by tests/Unit/Service/Archival/RetentionReportTest.php::testTheControllerIsForTheReportingAudience (phpunit)
- **GIVEN** a signed-in user outside the reporting audience
- **WHEN** they ask for the retention report
- **THEN** the report SHALL answer 403

### Requirement: The Archiving card opens the retention report

The Archiving card on the reports page SHALL open the retention report page. The page SHALL have no menu entry of its own.

#### Scenario: Opening the card
@e2e exclude covered in part by tests/vitest/reportsArchivingCardOpensRetentionReport.spec.js ('opens the retention report page', 'is the only way in: the page has no menu entry') (vitest) and tests/e2e/retention-report.spec.ts ("the Archiving card opens the report, which shows the endpoint's figures"): the card routes to the report and the report opens from it; that it opens on the current year is not asserted
- **WHEN** a reader opens the Archiving card on the reports page
- **THEN** the retention report page SHALL open for the current year
