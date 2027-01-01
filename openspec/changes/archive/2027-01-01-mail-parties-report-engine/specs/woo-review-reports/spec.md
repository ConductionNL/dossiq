## ADDED Requirements

### Requirement: The mail parties report is a report-engine template (REQ-WRR-006)

The mail parties figures of a case SHALL be defined as the report template `mail-parties`, owned by
dossiq and shipped in its register configuration, over the `mailParty` objects of the case. The
template SHALL give the mails collected, the mails that could not be read, the senders, the
recipients (addressed and copied, each counted once per mail) and the domains (each counted once per
mail), and SHALL be exportable and schedulable through the engine.

#### Scenario: The template gives the figures of the old report

- **GIVEN** a fixture of collected mails and the figures the mail parties report code produces for it
- **WHEN** the template `mail-parties` renders through the engine for the same case
- **THEN** every figure equals the old output, except that addresses are lower-cased as stored (REQ-WRR-005)
- @e2e exclude report engine behaviour with no screen of its own, covered by tests/Unit/Service/CaseDocuments/MailPartiesEngineReportTest.php (phpunit)

### Requirement: The mail parties screen and exports read the engine (REQ-WRR-007)

GET `/api/cases/{id}/reports/mail-parties` SHALL answer the figures of the template `mail-parties`
as the engine renders it for the case, with the caller's read rights, and dossiq SHALL carry no
counting code of its own for this report. `?format=` with `csv`, `xlsx`, `ods`, `html` or `pdf`
SHALL answer the engine's file for that format; another format SHALL be refused with 400. The
organisation's parties switch and read access to the case SHALL still be checked before the engine
is asked. When the engine refuses the caller's read the route SHALL answer 403 with a sentence; when
it cannot render (for example the template is not installed) it SHALL answer a JSON error with 500.

#### Scenario: The screen and the exports come from the engine

- **GIVEN** the parties switch on, a reader who may read the case, and the template `mail-parties` installed
- **WHEN** the reader opens the case's mail parties report, or asks for it as xlsx
- **THEN** the counts SHALL be the engine's JSON figures for that case, each list sorted by count, then by name
- **AND** the xlsx SHALL be the engine's own file
- @e2e exclude the screen is unchanged (CnCountTablesReport over the same route, covered by tests/e2e/woo-review-reports.spec.ts); the engine read is covered by tests/Unit/Service/CaseDocuments/MailPartiesEngineReportTest.php and tests/Unit/Controller/MailPartiesReportControllerTest.php (phpunit)

#### Scenario: An export format the engine does not offer is refused

- **GIVEN** a reader who may read the case
- **WHEN** the report is asked for as `docx`
- **THEN** the route SHALL answer 400 and render nothing
- @e2e exclude route-level refusal with no screen, covered by tests/Unit/Controller/MailPartiesReportControllerTest.php (phpunit)
