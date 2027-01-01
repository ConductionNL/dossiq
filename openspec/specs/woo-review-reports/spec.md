---
status: done
status-note: Synced 2026-11-25 from the archived change woo-review-reports; code merged on development and run live.
---
# woo-review-reports Specification

## Purpose
Two opt-in reports for a document review: throughput per reviewer per day, read only by a named group and audited per read, and the collected mail of a case reported by sender, recipient and domain, from the header fields kept when mail is collected.

## Requirements

### Requirement: Both reports are opt-in per organisation, off by default (REQ-WRR-001)

dossiq SHALL hold two admin settings, `wooReviewerThroughputReport` and `wooCollectionPartiesReport`,
both false on a fresh install. `wooReviewerThroughputReport` SHALL NOT be switchable on unless
`wooReviewerThroughputReaders` names an existing Nextcloud group. While a switch is off, its report
routes SHALL answer 403 with the sentence that the organisation has not switched the report on, and
its screen and CSV SHALL NOT be offered. The reports screen is in the menu while at least one report
is offered to the signed-in user, and SHALL draw only the halves on offer: the throughput half for a
member of the reader group while that report is on, the parties half for any signed-in user while
that report is on.

#### Scenario: Off on a fresh install
@e2e exclude covered by tests/Unit/Controller/WooReportControllerTest.php::testOffAnswers403 (phpunit)
@e2e tests/e2e/woo-review-reports.spec.ts

- **GIVEN** a fresh install
- **WHEN** a handler requests the throughput report of a Woo case
- **THEN** the route SHALL answer 403 with the not-switched-on sentence

#### Scenario: No reader group, no throughput report
@e2e exclude covered by tests/Unit/Controller/SettingsControllerWriteTest.php::testARefusedThroughputSwitchAnswers422WithTheSentence (phpunit)
@e2e tests/e2e/woo-review-reports.spec.ts

- **GIVEN** an administrator with no reader group set
- **WHEN** they try to switch `wooReviewerThroughputReport` on
- **THEN** the setting SHALL be refused, naming the missing reader group

### Requirement: Throughput per reviewer per day, read by the named group only (REQ-WRR-002)

GET `/api/woo/reports/throughput?case={id}` and `?from=&to=` SHALL answer rows
`{reviewer, displayName, day, openbaar, deels_openbaar, niet_openbaar, total}` from
`wooDocumentAssessment.assessedBy` and the date of `assessedAt` in the instance time zone. Only
members of `wooReviewerThroughputReaders` SHALL read it; an administrator outside the group SHALL be
refused like anyone else. Each read SHALL write an audit entry with the reader, the time and the
scope on every case it counts; a case that is gone has no entry and its assessments count in no row. A CSV of the same rows SHALL be offered on the screen.

#### Scenario: Assessments per reviewer per day
@e2e exclude covered by tests/Unit/Disclosure/DisclosureThroughputReportTest.php::testAssessmentsAreCountedPerReviewerPerDay (phpunit)
@e2e tests/e2e/woo-review-reports.spec.ts

- **GIVEN** the report switched on, reader group "woo-leiding", and on 2026-11-10 reviewer A assessed 3 documents openbaar and 1 niet_openbaar, and reviewer B assessed 2 deels_openbaar
- **WHEN** a member of "woo-leiding" reads the report for that case
- **THEN** it SHALL answer a row for A on 2026-11-10 with openbaar 3, niet_openbaar 1, total 4, and a row for B with deels_openbaar 2, total 2

#### Scenario: A reviewer cannot read their colleagues' numbers
@e2e tests/e2e/woo-review-reports.spec.ts

- **GIVEN** the report switched on and reviewer A not in the reader group
- **WHEN** A requests the report
- **THEN** it SHALL answer 403

#### Scenario: Every read is recorded
@e2e exclude the audit row is OpenRegister's audit trail, which no page shows; DisclosureReportReadLogTest and WooReportControllerTest::testAReadIsAudited cover it, and the 25 Nov 2026 live pass read the entry back

- **GIVEN** a reader reads the report
- **WHEN** the audit trail is read
- **THEN** it SHALL hold that reader, the time and the case or period read

#### Scenario: A review row whose case is gone is left out
@e2e exclude a destroyed case cannot be staged on the report page without destroying seeded data; DisclosureReportReadLogTest::testAGoneCaseGetsNoEntryAndIsNamedBack, RecordedReportReadTest::testAGoneCaseIsLeftOutOfTheReport and DisclosureThroughputReportTest::testTheAssessmentsOfAGoneCaseAreLeftOut cover it (decision of 30 Nov 2026, option a)

- **GIVEN** a period with assessments on two Woo cases, one of which is gone (destroyed after its retention, or removed)
- **WHEN** a member of the reader group reads the report for that period
- **THEN** it SHALL answer the rows of the case that exists, with the read recorded on that case
- **AND** the assessments of the gone case SHALL count in no row, and nothing SHALL be recorded for it
- **AND** any other failure to record the read SHALL still refuse the report

### Requirement: Collected mail keeps its header fields (REQ-WRR-003)

When a document added to a Woo case is an e-mail (`message/rfc822`, `.eml`, `.msg`, or a mail item
from an integriq mail source), the add SHALL store `provenance.mail` with `from`, `to`, `cc`,
`date` and `messageId`, read from the message headers, with addresses lower-cased. A mail whose
headers cannot be read SHALL be added with `provenance.mail.unreadable: true`, and SHALL be counted
under `unreadable` in the report rather than left out.

#### Scenario: An eml keeps its sender and recipients

- **GIVEN** an `.eml` from `a.jansen@gemeente.nl` to `b@aannemer.nl` and cc `c@gemeente.nl`
- **WHEN** it is added to a Woo case
- **THEN** its provenance SHALL hold those three addresses and the message id
- @e2e exclude covered by tests/Unit/Disclosure/DisclosureGatherAddTest.php::testAnEmlKeepsItsSenderAndRecipients (phpunit)

### Requirement: The collection reported by sender, recipient and domain (REQ-WRR-004)

GET `/api/cases/{id}/reports/mail-parties` SHALL answer, for a case of any type, over the case's collected mail, counts per
sender address, per recipient address (to and cc), and per mail domain (of sender or any recipient),
plus `unreadable`, and the same as an export (REQ-WRR-007: the engine's files). It SHALL require read access to the case and the
`wooCollectionPartiesReport` switch. The report is a generic capability (decision 182): it counts
`provenance.mail` of whatever a case collected, and a case type uses it by collecting mail; the Woo
case type is the first that does. Each count is per mail: an address or domain named twice in one
mail counts once for that mail.

The reports screen SHALL show the report for a case the reader names, as three lists (sender,
recipient, domain) with their counts, the number of mails and the number whose headers could not
be read, and the CSV download. `?case={id}` on the screen's address SHALL fill in the case, so a
link from a case opens its report. A refused read SHALL show the server's sentence and no counts.
The half is the generic component `src/components/reports/CaseMailPartiesReport.vue` (decision
182), which the reports screen mounts.

#### Scenario: By sender, recipient and domain
@e2e tests/e2e/woo-review-reports.spec.ts

- **GIVEN** the switch on, and three collected mails: two from a.jansen@gemeente.nl to b@aannemer.nl, one from b@aannemer.nl to a.jansen@gemeente.nl
- **WHEN** the parties report is read
- **THEN** sender a.jansen@gemeente.nl SHALL count 2 and b@aannemer.nl 1
- **AND** domain gemeente.nl SHALL count 3 and aannemer.nl SHALL count 3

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
