---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# complaint-management Specification

## Purpose
Manages citizen complaints as first-class entities with their own schema, sequential numbering, and the Awb chapter 9 lifecycle with enforced deadlines and extension (verdaging). Supports multi-channel intake, hearings (hoorgesprek) including calendar and video integration, escalation to formal cases, disposition tracking, complainant communication, and configurable per-tenant categories. Provides list, detail, and dashboard views plus frequency analysis that flags recurring patterns and systemic issues for management attention.

## Requirements

### Requirement: Frequency analysis MUST detect patterns in complaints
The system SHALL detect patterns in complaints, as recurring complaints about the same subject, department, or employee signal systemic issues that require management attention.

#### Scenario: Complaint frequency dashboard
@e2e exclude covered by tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testCategoriesAreRankedWithSharpRisesFlagged and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testDepartmentsSkipBlanksAndARiseFromNothingIsNotFlagged and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testChannelsCarryNoComparison and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testMonthsCoverTheTrailingYear and tests/Unit/Service/Complaint/ComplaintPatternFiguresTest.php::testHandlingIsMeasuredOnTheClosedComplaints (phpunit)
- **GIVEN** 5 complaints in the last quarter are about waiting times at the balie
- **WHEN** a manager views the complaint analytics dashboard
- **THEN** the system MUST show:
  - Complaint frequency by category (bar chart)
  - Complaint frequency by department (bar chart)
  - Complaint frequency by intake channel
  - Trend over time (line chart, monthly granularity)
  - Average resolution time by category
- **AND** categories with significantly increased frequency (>50% increase vs. previous quarter) MUST be flagged

#### Scenario: Employee complaint threshold alert
@e2e exclude covered by tests/Unit/Service/Complaint/EmployeeComplaintCountsTest.php::testThreeComplaintsInSixMonthsRaiseASignal, tests/Unit/Service/Complaint/EmployeeComplaintCountsTest.php::testThePseudonymIsKeyedWithTheInstanceSecret, tests/Unit/Service/Complaint/EmployeeComplaintCountsTest.php::testTheSameEmployeeKeepsItsPseudonymAcrossRuns, tests/Unit/Service/Complaint/EmployeeComplaintAlertTest.php::testTheAudienceHearsOnceByPseudonymUntilTheCountRises and tests/Unit/Service/Complaint/EmployeeComplaintAlertTest.php::testACountUnderTheOldPlainHashIsMovedNotAlertedAgain (phpunit); replayed on a live stack by tests/integration/employee-complaint-alert.sh, which runs the daily job through cron
- **GIVEN** 3 complaints in the last 6 months reference the same `betrokkenMedewerker`
- **WHEN** the threshold of 3 complaints per employee per 6 months is exceeded
- **THEN** the system MUST alert the HR coordinator and the department head
- **AND** the alert MUST include: employee reference (anonymized in the notification), complaint count, categories, and periods
- **AND** the anonymized employee reference MUST be `M-` plus six hex characters of an HMAC-SHA256 of the lowercased reference keyed with the instance secret (Nextcloud system value `secret`), so it cannot be recomputed from the list of user ids, and MUST stay the same for the same employee from one daily run to the next
- **AND** the counts alerted last (app config `complaint_employee_alerted`) MUST be kept under that keyed hash; a count stored under the earlier plain SHA-256 of the reference MUST be read once and moved, so nobody is alerted twice for the same count
- **AND** the alert MUST NOT be visible to the regular complaint handlers (privacy protection)
- **AND** the employee is the case property `betrokkenMedewerker` of a case of the complaint case type, compared case-insensitively, and a complaint counts on its start date (else the day it was received)
- **AND** the check runs daily, and an employee is alerted again only when their count rises above the count of the last alert

#### Scenario: Systemic issue detection
@e2e exclude covered in part by tests/Unit/Service/Complaint/ComplaintPatternsTest.php::testFiguresCountTheQuarterAgainstTheOneBefore, ::testTheAnswerCarriesNoEmployee and ::testAQuarterWithoutARiseHasNoFinding (phpunit): a category whose count rose past the flag is named in the quarter's finding with its count before and now ("Wachttijd balie (3 complaints, from 1 to 3)"), and a quarter without a rise has no finding; the tests fail when the flag is moved. Spec drift: the code flags a rise above 50 percent (`RISE_FLAG_PERCENT`), the scenario says more than 100 percent; no suggested action is produced and the PDF export is not asserted
- **GIVEN** complaint categories `wachttijd_balie` and `telefonische_bereikbaarheid` both show >100% increase in Q1 2026
- **WHEN** the quarterly analysis runs
- **THEN** the system MUST generate a "Systeemmelding" with: affected categories, complaint counts, trend direction, and suggested action
- **AND** the systemic issue report MUST be exportable as PDF for management reporting

#### Scenario: Benchmarking against targets
@e2e exclude covered by tests/Unit/Service/Complaint/ComplaintPatternNotesTest.php::testEachKpiIsJudgedAgainstItsTarget and tests/Unit/Service/Complaint/ComplaintPatternNotesTest.php::testTheBoundariesFallOnTheRightSide (phpunit)
- **GIVEN** the municipality has set targets: max 10 complaints/month, >90% resolved within Awb deadline, <15% gegrond rate
- **WHEN** the dashboard loads
- **THEN** KPI cards MUST show actual vs. target for each metric
- **AND** metrics exceeding targets MUST be highlighted in red

### Requirement: Complaint views MUST integrate with the Dossiq dashboard
Complaints MUST be accessible through dedicated views and dashboard widgets.

#### Scenario: Complaint list view
- **GIVEN** the complaints module is enabled
- **WHEN** a complaint handler navigates to "Klachten" in the sidebar
- **THEN** a list view MUST show all complaints assigned to them with: complaint number, subject, category, status, received date, deadline, and days remaining
- **AND** overdue complaints MUST be sorted to the top and highlighted in red
- **AND** the list MUST support filtering by: status, category, handler, date range, and priority

#### Scenario: Complaint detail view
- **GIVEN** complaint `KL-2026-0041` exists
- **WHEN** the handler clicks on it in the complaint list
- **THEN** a detail view MUST show: all complaint fields, status timeline, deadline panel (reusing DeadlinePanel.vue), hearing records, linked documents, activity timeline, and linked case (if escalated)
- **AND** the handler MUST be able to change status, schedule hearing, record disposition, and escalate to case from this view

#### Scenario: Dashboard complaint widget
@e2e exclude covered by tests/Unit/Service/Complaint/MyComplaintsTest.php::testRowsCountLateAndDueSoonInWorkingDays and tests/Unit/Service/Complaint/MyComplaintsTest.php::testDueSoonEndsAtFiveWorkingDaysAndAnUnansweredCalendarStaysOnTime (phpunit)
- **GIVEN** the Dossiq dashboard (Dashboard.vue)
- **WHEN** a complaint handler views their dashboard
- **THEN** a "Mijn klachten" widget MUST show: open complaints count, overdue count, and upcoming deadlines (next 5 working days)
- **AND** clicking the widget MUST navigate to the filtered complaint list

#### Scenario: Complaint KPI cards on management dashboard
- **GIVEN** a coordinator or manager views the dashboard
- **THEN** complaint KPI cards MUST show: total complaints this month, average resolution time, Awb compliance rate (% resolved within deadline), and disposition breakdown (gegrond/ongegrond pie chart)

### Requirement: The complaint patterns sit on the process analysis page

The frequency analysis SHALL be drawn at the foot of the process analysis page, as board DqProcessAnalysis draws "Klachten: terugkerende patronen": the last full quarter against the one before, four figures against their targets, the system report with its pdf export, complaints per category (a rise above 50 % flagged), per department, per channel and per month, and the average handling time per category. It SHALL be drawn only for the roles of that page. It SHALL NOT carry the per-employee threshold alert, which goes only to the hr coordinator and the department head.

The patterns SHALL be read from the cases of the shipped complaint case type (`klacht-behandeling`, REQ-CMP-CT-01), not from the legacy complaint records the upgrade carries into cases: a case is received on its start date, its category and department are its case properties `klachtCategorie` and `afdeling`, its channel is its intake channel, it is handled once it has an end date, it is handled within the term when that end date falls on or before its deadline (else 42 days after receipt), and it is upheld when the latest finding recorded on it is `upheld` or `partly-upheld`.

#### Scenario: A manager reads the quarter's complaint patterns
@e2e exclude covered by tests/Unit/Service/Complaint/ComplaintPatternsTest.php::testFiguresCountTheQuarterAgainstTheOneBefore and tests/Unit/Service/Complaint/ComplaintPatternsTest.php::testTheAnswerCarriesNoEmployee (phpunit)
- **GIVEN** complaints in the last two quarters
- **WHEN** a manager opens the process analysis page
- **THEN** the complaint cards show the quarter's figures, the system report and the breakdowns
- **AND** no card names an employee

### Requirement: A complaint is a case of the shipped complaint case type (REQ-CMP-CT-01)

Dossiq SHALL ship, in its register, the case type "Klacht behandeling" (`klacht-behandeling`) with the steps of board DqComplaints as statuses (Ontvangen, Bevestigd, Hoorgesprek, Oordeel, Antwoordbrief, Afgehandeld), the roles Klager, Betrokken medewerker and Klachtencoördinator, the results gegrond, deels gegrond, ongegrond, niet-ontvankelijk and ingetrokken, the hearing as a declared session (`sessions[]`, key `hoorgesprek`, waivable under Awb 9:10 lid 2) and the term of Awb 9:11 (6 weeks from receipt, 10 weeks when a complaints committee advises, one extension of at most 4 weeks). Registering, handling, hearing and deciding a complaint SHALL use the generic case, session, term and result capabilities; no class or route SHALL be named after complaints.

#### Scenario: A complaint starts as a case with its term

- **GIVEN** the package `klachtbehandeling` is installed
- **WHEN** a handler starts a case of type "Klacht" with receipt date 1 March
- **THEN** the case SHALL carry a decision term ending 12 April
- **AND** the complaint list (board DqComplaints) SHALL show it
- @e2e tests/e2e/complaint-case-type.spec.ts

#### Scenario: The hearing is a session on the case

- **GIVEN** a complaint case in status "in behandeling"
- **WHEN** the handler plans the hearing with the complainant and the employee concerned
- **THEN** a session with those parties SHALL be linked to the case and appear in its history
- @e2e tests/e2e/complaint-case-type.spec.ts

### Requirement: Existing complaint records move onto cases once (REQ-CMP-CT-02)

The upgrade SHALL carry every stored `complaint` object into a case of type "Klacht behandeling" through the case type's `recordImports` declaration (run by the generic repair step `RunUpgradeRecordImports`), keeping its receipt date, subject, complainant, handler, intake channel, department and the employee it concerns (`betrokkenMedewerker`), term end and outcome, the record's id in `externalReference` and its complaint number as a former reference, and a second run SHALL create nothing.

#### Scenario: The carry-over is idempotent

- **GIVEN** three stored `complaint` objects
- **WHEN** the repair step runs twice
- **THEN** three complaint cases SHALL exist, each naming its source in `externalReference`
- @e2e exclude a repair step on upgrade has no browser surface; asserted in PHPUnit

### Requirement: A case type can pick a second statutory term (REQ-CMP-CT-03)

A case type SHALL be able to name, in `statutoryTermDefinition`, a second statutory term definition of its own, and a new case of that type SHALL get that term instead of the default one, unless an organisation, service or priority definition matches first. A definition marked `pickedByCaseType` SHALL never be a case type's default term. dossiq SHALL ship `td-klacht-behandeling-commissie` for `klacht-behandeling` (Awb 9:11 lid 1, ten weeks when a complaints committee advises, one extension of at most four weeks); `klacht-behandeling` SHALL ship with no pick, so its default stays six weeks.

#### Scenario: A body with a complaints committee gets ten weeks
@e2e exclude covered by tests/Unit/Service/Term/ComplaintStatutoryTermTest.php::testThePickedCommitteeTermEndsTenWeeksLater (phpunit)

- **GIVEN** `klacht-behandeling` with `statutoryTermDefinition` set to `td-klacht-behandeling-commissie`
- **WHEN** a complaint received on 1 March becomes a case
- **THEN** its statutory term SHALL end on 10 May, resolved from the case type's pick

#### Scenario: Without a pick the default six weeks stays
@e2e exclude covered by tests/Unit/Service/Term/ComplaintStatutoryTermTest.php::testWithoutAPickTheSixWeekDefaultStays (phpunit)

- **GIVEN** `klacht-behandeling` with no `statutoryTermDefinition`
- **WHEN** a complaint received on 1 March becomes a case
- **THEN** its statutory term SHALL end on 12 April

### Requirement: A complaint step has its own what-now card (REQ-CMP-CT-04)

Each status of the shipped complaint case type MUST name its own `stage` (`ontvangen`, `bevestigd`,
`hoorgesprek`, `oordeel`, `antwoordbrief`, `afgehandeld`), the case MUST carry the stage of the status
it sits in as the materialised, read-only `statusStage`, and the complaint case type's `nextStep` MUST
key its cards on it (`field: statusStage`) with one card per step. Hoorgesprek and Oordeel share the
role `in-progress`, and a card keyed on the role stood for both. The buttons keep keying on the role.
Existing cases get `statusStage` from the repair step `BackfillCaseStatusStage`.

#### Scenario: The hearing's card reads as the board
@e2e exclude covered by tests/Unit/Settings/ComplaintStepsHaveTheirOwnNextStepTest.php::testTheHearingReadsAsTheBoard (phpunit)
- **GIVEN** a complaint in Hoorgesprek whose acknowledgement of receipt went out
- **WHEN** the handler opens it
- **THEN** the card reads "Wat nu? Stap 3: hoorgesprek" with "Ontvangstbevestiging verstuurd" ticked, "Hoorgesprek gepland" and "Leg het verslag van het hoorgesprek vast", and "Daarna: naar stap 4, oordeel"

#### Scenario: The verdict has a card of its own
@e2e exclude covered by tests/Unit/Settings/ComplaintStepsHaveTheirOwnNextStepTest.php::testTheVerdictReadsItsOwnCard + ::testEveryStepHasACardOfItsOwn (phpunit)
- **GIVEN** a complaint moved on to Oordeel
- **WHEN** the handler opens it
- **THEN** the card reads "Wat nu? Stap 4: oordeel" and "Daarna: naar stap 5, antwoordbrief", not the hearing's card

### Requirement: A session marks its case (REQ-CMP-CT-05)

Planning a session on a case MUST write when it takes place on the case (`sessionPlannedFor`), and
recording its minutes MUST write when they were recorded (`sessionMinutesAt`), so the case's "What now?"
checklist can tick "Hoorgesprek gepland" and "Leg het verslag van het hoorgesprek vast" (board
DqComplaints). A mark that cannot be written MUST be logged and MUST NOT undo or refuse the session act.

#### Scenario: The hearing's checklist follows the session
- **GIVEN** a complaint in Hoorgesprek whose acknowledgement went out
- **WHEN** the handler plans the hearing, and later records its minutes
- **THEN** "Hoorgesprek gepland" ticks after the first, and "Leg het verslag van het hoorgesprek vast" after the second

### Requirement: The handler records a session's minutes from the case (REQ-CMP-CT-06)

A case with a planned session MUST offer "Record minutes" (board DqComplaints, "Verslag vastleggen"), which
offers the case's sessions without minutes, the latest first, and posts what the handler wrote to
`POST /api/cases/{caseId}/sessions/{sessionId}/minutes`. The server MUST refuse a caller who may not change
the case (403) and a session the case does not hold (404) before anything is written, MUST answer minutes
the session's rules refuse with the rule's sentence (400), and on success MUST close the session as held
and mark the case (`sessionMinutesAt`, REQ-CMP-CT-05).

#### Scenario: The hearing's minutes tick the last item
- **GIVEN** a complaint in Hoorgesprek with its hearing planned
- **WHEN** the handler records the minutes from the case
- **THEN** the session is held, and "Leg het verslag van het hoorgesprek vast" ticks on the case's card

### Requirement: A case escalates to a case of another type and goes on (REQ-CMP-CT-07)

A case whose type lists `side-related-cases` in `sideCards` (the complaint type; board DqComplaints
"Gerelateerd") MUST list its related cases with number, case type and status, and offer "Escalate to a case".
`POST /api/cases/{caseId}/related-case` MUST start a case of the chosen type at its initial status, carrying
only the source's description, link it on both cases as `vervolg`, and leave the source's status alone.

#### Scenario: A complaint is escalated to an internal investigation
- **GIVEN** a complaint in Hoorgesprek
- **WHEN** the handler escalates it to a case of the type "Intern onderzoek"
- **THEN** a new Intern onderzoek case is open, linked to the complaint
- **AND** the complaint's Gerelateerd card lists it, and the complaint is still in Hoorgesprek

#### Scenario: Only a handler who may change the case escalates it
@e2e exclude covered by tests/Unit/Controller/CaseRelationStartTest.php::testOnlyACallerWhoMayChangeTheCaseEscalatesIt (phpunit)
- **GIVEN** a user who may read the complaint but not change it
- **WHEN** they post an escalation
- **THEN** the answer is 403 and no case is written

#### Scenario: An unknown case type is refused
@e2e exclude covered by tests/Unit/Controller/CaseRelationStartTest.php::testAnUnknownCaseTypeIsNotFound (phpunit)
- **WHEN** the escalation names a case type that does not resolve
- **THEN** the answer is 404 with code `case_type_not_found` and no case is written

#### Scenario: A refused link leaves the new case standing
@e2e exclude covered by tests/Unit/Service/RelatedCaseStarterTest.php::testARefusedLinkLeavesTheCaseStanding (phpunit)
- **WHEN** the new case is written but the link is refused
- **THEN** the answer carries the new case with `linked: false`

### Requirement: A case shows the terms of its case type's other open cases at risk (REQ-CMP-CT-08)

A case whose type lists `case-type-terms-at-risk` in `overviewCards` (the complaint type; board DqComplaints
"Dreigend verlopen en verlopen") MUST show, under its overview, the open cases of the same case type whose term
ends within a week (About to expire) and those whose term has passed (Expired), each with its number, title and
term date, the nearest term first.

#### Scenario: The handler sees the complaints about to expire and expired
- **GIVEN** open complaints whose terms end in two days, in six days and in twenty days, and two whose terms passed
- **WHEN** the handler opens any complaint
- **THEN** About to expire lists the first two and Expired the last two, and the complaint due in twenty days is in neither

### Requirement: The related cases are headed by the facts the case type declares (REQ-CMP-CT-09)

A case type MAY declare `relatedFacts`, the lines its cases' Related card draws above the related cases
(board DqComplaints "Gerelateerd": "Melding 2026-1187, waar de klacht over gaat", "3 eerdere klachten dit jaar over
dezelfde afdeling"). `GET /api/cases/{caseId}/related-facts` MUST answer them as `{ title, meta }` rows, guarded by
read access to the case: a `{ field, note }` fact writes the case's own value of that field with the note under it; a
`{ countSameField, text: { one, other } }` fact counts the OTHER cases of the same type, started this calendar year
and readable by the caller, holding the same value of that field. A fact the case gives nothing to say (no value, a
count of zero) MUST write no line, and a type that declares none MUST draw nothing above its related cases.

#### Scenario: The handler reads what the complaint is about and how often its department drew complaints
@e2e exclude covered by tests/Unit/Service/CaseRelatedFactsTest.php::testTheSubjectIsTheFieldWithItsNote and tests/Unit/Service/CaseRelatedFactsTest.php::testCountsThisYearsOtherCasesWithTheSameValue (phpunit)
- **GIVEN** a complaint about Melding 2026-1187 against Beheer openbare ruimte, three other complaints against that
  department this year, one against Vergunningen and one against Beheer openbare ruimte last year
- **WHEN** the handler opens the complaint
- **THEN** Gerelateerd reads "Melding 2026-1187, waar de klacht over gaat" and "3 eerdere klachten dit jaar over dezelfde afdeling" above the related cases

#### Scenario: Nothing to count writes no line
@e2e exclude covered by tests/Unit/Service/CaseRelatedFactsTest.php::testOneIsSingularAndNoneWritesNothing and ::testAMissingFieldWritesNothing (phpunit): a case with no other case holding the same value writes no count line, and a case without the field writes none
- **GIVEN** the only complaint against Vergunningen this year
- **WHEN** the handler opens it
- **THEN** Gerelateerd reads the subject line and no count line

### Requirement: The acknowledgement row names the acknowledgement's own term (REQ-CMP-CT-10)

A case type MAY declare `acknowledgementTerm`, an ISO 8601 duration within which a case of its type acknowledges
receipt (the complaint type: P3D). The case MUST carry it as `acknowledgementTerm`, materialised from its type, and
the complaint's Termijn card MUST lead its acknowledgement row with it (board DqComplaints: "Binnen 3 dagen, verstuurd
14 okt per e-mail"). A type without one keeps the row as it was.

#### Scenario: The acknowledgement went out by e-mail
@e2e exclude covered in part by tests/vitest/complaintSideColumnBoard.spec.js::'writes the term rows of a complaint under the countdown, on a complaint only' (vitest): the Ontvangstbevestiging row of the complaint type leads with its own term and has an e-mail variant ("sent <date> by e-mail"). Not tested: the rendered text for a real case, such as the Dutch "verstuurd 2 dec per e-mail"
- **GIVEN** a complaint whose acknowledgement went out by e-mail on 2 December
- **WHEN** the handler opens it
- **THEN** the Termijn card's Ontvangstbevestiging reads "Binnen 3 dagen, verstuurd 2 dec per e-mail"

#### Scenario: The acknowledgement has not gone out yet
@e2e exclude covered in part by tests/vitest/complaintSideColumnBoard.spec.js::'writes the term rows of a complaint under the countdown, on a complaint only' (vitest): the row's fallback reads "Within <term>, not sent yet" when nothing was sent. Not tested: the rendered Dutch text "Binnen 3 dagen, nog niet verstuurd"
- **GIVEN** a complaint just received
- **WHEN** the handler opens it
- **THEN** the row reads "Binnen 3 dagen, nog niet verstuurd"

### Requirement: A case whose term runs out is escalated to the role its type names (REQ-CMP-CT-11)

A case type MAY declare `overdueEscalation: { genericRole }`. On the term rung where a case's term runs out, the
Nextcloud users holding a role of that generic kind on the case MUST be notified, once, and the case MUST record
`overdueEscalatedAt`, `overdueEscalatedTo` and `overdueEscalatedRole`. The complaint type escalates to its `coordinator`. Under Verlopen the
case type's escalated expired cases MUST read as a notice naming the role (board DqComplaints: "Escalatie naar
de klachtencoördinator").

#### Scenario: The coordinator hears of a complaint past its term
@e2e exclude covered by tests/Unit/Service/Term/TermRoleNoticeTest.php::testTheCoordinatorIsToldWhenTheTermRunsOut and tests/Unit/Service/Term/TermRoleNoticeTest.php::testNothingHappensBeforeTheTermRunsOutOrTwice and tests/Unit/Service/Term/TermRoleNoticeTest.php::testTheComplaintTypeEscalatesToItsCoordinator (phpunit)
- **GIVEN** a complaint with Joris Vink as Klachtencoördinator, whose term ran out
- **WHEN** the term rung for the end of the term fires
- **THEN** Joris Vink gets the notification that the case's term ran out, and the case records when, to whom and
  under which role (Klachtencoördinator)
- **AND** a second firing tells nobody

#### Scenario: The handler sees which expired complaints were escalated
@e2e exclude covered in part by tests/vitest/complaintSideColumnBoard.spec.js::'lists the open cases of its own type about to expire and expired, under the overview' (vitest): the Verlopen section filters the escalated expired cases of the type and its notice has a candidate that names the role and one that does not. Not tested: the rendered notice text for two real cases
- **GIVEN** two expired complaints of which one was escalated on 3 December
- **WHEN** the handler opens any complaint
- **THEN** Verlopen lists both, and the notice under it reads "Escalatie. <number>: naar de Klachtencoördinator, gemeld op 3 dec; de zaak blijft bovenaan tot hij is afgehandeld." for the escalated one only
- **AND** a case escalated under a role type without a name reads "Escalatie. <number>: gemeld op 3 dec; ..."

### Requirement: The sent acknowledgement is a document of the case (REQ-CMP-CT-12)

When an acknowledgement of receipt goes out, the app MUST file it on the case as it went out (its rendered subject and
body, as a text document with provenance `sent-notice`) and the duty MUST name that document as
`acknowledgementDuty.documentId`. The complaint's acknowledgement row then ends with "the letter is in Documents"
(board DqComplaints: "Binnen 3 dagen, verstuurd 14 okt per e-mail; de brief staat in Documenten"). A letter that cannot
be filed leaves the duty met, because it went out. Text until Filinq renders letters, then a PDF through Filinq
(Ruben, 3 Dec 2026).

#### Scenario: The acknowledgement went out and is filed
@e2e exclude covered in part by tests/Unit/Service/Notification/AcknowledgementLetterFilingTest.php::testTheLetterIsFiledWithItsProvenance and ::testWithoutASubjectTheNameIsOntvangstbevestiging (phpunit) and tests/vitest/complaintSideColumnBoard.spec.js::'writes the term rows of a complaint under the countdown, on a complaint only' (vitest): the letter is filed as a text document with provenance `sent-notice`, and the row's filed variant ends with "the letter is in Documents". Not tested: that the duty names the filed document as `acknowledgementDuty.documentId` after a real send, or the rendered Dutch row
- **GIVEN** a complaint whose acknowledgement went out by e-mail on 3 December
- **WHEN** the handler opens it
- **THEN** its Documents hold "Ontvangstbevestiging zaak <number>" with the text that went out
- **AND** the Termijn card's Ontvangstbevestiging reads "Binnen 3 dagen, verstuurd 3 dec per e-mail; de brief staat in Documenten"

#### Scenario: The letter could not be filed
@e2e exclude covered by tests/Unit/Service/AcknowledgementDutyTest.php::testALetterThatCannotBeFiledLeavesTheDutyMet (phpunit)
- **GIVEN** an acknowledgement that went out while the case folder could not be written
- **WHEN** the duty is recorded
- **THEN** it reads met, names no document, and the row reads as before
