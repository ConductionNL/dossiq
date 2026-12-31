---
status: partial
status-note: |
  Downgraded from `done` on 2026-07-16 (procest#229). The prior note read
  "capability code confirmed present on development" — but code being present is
  not the same as the feature running, and REQ-SUB-007 and REQ-SUB-008 do not
  run. Their capability methods had ZERO callers, so no user or API path could
  reach them; on Ruben's decision of 8 Dec 2026 (dossiq#1300) those orphans were
  deleted rather than wired, until a grant pilot asks for the feature:

  - REQ-SUB-007 (bewijsstukken): PARTIALLY CLOSED on 2026-08-05. The
    immutability half now runs: `BewijsstukService::assertMutable()` is invoked
    from `BewijsstukImmutabilityListener`, which subscribes to OpenRegister's
    PRE-persist `ObjectUpdatingEvent`/`ObjectDeletingEvent` and stops the save,
    so a bewijsstuk linked to a vaststelling can no longer be edited or deleted
    through the generic object write path the frontend uses (ADR-022). The rest
    of the requirement is STILL not running: no hash is verified on read (the
    uncalled `::verifyHash()` was removed), and there is no bewijsstuk route, no
    nightly archief-trigger and no Docudesk PDF/A handover.
  - REQ-SUB-008 (staatssteun): no de-minimis gate runs on assessment (the
    uncalled `StaatssteunClassifier::requiresStaatssteunGrondslag()` was
    removed), and no AGVV/TAM melding is emitted.
  - Related: there is no voorschot-release engine (the uncalled
    `GrantService::isVoorschotReleasable()` was removed), and
    `TussenrapportageService::approveReport()` only sets a status, so an
    approved report releases nothing. The BRK and WOZ adapters' uncalled
    `isDormant()` went the same way; a lookup result still says `dormant`.

  The remaining REQ-SUB requirements are implemented and reachable. Completing
  007/008 is tracked feature work, not a bug fix: it needs a product decision on
  the archival/Docudesk and TAM-register integrations. Tracked in procest#229.
  This spec must NOT be marked `done` again until those paths execute.
---
# subsidieverlening-keten Specification

## Purpose
Provides the end-to-end subsidy grant chain: multi-year beschikkingen with conditional voorschot schedules, AWB deadline (termijn) binding per lifecycle phase, verplichtingen tracking with evidence linking, interim reports (tussenrapportage) as typed sub-cases, and final settlement (vaststelling) with automatic terugvordering on overpayment. It also covers the open-data subsidieregister feed, bewijsstukken management with retention and archival handover, cofinanciering and EU state-aid checks, amendment (wijzigingsbeschikking) workflows, and management reporting.

## Requirements

### Requirement: REQ-SUB-001 Multi-year beschikking with voorschot-schema

The system SHALL support grant decisions spanning multiple years with a structured schedule of advance disbursements.

#### Scenario: Voorschot-schema definition and validation
@e2e exclude covered by tests/Unit/Service/Grant/GrantDecisionServiceTest.php::testDraftRejectsMismatchedVoorschot and ::testDraftAcceptsReconcilingVoorschot, and tests/Unit/Service/Grant/GrantServiceTest.php::testVoorschotReconciliation (phpunit: a schedule whose sum differs from the granted amount is refused, a matching one passes; storing the array on the saved record is not asserted here)
- GIVEN a beschikking being drafted with looptijd 2026-01-01 to 2028-12-31 and verleend_bedrag €450.000
- WHEN the behandelaar adds a voorschot-schema of three €120.000 yearly advances plus a €90.000 nabetaling op vaststelling
- THEN the system MUST validate that the total scheduled disbursements equal the verleend_bedrag and reject the beschikking if the sum does not match
- AND when valid and saved, the system MUST record each voorschot with planned date, amount, and condition in the `voorschot_schema` JSON array

#### Scenario: Conditional disbursement triggering
@e2e exclude covered by tests/Unit/Service/Money/PaymentScheduleRaiserTest.php::testSkipsInstalmentsThatAreNotDueRaisedEmptyOrConditional and ::testAMetConditionLetsTheInstalmentBeRaisedWithItsPosition (phpunit)

- GIVEN a beschikking verleend with a voorschot scheduled for 2027-01-15 conditional on Q4-2026 tussenrapportage approval
- WHEN the scheduled date arrives but the condition is not yet met
- THEN the daily payment run MUST NOT raise the instalment with finance
- AND when the condition is met, the run MUST raise it with the finance payload and save the payable id on the instalment

#### Scenario: Financial back-office integration
- GIVEN a voorschot approved for disbursement
- WHEN the system signals the financial back-office via OpenConnector and the betalings-integration
- THEN the system MUST record the disbursement reference, expected payment date, and mark the voorschot status "in betaling" with timestamp and ERP transaction ID
- AND when the back-office confirms payment, the system MUST update the voorschot status to "betaald" and link the actual payment date

### Requirement: REQ-SUB-002 AWB termijn-binding for each phase

The system SHALL enforce Dutch administrative-law deadlines for each subsidy lifecycle phase via the shared termijnbewaking engine.

#### Scenario: Termijn-counter binding on aanvraag registration
- GIVEN a SubsidieAanvraag registered under regeling "Innovatiefonds 2026"
- WHEN the aanvraag is created with caseType "SubsidieAanvraag" and registered in OpenRegister
- THEN the system MUST create a termijn-counter (regeling-specific duur per AWB 4:13, start = registration date, deadline computed with working-day math, linked zaak, assigned behandelaar)

#### Scenario: Tussenrapportage termijn
- GIVEN a tussenrapportage created with rapportage_periode_eind = 2026-12-31
- WHEN it is marked "verwacht"
- THEN the system MUST bind a termijn-counter (regeling-defined duur or 8 weeks default, deadline = periode_eind + duur, linked to this tussenrapportage)

#### Scenario: Vaststelling termijn
- GIVEN a vaststellings-aanvraag is submitted
- WHEN the system registers it
- THEN the system MUST start a 22-week beoordelings-termijn per AWB 4:13 complex procedure (deadline = indiening + 22 weeks, linked to SubsidieVaststelling)

#### Scenario: Termijn-expiration warnings
- GIVEN a termijn approaching expiration with less than two weeks remaining
- WHEN the daily termijn-scan runs
- THEN the system MUST notify the behandelaar and teamleider with identifier, days remaining, and action required
- AND when a termijn is past expiration the nightly scan MUST flag "Termijn verstreken" and escalate to manager level

### Requirement: REQ-SUB-003 Verplichtingen-tracking and substantiation

The system SHALL track conditions attached to a grant decision and link required evidence to each condition.

#### Scenario: Verplichting definition
- GIVEN a beschikking with a verplichting "minimaal 50 deelnemers in jaar 1, te bewijzen met deelnemerslijst"
- WHEN the beschikking is created
- THEN the system MUST register the verplichting with beschrijving, initial status "open", bewijsstukken_vereist, deadline, and a verplichting_id UUID

#### Scenario: Evidence linking to verplichting
- GIVEN a subsidie-ontvanger submits a tussenrapportage with a deelnemerslijst attached
- WHEN the tussenrapportage is marked "ingediend"
- THEN the system MUST surface the matching verplichting and its required bewijsstukken in the TussenrapportageDetail view with the status of each linked bewijsstuk

#### Scenario: Verplichting status on vaststelling
- GIVEN a verplichting remains "niet-voldaan" at final settlement
- WHEN the vaststellings-beslissing is prepared
- THEN the system MUST flag it as a korting-grond on the definitive subsidiebedrag and MUST require the behandelaar to either lower het vastgesteld_bedrag proportionally or grant a waiver with motivation recorded in the audit trail

### Requirement: REQ-SUB-004 Tussenrapportage as typed sub-zaak

The system SHALL model interim reports as independent case objects with their own lifecycle, assessment workflow, and deadline.

#### Scenario: Automatic tussenrapportage creation
@e2e exclude covered by tests/Unit/Service/Grant/TussenrapportageServiceTest.php::testPeriodsJaarlijks and ::testPeriodsNoneForMilestoneOrGeen (phpunit: the reporting periods follow the regeling schedule; the job that creates the Tussenrapportage-zaak at the year change is not tested here)
- GIVEN a beschikking with tussenrapportage-frequentie "jaarlijks per kalenderjaar"
- WHEN the year change passes (or a milestone date is reached)
- THEN the system MUST create a Tussenrapportage-zaak with status "verwacht", periode dates from the regeling schedule, link to SubsidieUitvoering, and a bound termijn-counter

#### Scenario: Tussenrapportage submission and assessment
@e2e exclude covered by tests/Unit/Service/Grant/TussenrapportageAssessmentGoldenTest.php::testAnApprovalIsWritten and tests/Unit/Service/Grant/InterimReportStepsTest.php::testAssessingWritesTheAssessment (phpunit: the approval and the assessor are recorded; the VoorschotReadyEvent and the applicant notification are not asserted)
- GIVEN a tussenrapportage ingediend by the subsidie-ontvanger
- WHEN de behandelaar approves it (status "goedgekeurd")
- THEN the system MUST advance SubsidieUitvoering status, trigger conditional voorschotten (emit `VoorschotReadyEvent`), notify the applicant, and record beoordelaar and date

#### Scenario: Partial approval and corrections
@e2e exclude covered by tests/Unit/Service/Grant/TussenrapportageAssessmentGoldenTest.php::testAPartialApprovalNeedsACorrectionRequest and ::testAPartialApprovalIsWritten (phpunit: a partial approval needs a correction request and is written; resubmission and its audit trail are not asserted)
- GIVEN a tussenrapportage with some items approved and some requiring rework
- WHEN de behandelaar marks status "gedeeltelijk_goedgekeurd" requesting rework
- THEN the system MUST keep that status, notify the applicant with required corrections, allow resubmission (reverting to "ingediend"), and track resubmissions in the audit trail

### Requirement: REQ-SUB-005 Vaststelling with optional terugvordering

The system SHALL finalize the grant with an actual-cost review and automatically create a clawback case when overpayment occurred.

#### Scenario: Settlement calculation
@e2e exclude covered by tests/Unit/Service/Grant/VaststellingFinalizeTest.php::testAnOverpaymentOpensAClawback (phpunit: finalizing a vaststelling with an overpayment records the determined amount, sets recoveryTrigger and opens a clawback for the difference; the scenario's OverpaymentDetectedEvent is not emitted anywhere in lib/, so that part has no test)
- GIVEN a beschikking verleend €450.000, three voorschotten of €120.000 paid (€360.000), and a vaststellings-beoordeling of €330.000
- WHEN the vaststellingsbeschikking is issued
- THEN the system MUST record werkelijke_kosten_totaal €330.000, calculate overpayment €30.000, set trigger_terugvordering = true, and emit `OverpaymentDetectedEvent`

#### Scenario: Automatic terugvordering case creation
@e2e exclude covered by tests/Unit/Service/Grant/TerugvorderingPersistenceTest.php::testCreateClawbackCaseStoresADraft and tests/Unit/Service/Grant/TerugvorderingImposeTest.php::testImposingADraftApprovesItAndRestartsItsTerms (phpunit: the clawback is stored as a draft and a manager imposing it moves it on with fresh terms)
- GIVEN trigger_terugvordering = true after the vaststellingsbeschikking is finalized
- WHEN the automatic terugvordering workflow executes
- THEN the system MUST create a Terugvordering-zaak (bedrag €30.000, grondslag AWB 4:57, status "opgelegd", bezwaartermijn 6 weeks, betaaltermijn 4 weeks, linked to SubsidieUitvoering)
- AND when a manager approves or amends it, the system MUST record the approval and allow it to proceed to "opgelegd"

#### Scenario: Terugvordering inning and rente
@e2e exclude covered by tests/Unit/Service/Grant/TerugvorderingServiceTest.php::testInvorderingsrenteOneYear and ::testPaymentStatusMachine (phpunit: the statutory interest and the payment status are computed; the reminder and the escalation to a bailiff through OpenConnector are not tested here)
- GIVEN a terugvordering remains unpaid after bezwaartermijn and betaaltermijn pass
- WHEN the invorderingstermijn expires
- THEN the system MUST calculate invorderingsrente per AWB 4:97, record bedrag + rente, send a payment-plus-rente reminder, and escalate to deurwaarder via OpenConnector if still unpaid

### Requirement: REQ-SUB-006 Subsidieregister publication feed

The system SHALL expose all awarded and settled grants in a structured, machine-readable feed per Dutch open-data requirements.

#### Scenario: Beschikking publication
@e2e exclude covered by tests/Unit/Service/Grant/BeschikkingPublishTest.php::testASignedBeschikkingIsPublished (phpunit)
- GIVEN a beschikking is onherroepelijk (bezwaartermijn expired without bezwaar, or bezwaar rejected)
- WHEN the daily register-publication job runs
- THEN the system MUST include the subsidie with regeling, anonymized ontvanger per AVG, bedrag, looptijd (ISO 8601), doel, dates, and status "verleend"

#### Scenario: Vaststelling status update
- GIVEN a vaststellingsbeschikking is finalized and published
- WHEN the register-publication job runs
- THEN the system MUST update the record from "verleend" to "vastgesteld" with vastgesteld_bedrag, settlement date, and any publicly visible remarks

#### Scenario: Feed format and delivery
@e2e exclude covered by tests/Unit/Service/Grant/GrantRegisterExporterTest.php::testFeedEntryMapping and ::testPaginatedFeed (phpunit: the feed entries and their paging; delivery over HTTP is not tested here)
- GIVEN an administrator configures the subsidieregister feed endpoint
- WHEN `GET /api/subsidies/register/export` is called with optional filters
- THEN the system MUST return a JSON array matching the VNG subsidieregister schema (`@context`, `@type`, `items[]`, `totalItems`, `dateModified`, pagination)
- AND the data MUST be consumable as standard JSON and support linked-data integration

### Requirement: REQ-SUB-007 Bewijsstukken-management with bewaartermijn

The system SHALL manage evidence documents with type-specific validation, retention-period tracking, and automatic archival handover.

#### Scenario: Document type detection and retention assignment
- GIVEN a Bewijsstuk uploaded with a tussenrapportage
- WHEN the document is ingested
- THEN the system MUST detect bewijsstuk_type (or allow whitelist selection), retrieve bewaartermijn from regeling config, calculate bewaartermijn_einde, set archief_status "actief", and record bestand_hash_sha256

#### Scenario: Archival handover to Docudesk
- GIVEN a subsidie-zaak is afgerond and the bewaartermijn for all bewijsstukken is reached
- WHEN the nightly archief-trigger runs
- THEN the system MUST bundle all bewijsstukken with metadata, convert to PDF/A via Docudesk, transfer to the Docudesk archief-handover with retention code, and mark archief_status "gearchiveerd"

#### Scenario: Document integrity and provenance
- GIVEN a Bewijsstuk stored in Nextcloud Files
- WHEN the document is linked to the subsidie
- THEN the system MUST record file properties, verify the SHA-256 hash on every read, lock the document once linked to vaststelling, and audit all access for BIO compliance

### Requirement: REQ-SUB-008 Cofinanciering and EU staatssteun checks

The system SHALL support grants with co-financing and ensure compliance with EU state-aid rules (de-minimis, AGVV, DAEB).

#### Scenario: De-minimis threshold checking
@e2e exclude covered by tests/Unit/Service/Grant/StaatssteunClassifierTest.php::testDeMinimisCeiling and ::testHeadroom (phpunit)
- GIVEN an aanvraag above the de-minimis threshold (€300.000 per three years per onderneming) per Verordening 1407/2013
- WHEN de behandelaar assesses the aanvraag
- THEN the system MUST require a staatssteun-rechtsgrond field, call `StatesteunClassifier.checkDeMinimis(...)`, flag AGVV/notification if cumulative exceeds the threshold, and display a warning

#### Scenario: AGVV classification and TAM-melding
@e2e exclude covered by tests/Unit/Service/Grant/StaatssteunClassifierTest.php::testClassificationTree and ::testTamMelding (phpunit)
- GIVEN a beschikking under AGVV (Verordening 651/2014) with an eligible artikel
- WHEN the beschikking is published
- THEN the system MUST call `StatesteunClassifier.classifyAGVV(...)`, generate an AGVV-melding per the TAM register, emit `AgvvMeldingReadyEvent` to OpenConnector, and record the TAM reference
- AND when the ministry confirms receipt, the system MUST mark the beschikking "EU_reporting_complete"

#### Scenario: Cofinanciering validation
@e2e exclude covered by tests/Unit/Service/Grant/CofinancieringValidatorTest.php::testReconciliation and ::testValidateResult (phpunit)
- GIVEN a beschikking with co-financing from multiple parties
- WHEN the beschikking is created
- THEN the system MUST validate that the sum of cofinanciering + gemeente subsidie equals 100% (or documented partial funding), each party has identity and bedrag, and EU regulations are compatible
- AND when validation fails the error MUST specify "Cofinanciering sum (€X) does not equal project total (€Y); please reconcile"

### Requirement: REQ-SUB-009 Wijzigingsbeschikking workflow

The system SHALL support amendments to existing grant decisions with audit-trail linking.

#### Scenario: Wijziging request and basis selection
- GIVEN a subsidie-ontvanger requests a project-period extension
- WHEN de behandelaar initiates a wijzigingsbeschikking
- THEN the system MUST retrieve the original beschikking, create a new SubsidieBeschikking with beschikkingtype "wijzigingsbeschikking", set trekt_in_besluit to the original UUID, deep-copy fields, and display a diff view

#### Scenario: Amendment change tracking
- GIVEN de behandelaar edits looptijd_eind from 2026-12-31 to 2027-12-31
- WHEN the wijziging is saved
- THEN the system MUST record original value, new value, a required wijzigingsreden, and behandelaar/timestamp

#### Scenario: Publication and effect
- GIVEN a wijzigingsbeschikking is onherroepelijk
- WHEN it takes legal effect
- THEN the system MUST update SubsidieUitvoering to the new conditions, recalculate affected termijn-counters and voorschot disbursements, notify the grantee, and record the wijziging in the feed with a `previousDecisionId` reference

### Requirement: REQ-SUB-010 Reporting and dashboards

The system SHALL provide standard management and accountability reports exported in CSV and PDF formats.

#### Scenario: Quarterly financial report
- GIVEN the end of a quarter approaches
- WHEN the financial controller requests `GET /api/subsidies/reports/quarterly?quarter=Q1&year=2026`
- THEN the system MUST return a PDF with totaal verleend per regeling per year, totaal uitgekeerd, totaal vastgesteld, openstaande voorschotten, lopende terugvorderingen, overdue verplichtingen, and KPIs

#### Scenario: Audit sampling and dossier export
- GIVEN an accountant performs a sample check
- WHEN they select a sample of 30 dossiers
- THEN the system MUST, via `POST /api/subsidies/reports/audit-export`, deliver a ZIP containing per-dossier beschikking.pdf, bewijsstukken/, audit_trail.csv, metadata.json, plus a manifest.csv and report_metadata.json

### Requirement: REQ-SUB-011 The subsidie case type ships as an on-request package

The app SHALL ship the generic subsidie case type as the case definition package `subsidie`, `install: on-request`, holding the case type with category "Subsidies", its statuses, roles and published flow, and the property definition `beschiktBedrag` that the flow's beschikking transition requires. Installing it twice SHALL write nothing the second time.

#### Scenario: An administrator installs the subsidie package
@e2e tests/e2e/packages/subsidie.spec.ts

- **GIVEN** an administrator on an instance without the subsidie package
- **WHEN** they post to `/api/packages/subsidie/install`
- **THEN** the response SHALL be 200 with status `installed` or `current`
- **AND** exactly one case type with identifier `subsidie` SHALL exist, showing its flow "Subsidie Standaard Workflow"
- **AND** a second post SHALL answer status `current`

#### Scenario: A beschikking needs the beschikt bedrag
@e2e exclude no user interface of its own; the guard sweep in tests/Unit/Settings proves every requiredField guard names a declared property

- **GIVEN** a subsidie case in status "In behandeling" without `beschiktBedrag`
- **WHEN** a handler moves it to "Beschikt"
- **THEN** the transition SHALL be refused naming `beschiktBedrag`

### Requirement: Only a handler of the case signs, publishes, approves and settles (REQ-SUB-012)
Signing or publishing a subsidiebeschikking, approving an interim report and finalising a vaststelling MUST be refused with 403 unless the caller may handle the case the aanvraag belongs to: its assignee, or a holder of a role the case type's rights grant handling. OpenRegister answers that question from the case schema's authorization (the case type's rights rows are projected onto it). The case is found along the record's links (beschikking -> aanvraag, report or vaststelling -> uitvoering -> aanvraag, then `aanvraag.case`); a record whose case cannot be found is refused, never allowed (Ruben, 8 Dec 2026, #829).

#### Scenario: A caseworker without a handling role cannot sign
@e2e exclude an API refusal with no screen of its own; proven in tests/Unit/Controller/SubsidieControllerContractTest.php

- **GIVEN** a beschikking whose aanvraag belongs to case C
- **AND** a signed-in user who is not C's assignee and holds no role with handling rights on C's case type
- **WHEN** they POST the sign endpoint for that beschikking
- **THEN** the system answers 403 and the beschikking is not signed

#### Scenario: A record without a case is refused
@e2e exclude an API refusal with no screen of its own; proven in tests/Unit/Controller/SubsidieControllerContractTest.php

- **GIVEN** a vaststelling whose uitvoering's aanvraag has no case
- **WHEN** any signed-in user finalises it
- **THEN** the system answers 403

### Requirement: A handler runs a grant from its case page (REQ-SUB-CASE-01)

The case page of a grant case SHALL show the decision with its advance schedule, the interim reports with their assessment, the evidence and the settlement, and SHALL offer the actions to record and assess an interim report, settle the grant and start a recovery. Each action SHALL use the existing grant routes and record its outcome on the case history.

#### Scenario: Recording and assessing an interim report

- **GIVEN** a granted subsidy with an interim report due
- **WHEN** the handler records the report and assesses it as sufficient
- **THEN** the report SHALL be linked to the case with assessment "voldoende" and the history SHALL show both steps
- @e2e tests/e2e/grant-case.spec.ts

#### Scenario: Settling lower than granted starts a recovery

- **GIVEN** a grant of 50.000 euro with 40.000 euro paid in advances
- **WHEN** the handler settles it at 35.000 euro
- **THEN** a recovery of 5.000 euro SHALL be proposed on the case
- @e2e tests/e2e/grant-case.spec.ts

#### Scenario: The Verlening section says what was asked for and granted

- **GIVEN** a grant case whose application asks 27.500 euro under a scheme and whose verleningsbeschikking of 12 February grants 24.000 euro for 2026
- **WHEN** the handler opens the case's Overview
- **THEN** the Verlening section SHALL show the requester, the scheme's title, "€ 27.500 op" the day the case was received, "€ 24.000, beschikking van 12 feb 2026", the decision's kind and day, and the period, read from the application and its latest standing decision (`granting` on `GET /api/cases/{caseId}/grant-chain`) rather than from case fields nothing writes

### Requirement: Advances are a payment schedule raised with finance when due (REQ-SUB-CASE-02)

A decision SHALL be able to carry a payment schedule (date and amount per instalment), and each instalment SHALL be raised with the finance app as a payable on its date, once.

#### Scenario: An instalment is raised once on its date

- **GIVEN** a decision with instalments on 1 January and 1 July
- **WHEN** the schedule job runs on 1 January twice
- **THEN** one payable for the January instalment SHALL be raised
- @e2e exclude covered by tests/Unit/BackgroundJob/RaiseDuePaymentsTest.php::testAnInstalmentIsRaisedOnceOnItsDate (two runs on 1 January raise one payable for January and leave July open) (phpunit); a scheduled job has no browser surface
