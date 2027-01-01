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
- @e2e exclude report engine behaviour with no screen of its own, covered by tests/Unit/Settings/MailPartiesReportTemplateParityTest.php (phpunit)
