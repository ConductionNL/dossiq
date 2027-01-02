---
retrofit: true
status: done
note: Implemented and archived 2026-06-13 (change consultation-management). Schemas (consultation/advisoryBody/adviceResponse), ConsultationService + AdvisoryBodyService, ConsultationController (incl. public token route), Vue dialogs/panel/dashboard/settings tabs, n8n workflows, and i18n shipped. CN-08 (dedicated IEventDispatcher notification service) and CN-12 (live double-import idempotency check) deferred ([~]); timeline events currently surface via n8n + the ActivityTimeline component.
---

# Consultation Management Specification

## Purpose


Provide first-class lifecycle management for inter-departmental consultations (adviesaanvragen) — separate entities linked to a parent zaak, with their own create/list/status-transition/advice-submission/overdue-detection surface — so that a casehandler can request structured advice from another department, the advising department can respond with one of four codified outcomes, and the system can highlight requests that have passed their deadline.

## Requirements

### REQ-001: Consultation REST endpoints (index, create, updateStatus, submitResponse, overdue)

The system SHALL expose five `@NoAdminRequired` JSON endpoints on `ConsultationController` — `index(caseId)`, `create()`, `updateStatus(id)`, `submitResponse(id)`, `overdue()` — that wrap `\RuntimeException` payloads as HTTP 400 `{error: <message>}` and delegate all business logic to `ConsultationService`.

#### Scenario: Read endpoints
@e2e exclude an HTTP contract ({results: [...]} envelope of GET index/overdue on ConsultationController, empty on OpenRegister unavailable) with no screen of its own; asserted by PHPUnit

- WHEN `index(caseId)` or `overdue()` is called
- THEN the controller SHALL return `{results: [...]}` with the service's response (empty array on OpenRegister unavailable, not an error)

#### Scenario: Write-endpoint envelope
@e2e exclude an HTTP contract (JSON body decoding, 201 on create and 400 {error} on RuntimeException in ConsultationController writes) with no screen of its own; asserted by PHPUnit

- WHEN `create`, `updateStatus`, or `submitResponse` is called
- THEN the controller SHALL read `getContent()`, JSON-decode it (falling back to `[]` on non-array), delegate, and catch `\RuntimeException` returning HTTP 400 `{error: <message>}`
- AND `create` SHALL return HTTP 201 on success

### REQ-002: Consultation creation with required-field guards

The system SHALL require both `parentZaak` (the case the consultation belongs to) and `adviesInstantie` (the department or organisation being asked) on creation, default `status` to `open`, stamp `createdAt` with ISO 8601 timestamp, and persist via OpenRegister.

#### Scenario: Missing required field
@e2e exclude a server-side validation rule (ConsultationService::createConsultation throws on empty parentZaak or adviesInstantie before OpenRegister) with no screen of its own; asserted by PHPUnit

- WHEN `createConsultation` is called with empty `parentZaak` or empty `adviesInstantie`
- THEN the service SHALL throw `\RuntimeException('parentCase is required')` or `\RuntimeException('adviceAuthority is required')` before invoking OpenRegister

#### Scenario: OpenRegister unavailable on creation
@e2e exclude a fault-injection path (failed lookup, unreadable audit trail, unknown caller, unavailable service) a browser cannot provoke

- WHEN OpenRegister is unavailable, the consultation schema is unconfigured, or the register id is empty
- THEN the service SHALL throw `\RuntimeException('OpenRegister is not available')` or `\RuntimeException('Consultation schema not configured')`

#### Scenario: Success shape
@e2e exclude a PHP service return shape ({id, status: open} and the creation log line of ConsultationService::createConsultation) with no screen of its own; asserted by PHPUnit

- WHEN creation succeeds
- THEN the service SHALL return `{id: <new uuid>, status: 'open'}` and log `'Consultation created: <uuid> for case <parentZaak>'`

### REQ-003: Consultation status lifecycle with afgesloten timestamp

The system SHALL accept status transitions only to one of `open`, `in_behandeling`, `advice_given`, `afgesloten`. When the target status is `afgesloten`, the service SHALL stamp `closedAt` with the current timestamp before persisting.

#### Scenario: Reject invalid status
@e2e exclude a server-side validation rule (ConsultationService::updateStatus throws Invalid status before OpenRegister) with no screen of its own; asserted by PHPUnit

- WHEN `updateStatus` is called with a status outside the enum
- THEN the service SHALL throw `\RuntimeException('Invalid status: <value>')` before contacting OpenRegister

#### Scenario: Closure stamps closedAt
@e2e exclude covered by tests/Unit/Service/ConsultationLifecycleTest.php::testClosingStampsAndBlockingStatusSettlesNothing (the closing status is stored as `closed`) (phpunit)

- WHEN `updateStatus` transitions to `afgesloten`
- THEN the update payload SHALL include `closedAt = date('Y-m-d\TH:i:s')` and the persisted object SHALL carry both `status` and `closedAt`

#### Scenario: Other transitions update only status
@e2e exclude a PHP service payload rule (ConsultationService::updateStatus sends only {status} for non-closing moves) with no screen of its own; asserted by PHPUnit

- WHEN transitioning to `open`, `in_behandeling`, or `advice_given`
- THEN the update payload SHALL contain only `{status: <new>}` and the service SHALL return `{id, status}`

### REQ-004: Advice response submission with enum validation

The system SHALL accept advice responses with `advies` constrained to `positief`, `positief_met_voorwaarden`, `negatief`, `niet_van_toepassing`, optional `toelichting` (free text), and optional `voorwaarden` (any structured payload, JSON-encoded for storage); on submission it SHALL stamp `adviesDatum` (today, date only) and transition `status` to `advice_given`.

#### Scenario: Reject invalid advies enum
@e2e exclude a server-side validation rule (ConsultationService::submitResponse throws Invalid advice type for an advies outside the enum) with no screen of its own; asserted by PHPUnit

- WHEN `submitResponse` is called with `advies` not in the four-value enum
- THEN the service SHALL throw `\RuntimeException('Invalid advice type: <value>')` before contacting OpenRegister

#### Scenario: Conditions get JSON-encoded
@e2e exclude a pure storage rule (voorwaarden json_encoded into the persisted adviceResponse, null when absent) with no screen of its own; asserted by PHPUnit

- WHEN `voorwaarden` is supplied
- THEN the service SHALL `json_encode` it into the persisted record; absent input SHALL persist as `null`

#### Scenario: Success shape and side effect
@e2e exclude a PHP service return shape and log line (ConsultationService::submitResponse stamps adviesDatum, sets advice_given) with no screen of its own; asserted by PHPUnit

- WHEN submission succeeds
- THEN the service SHALL set `adviesDatum = date('Y-m-d')`, set `status = 'advice_given'`, log `'Consultation <id> advice submitted: <advies>'`, and return `{id, advies, status: 'advice_given'}`

### REQ-005: Overdue consultation detection via uiterlijkeReactiedatum

The system SHALL surface consultations whose `uiterlijkeReactiedatum` is before today and whose status is still `open` or `in_behandeling`.

#### Scenario: Filter scope
@e2e exclude a PHP query rule (getOverdueConsultations fetches 200 open plus 200 in_behandeling and filters on uiterlijkeReactiedatum) with no screen of its own; asserted by PHPUnit

- WHEN `getOverdueConsultations` runs
- THEN it SHALL fetch up to 200 consultations with `status=open` AND 200 with `status=in_behandeling`, merge them, and filter to those with non-empty `uiterlijkeReactiedatum < today (Y-m-d)`

#### Scenario: OpenRegister unavailable on overdue detection
@e2e exclude a fault-injection path (failed lookup, unreadable audit trail, unknown caller, unavailable service) a browser cannot provoke

- WHEN OpenRegister is unavailable or the schema is unconfigured
- THEN the service SHALL return an empty array (no error)

#### Notes

- The 200-item per-status cap is a hardcoded pagination limit; on instances with very large consultation backlogs this is observed-but-suspicious and may silently drop overdue items beyond that window — flagged for future tightening.

### Requirement: Consultations MUST be first-class entities linked to parent cases
The system SHALL store consultations as first-class entities in OpenRegister with a dedicated schema, linked to a parent case via object relations.

#### Scenario: Create a consultation for a case
@e2e exclude covered in part by tests/Unit/Service/ConsultationServiceTest.php::testASavedArrayNamesTheConsultation (phpunit), which creates a consultation for a case and asserts it is stored under the id the save answers; the creation dialog, its pre-filled fields and the four-week default date are not asserted by any test yet

- **GIVEN** case `ZAAK-2026-000123` (type: `omgevingsvergunning`) requires fire safety advice
- **WHEN** a case worker clicks "Advies aanvragen" on the case detail view
- **THEN** a consultation creation dialog MUST appear with fields:
  - `parentZaak`: pre-filled with `ZAAK-2026-000123` (read-only)
  - `adviesInstantie`: the department or organization being consulted (searchable dropdown)
  - `onderwerp`: subject of the consultation (pre-filled with case title, editable)
  - `vraagstelling`: the specific question(s) being asked (rich text)
  - `uiterlijkeReactiedatum`: the deadline for response (date picker, default: 4 weeks from now)
  - `prioriteit`: priority level (`normaal`, `spoed`)
  - `bijlagen`: documents to include from the parent case (multi-select from case documents)
- **AND** upon save, a consultation object MUST be created in OpenRegister with status `open`
- **AND** the consultation number MUST be auto-generated (format: `ADV-{year}-{sequence}`)

#### Scenario: Multiple consultations per case with independent lifecycles
@e2e exclude covered in part by tests/Unit/Service/ConsultationSettingsReadersTest.php::testTheCasesConsultationsReadTheStoreTheSettingNames (phpunit): a case's consultations are read from the store the setting names. Not asserted: the "Adviezen" tab, the count badge, or two consultations of one case moving through statuses independently
- **GIVEN** case `ZAAK-2026-000123` needs advice from both Brandweer and Welstandscommissie
- **WHEN** the case worker creates two consultations
- **THEN** both MUST be visible in the case's "Adviezen" tab
- **AND** each MUST have independent status, deadline, and document exchange
- **AND** the case detail MUST show a consultation count badge on the "Adviezen" tab

#### Scenario: Consultation references parent case bidirectionally
- **GIVEN** consultation `ADV-2026-0015` is created for case `ZAAK-2026-000123`
- **THEN** the consultation MUST have a `parentZaak` field referencing the case
- **AND** the case MUST have a `consultations` relation listing all linked consultations
- **AND** navigating from consultation to case and vice versa MUST be possible via clickable links

#### Scenario: Consultation data validation
@e2e exclude covered by tests/Unit/Service/ConsultationLifecycleTest.php::testARequiredFieldIsEnforced and tests/Unit/Service/ConsultationServiceTest.php::testCreateConsultationFailsWhenTheResponseDateIsEmpty (phpunit)

- **GIVEN** a case worker is creating a consultation
- **WHEN** they attempt to save without filling `adviesInstantie`, `vraagstelling`, or `uiterlijkeReactiedatum`
- **THEN** the system MUST display validation errors for each missing required field
- **AND** the consultation MUST NOT be saved until validation passes

### Requirement: Consultations MUST have their own lifecycle with deadline enforcement
The system SHALL support an independent consultation lifecycle with status progression and configurable deadline warnings, independent of the parent case.

#### Scenario: Consultation lifecycle status transitions
@e2e exclude a server-side transition rule (ConsultationStatusRules::assertMove forward-only moves, coordinator-only backward) with no screen of its own; asserted by PHPUnit
- **GIVEN** consultation `ADV-2026-0015` is created with status `open`
- **THEN** the following status transitions MUST be enforced:
  - `open` -> `ontvangen` (consulted department acknowledges receipt)
  - `ontvangen` -> `in_behandeling` (department starts working on the advice)
  - `in_behandeling` -> `advice_given` (department submits their advice)
  - `advice_given` -> `afgesloten` (case worker reviews and closes the consultation)
  - Any open status -> `ingetrokken` (case worker withdraws the consultation request)
- **AND** backward transitions MUST NOT be allowed except by coordinator role

#### Scenario: Consulted department acknowledges receipt
@e2e exclude covered in part by tests/Unit/Service/ConsultationServiceTest.php::testAnOpenRequestIsAcknowledgedAsReceivedWithAStatusOnlyWrite and ::testAReceivedRequestCannotGoBackToOpen (phpunit): an open request moves to received with a status-only write, and a received one cannot go back to open. Spec drift: the status is stored as `received`, where the scenario says `ontvangen`. Not asserted: the inbox button, the acknowledgment timestamp and user (the write carries the status only), and the notification to the case worker
- **GIVEN** consultation `ADV-2026-0015` has status `open`
- **WHEN** the Brandweer department user views their consultation inbox
- **AND** clicks "Ontvangen" on the consultation
- **THEN** the status MUST change to `ontvangen`
- **AND** the acknowledgment timestamp and user MUST be recorded
- **AND** the requesting case worker MUST receive a notification: "Adviesaanvraag ADV-2026-0015 ontvangen door Brandweer"

#### Scenario: The assignee answers a request outside their organisation's read rules

@e2e exclude Backend storage boundary with no browser surface; covered by `ConsultationRepositoryTest::testOneConsultationIsReadPastTheCallersReadRules` and the consultation service tests of the whole-row write; the flows collection asserts it as the non-admin assignee.

- **GIVEN** consultation `ADV-2026-0015` whose `assignee` is a Brandweer user, stored in an organisation or under read rules that do not show the row to that user
- **WHEN** the assignee opens it, moves its status, answers it or asks for an extension
- **THEN** the system MUST read the request past the caller's read rules and let `ConsultationAccessGuard` decide (aanvrager, assignee or admin)
- **AND** it MUST write the change past the caller's write rules, so the assignee is not answered 404 on their own request
- **AND** any other non-admin user MUST still be refused with 403

#### Scenario: Deadline warning at 5 days before due
@e2e exclude covered in part by tests/Unit/Service/Consultation/ConsultationReportsTest.php::testDueSoonListsWaitingRequestsDueWithinTheWarningOffset and ::testDueSoonKeepsOnlyWhatTheReaderMayRead (phpunit): a waiting request due within the 5 day warning offset is listed, one due later or already closed is not, and a reader sees only what they may read. Not tested: the warning notification to the department and the case worker, or the amber highlight
- **GIVEN** consultation `ADV-2026-0015` has `uiterlijkeReactiedatum` of 2026-04-15
- **AND** the current date is 2026-04-10
- **AND** the status is `in_behandeling`
- **THEN** the system MUST send a warning notification to both the consulted department and the requesting case worker
- **AND** the consultation MUST appear highlighted in amber in all views

#### Scenario: Overdue consultation escalation
@e2e exclude covered in part by tests/Unit/Service/Consultation/ConsultationRepositoryTest.php::testOverdueIsAWaitingRequestPastItsDeadline and tests/Unit/Service/ConsultationServiceTest.php::testTheOverdueReadKeepsOnlyWhatTheReaderMayRead (phpunit): a waiting request past its deadline is overdue, one due today, without a deadline or closed is not, and a reader sees only what they may read. Not tested: the red highlight, the three notifications and the dashboard section
- **GIVEN** consultation `ADV-2026-0015` has `uiterlijkeReactiedatum` of 2026-04-15
- **AND** the current date is 2026-04-16
- **AND** the status is still `in_behandeling`
- **THEN** the consultation MUST be flagged as overdue (red highlight)
- **AND** a notification MUST be sent to the requesting case worker, the consulted department head, and the parent case's coordinator
- **AND** the overdue consultation MUST appear in the "Verlopen adviezen" section of the dashboard

#### Scenario: Request deadline extension
@e2e exclude covered by tests/Unit/Service/ConsultationLifecycleTest.php::testRequestExtensionRecordsTheRequest and ::testApproveExtensionMovesTheDeadline and ::testApproveExtensionRefusesATrailingDate (phpunit)

- **GIVEN** consultation `ADV-2026-0015` is `in_behandeling` with deadline 2026-04-15
- **WHEN** the consulted department requests an extension with justification "Externe expertise nodig"
- **THEN** the request MUST be recorded on the consultation with its justification and the time it was asked, not yet approved
- **AND** upon approval of 2026-04-29, the deadline MUST be updated to 2026-04-29 and the extension marked approved
- **AND** a new deadline that is not a plain `Y-m-d` date MUST be refused before anything is written

### Requirement: Consultations MUST support structured document exchange
The system SHALL support structured document exchange, allowing both the requester and the consulted party to attach and exchange documents within the consultation context.

#### Scenario: Attach context documents from parent case
@e2e exclude not built: no code in lib/ or src/ lets a case worker select case documents for a consultation or links them to it, so there is no test to link. The only trace is the `bijlagen` field named in the creation scenario
- **GIVEN** case `ZAAK-2026-000123` has 5 documents including building plans and site photos
- **WHEN** creating consultation `ADV-2026-0015` for fire safety advice
- **THEN** the case worker MUST be able to select relevant documents from the case's document list
- **AND** selected documents MUST be linked to the consultation (not copied) via OpenRegister relations
- **AND** the consulted department MUST be able to view those documents from the consultation detail

#### Scenario: Consulted party uploads advice document
@e2e exclude not built: no code in lib/ or src/ stores an advice document under "Adviezen/<number>/", links it to the consultation and the case, or sends the "Document ontvangen" notification, so there is no test to link
- **GIVEN** consultation `ADV-2026-0015` is `in_behandeling`
- **WHEN** the Brandweer user uploads their formal advice as "brandveiligheidsadvies-2026.pdf"
- **THEN** the document MUST be stored in the case's Nextcloud folder under subfolder "Adviezen/ADV-2026-0015/"
- **AND** the document MUST be linked to both the consultation and the parent case
- **AND** the requesting case worker MUST receive a notification: "Document ontvangen: brandveiligheidsadvies-2026.pdf van Brandweer"

#### Scenario: Document version management
@e2e exclude not built: the consultation has no document list, "Versiegeschiedenis" link or revision notification; file versions are a Nextcloud feature that dossiq does not wrap for consultations, so there is no test to link
- **GIVEN** the Brandweer uploads an initial advice document
- **AND** later uploads a revised version with corrections
- **THEN** both versions MUST be preserved (Nextcloud file versioning)
- **AND** the consultation's document list MUST show the latest version with a "Versiegeschiedenis" link
- **AND** the case worker MUST be notified of the revision

#### Scenario: Document access scoping
@e2e exclude covered in part by tests/Unit/Service/Consultation/ExternalConsultationLinkServiceTest.php::testInviteMintsACommentLinkOnTheDeadline (phpunit): the link minted for an advisory body is created with an empty list of shared documents, so it opens none of the case's documents. Spec drift: the scenario wants the consulted party to see the linked documents only, and no linking exists yet. Not asserted: the consultation detail page and access to other cases
- **GIVEN** consultation `ADV-2026-0015` links 3 documents from the parent case
- **WHEN** the consulted department user views the consultation
- **THEN** they MUST see only the 3 linked documents, NOT all parent case documents
- **AND** they MUST NOT be able to access other case documents or other cases

### Requirement: Consultation responses MUST be structured with formal conclusions
The system SHALL support structured consultation responses with a formal conclusion enum and optional conditions that flow back to the parent case.

#### Scenario: Submit positive advice with conditions
@e2e exclude covered in part by tests/Unit/Service/ConsultationServiceTest.php::testAnAnswerOnAnOpenRequestWalksTheDeclaredSteps and tests/Unit/Service/ConsultationLifecycleTest.php::testAnAnswerKeepsItsTerms (phpunit): answering walks the request to the answered status and keeps the advice and its notes. Not tested: the conditions list, the response form and the notification with the advice summary. The tests use the stored status `advice_given`, not the spec's `advies_uitgebracht`
- **GIVEN** consultation `ADV-2026-0015` asks "Is the building fire-safe?"
- **WHEN** the Brandweer user submits their response
- **THEN** the response form MUST include:
  - `advies`: enum value (`positief`, `positief_met_voorwaarden`, `negatief`, `niet_van_toepassing`)
  - `toelichting`: explanation text (mandatory for all values except `niet_van_toepassing`)
  - `voorwaarden`: list of conditions (enabled when `positief_met_voorwaarden` is selected), each with description and priority
  - `datum`: date the advice was given
  - `bijlagen`: uploaded advice documents
- **AND** the consultation status MUST change to `advice_given`
- **AND** the requesting case worker MUST receive a notification with the advice summary

#### Scenario: Negative advice blocks case progression
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationStatusRulesTest.php (a negative advice keeps blocking until acknowledged), tests/Unit/Service/Consultation/NegativeAdviceAcknowledgementTest.php and tests/Unit/Controller/NegativeAdviceControllerTest.php (phpunit); the case-page notice and action are manifest configuration over those routes
- **GIVEN** consultation `ADV-2026-0015` is mandatory and receives advice `negative` with the explanation "Brandtrap ontbreekt"
- **WHEN** the case worker views the parent case
- **THEN** the case MUST display a warning: "Negatief advies ontvangen van Brandweer"
- **AND** the case MUST NOT be progressable to the decision milestone until a case worker acknowledges the advice
- **AND** acknowledging it ("Kennis genomen", `POST /api/consultations/{id}/acknowledge-negative-advice`) MUST record who and when (`negativeAdviceAcknowledgedBy`, `negativeAdviceAcknowledgedAt`) and release the case
- **AND** an acknowledgement of a request that holds no unacknowledged negative advice MUST be refused
- **AND** the case page MUST show a notice naming the advisory body, and a "Kennis genomen" action, only while a negative advice waits (`GET /api/cases/{caseId}/negative-advice` answers the waiting count and the advisory bodies)
- **AND** that action (`POST /api/cases/{caseId}/negative-advice/acknowledge`) MUST acknowledge every waiting request on the case as the caller, and MUST be refused when none waits

#### Scenario: Conditions from advice flow back as tasks on parent case
- **GIVEN** consultation `ADV-2026-0015` has advice `positief_met_voorwaarden` with 3 conditions
- **WHEN** the case worker views the parent case
- **THEN** the conditions MUST appear as a "Voorwaarden" checklist in the case detail
- **AND** each condition MUST be individually markable as addressed or not addressed
- **AND** the case worker MUST be able to link evidence documents to each condition
- **AND** the consultation MUST show the condition compliance status

#### Scenario: Request clarification on advice
- **GIVEN** consultation `ADV-2026-0015` has received advice that the case worker finds unclear
- **WHEN** the case worker clicks "Verduidelijking vragen" on the consultation
- **THEN** the consultation status MUST remain `advice_given` (not revert to `in_behandeling`)
- **AND** a clarification request MUST be sent as a comment on the consultation
- **AND** the consulted department MUST receive a notification with the clarification question

### Requirement: Consultation events MUST appear in the parent case timeline
The system SHALL ensure all consultation lifecycle events are visible in the parent case's activity feed for full traceability.

#### Scenario: Consultation creation event in case timeline
@e2e exclude not built: CaseTimeline and its entries (lib/Service/Timeline/) carry status moves, term events and contact moments, and none for a consultation, so "Adviesaanvraag aangemaakt voor ..." never appears and there is no test to link. The case's advice rows are a separate list, not the activity timeline
- **GIVEN** case `ZAAK-2026-000123` has consultation `ADV-2026-0015` created
- **WHEN** viewing the case's ActivityTimeline component
- **THEN** the following event MUST appear: "Adviesaanvraag aangemaakt voor Brandweer (ADV-2026-0015)" with date and requester name

#### Scenario: Full consultation lifecycle in case timeline
@e2e exclude not built: no timeline entry exists for a consultation's receipt, start, document, advice or closing (lib/Service/Timeline/ has none), so the chronological list cannot appear and there is no test to link
- **GIVEN** consultation `ADV-2026-0015` progresses through its full lifecycle
- **WHEN** viewing the case timeline
- **THEN** the following events MUST appear chronologically:
  - "Adviesaanvraag aangemaakt voor Brandweer" (with date and requester)
  - "Brandweer heeft adviesaanvraag ontvangen" (with date)
  - "Brandweer is gestart met advies" (with date)
  - "Document ontvangen: brandveiligheidsadvies-2026.pdf" (with date)
  - "Brandweer heeft advies uitgebracht: positief met voorwaarden" (with date and summary)
  - "Adviesaanvraag afgesloten" (with date and closer)

#### Scenario: Overdue consultation warning in case timeline
@e2e exclude not built: no timeline entry warns that a consultation is overdue (lib/Service/Timeline/ has none), so there is no test to link. Overdue consultations are read for the queue and reports, not shown on the case timeline
- **GIVEN** consultation `ADV-2026-0015` is 3 days overdue
- **WHEN** viewing the case timeline
- **THEN** a warning event MUST appear: "Adviesaanvraag ADV-2026-0015 is verlopen (3 dagen over deadline)"
- **AND** the event MUST be visually distinct (red/amber indicator)

### Requirement: Consulted departments MUST have a dedicated inbox view
The system SHALL provide a dedicated inbox view for consulted departments, giving department users a centralized view of all consultations assigned to their department.

#### Scenario: Department consultation inbox
- **GIVEN** the Brandweer department has 5 open consultations across different cases
- **WHEN** a Brandweer user navigates to "Adviesaanvragen" in the sidebar
- **THEN** all 5 consultations MUST be listed with: consultation number, parent case number, subject, requesting department, deadline, and status
- **AND** overdue items MUST be sorted to the top and highlighted in red
- **AND** the list MUST support filtering by: status, requesting department, date range, and priority

#### Scenario: Claim consultation for handling
@e2e exclude not built: no code in lib/ or src/ assigns a consultation to an individual handler or sends the "behandelt adviesaanvraag" notification, so there is no test to link. Only the Dutch strings "Oppakken" and "Could not take on the consultation." exist in l10n/source/nl.json
- **GIVEN** consultation `ADV-2026-0015` is assigned to the Brandweer department (group)
- **WHEN** Brandweer user "P. Jansen" clicks "Oppakken" on the consultation
- **THEN** the consultation MUST be assigned to "P. Jansen" as the individual handler
- **AND** the requesting case worker MUST receive a notification: "P. Jansen (Brandweer) behandelt adviesaanvraag ADV-2026-0015"

#### Scenario: Reassign consultation within department
@e2e exclude not built: no code in lib/ or src/ reassigns a consultation inside a department, notifies the two handlers or writes the move to the audit trail, so there is no test to link. CaseReassignmentService moves cases, not consultations
- **GIVEN** consultation `ADV-2026-0015` is assigned to "P. Jansen"
- **WHEN** the department coordinator reassigns it to "M. de Vries"
- **THEN** the assignment MUST be updated
- **AND** both "P. Jansen" and "M. de Vries" MUST receive notifications
- **AND** the reassignment MUST be recorded in the consultation's audit trail

### Requirement: Dashboard MUST show consultation KPIs
The system SHALL provide dashboard KPIs for consultations, giving coordinators and department heads oversight of open consultations with performance metrics.

#### Scenario: My pending consultations widget
- **GIVEN** a Brandweer user has 3 open consultations assigned to their department
- **WHEN** they view the Dossiq dashboard
- **THEN** a "Openstaande adviesaanvragen" widget MUST show: count of open consultations, count of overdue consultations, and the 3 nearest deadlines
- **AND** clicking the widget MUST navigate to the filtered consultation inbox

#### Scenario: Consultation performance metrics for coordinators
- **GIVEN** 50 consultations were completed in Q1 2026
- **WHEN** a coordinator views the consultation analytics
- **THEN** the dashboard MUST show:
  - Average response time by department
  - On-time completion rate by department
  - Advice outcome distribution (positief/negatief/voorwaarden) by consultation type
  - Total consultations per case type
- **AND** departments with >20% overdue rate MUST be highlighted

#### Scenario: Consultation bottleneck detection
@e2e exclude a timer-fired listener (AdviceBottleneckTimerFiredListener raising the AdviceBottleneckNotice coordinator alert) with no screen of its own; asserted by PHPUnit
- **GIVEN** 8 consultations assigned to the Welstandscommissie are overdue
- **AND** the average response time has increased from 10 days to 25 days in the last month
- **WHEN** the daily analytics job runs
- **THEN** the coordinator MUST receive an alert: "Welstandscommissie: 8 verlopen adviezen, gemiddelde doorlooptijd gestegen naar 25 dagen"

### Requirement: Consultation types MUST be configurable per case type
The system SHALL support configurable consultation types per case type, defining which consultation types are available and whether they are mandatory or optional.

#### Scenario: Configure mandatory consultation for zaaktype
- **GIVEN** zaaktype `omgevingsvergunning` is being configured
- **WHEN** an admin defines consultation types
- **THEN** they MUST be able to add: "Brandveiligheid" (mandatory, default department: Brandweer, default deadline: 4 weeks)
- **AND** "Welstandstoets" (optional, default department: Welstandscommissie, default deadline: 3 weeks)
- **AND** mandatory consultations MUST be auto-created when a case of this type is created

#### Scenario: Mandatory consultation blocks case completion
@e2e exclude covered in part by tests/Unit/Service/ConsultationServiceTest.php::testGetBlockingConsultationsReturnsOnlyMandatoryOpen and ::testOnlyAnUnansweredMandatoryRequestBlocks (phpunit): an open mandatory request blocks its case and an answered, closed, withdrawn or optional one does not; the refusal message with its links is not tested here
- **GIVEN** case `ZAAK-2026-000123` has a mandatory consultation "Brandveiligheid" that is still `open`
- **WHEN** the case worker attempts to progress the case to the "Besluit" milestone
- **THEN** the system MUST block progression with message: "Verplicht advies 'Brandveiligheid' is nog niet ontvangen"
- **AND** the blocking consultations MUST be listed with links

#### Scenario: Optional consultation can be skipped
@e2e exclude no screen, the blocking rule; ConsultationServiceTest::testGetBlockingConsultationsReturnsOnlyMandatoryOpen, ObligationReleaseTest::testTheAdviceRequestBlocksExactlyAsItDidBefore (an optional request never blocks, so progression is allowed and no warning is raised)

- **GIVEN** case `ZAAK-2026-000123` has an optional consultation "Welstandstoets" that was not created
- **WHEN** the case worker progresses the case to the decision milestone
- **THEN** the system MUST allow progression without the optional consultation
- **AND** no warning MUST be shown for optional consultations that were never created

### Requirement: Advisory bodies MUST be manageable as a registry
Departments and external advisory bodies that can receive consultations MUST be stored in a searchable registry.

#### Scenario: Configure advisory body
@e2e exclude covered in part by tests/Unit/Settings/AdvisoryBodySchemaDeclaredTest.php::testAnAdvisoryBodyIsConfiguredWithItsNameTypeGroupEmailAndSpecializations and ::testAnAdvisoryBodyIsStoredInTheRegisterAndNotIndexed (phpunit): the advisory body schema asks for a name and a type (internal or external) and carries the default group, the email and the specializations as tags, and it is a register schema, not a table. Spec drift: only name and type are required, the rest is optional. The Adviesinstanties settings form and the save through OpenRegister are not driven here
- **GIVEN** an admin accesses Settings > Adviesinstanties
- **WHEN** they add a new advisory body
- **THEN** they MUST provide: name, type (internal department / external organization), default contact group (Nextcloud group), email address, and specializations (tags)
- **AND** the advisory body MUST be stored as an OpenRegister object

#### Scenario: Search advisory bodies by specialization
@e2e exclude covered by tests/Unit/Service/AdvisoryBodyServiceTest.php::testSearchBySpecializationRanksMatchingFirst (phpunit)
- **GIVEN** 15 advisory bodies are configured, 3 of which have specialization "brandveiligheid"
- **WHEN** a case worker creates a consultation and searches for "brand"
- **THEN** the search results MUST show the 3 brandveiligheid-specialized bodies first
- **AND** all 15 bodies MUST still be selectable

#### Scenario: External advisory body receives consultation via email
- **GIVEN** advisory body "GGD Regio Utrecht" is an external organization with no Nextcloud account
- **WHEN** a consultation is created for this body
- **THEN** the system MUST send the consultation request via email to the configured email address
- **AND** the email MUST include: consultation number, subject, question, deadline, and a secure response link
- **AND** the external body MUST be able to respond via the secure link (uploading advice document and selecting advice outcome)

### Requirement: Parallel and sequential consultation patterns MUST be supported
The system SHALL support both parallel and sequential consultation patterns, as cases may require multiple consultations that can run in parallel or must complete sequentially.

#### Scenario: Parallel consultations with "wait for all" completion
@e2e exclude covered in part by tests/Unit/Service/ConsultationServiceTest.php::testGetBlockingConsultationsReturnsOnlyMandatoryOpen (phpunit): every mandatory request still unanswered blocks the case independently, so progression waits for all of them; the Adviezen 2/3 summary on the case is a screen and is not tested here
- **GIVEN** case `ZAAK-2026-000123` has 3 mandatory consultations (Brandweer, Welstand, Milieu)
- **WHEN** all 3 are created simultaneously
- **THEN** all 3 MUST run independently with their own deadlines
- **AND** the case MUST NOT progress to the decision milestone until ALL 3 have status `advice_given`
- **AND** the case detail MUST show a summary: "Adviezen: 2/3 ontvangen"

#### Scenario: Sequential consultation dependency
@e2e exclude covered in part by tests/Unit/Service/Consultation/ConsultationDependencyGraphTest.php (phpunit): a dependsOn list that forms a cycle is refused; the code does not refuse creating Bodemadvies while Milieuonderzoek has no advice yet, so the scenario's last line is spec drift
- **GIVEN** consultation "Milieuonderzoek" must complete before consultation "Bodemadvies" can start
- **WHEN** the admin configures consultation types for the case type
- **THEN** they MUST be able to define dependencies between consultation types
- **AND** "Bodemadvies" MUST NOT be createable until "Milieuonderzoek" has status `advice_given`

#### Scenario: Consultation summary view on case
- **GIVEN** case `ZAAK-2026-000123` has 4 consultations (2 completed, 1 in progress, 1 not yet started)
- **WHEN** viewing the case's "Adviezen" tab
- **THEN** a summary bar MUST show: "2/4 adviezen ontvangen (1 in behandeling, 1 nog niet gestart)"
- **AND** each consultation MUST be listed with: number, department, status, advice outcome (if completed), and deadline
- **AND** a visual indicator MUST show the overall consultation progress

### Requirement: An obligation is one declared mechanism (REQ-OBL-01)

An obligation placed on another person or unit SHALL be one declared thing
with three parts: what is placed and on whom, what settles it, and what it
blocks while it is open. Meeting it SHALL release what it blocked. A new
kind of obligation SHALL be a declaration, not a new service. The advice
request SHALL be the first obligation of this kind and SHALL keep its
current behaviour.

#### Scenario: An obligation blocks and then releases
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** a case type declaring an inspection as an obligation that blocks closing
- **WHEN** the inspection is requested
- **THEN** a task SHALL reach the inspecting unit
- **AND** the closing transitions SHALL be withheld
- **AND** recording the inspection SHALL release them

#### Scenario: The advice request behaves as it does today
@e2e exclude covered by tests/Unit/Service/Obligations/ObligationReleaseTest.php::testTheAdviceRequestBlocksExactlyAsItDidBefore (phpunit)

- **GIVEN** a case with an advice request
- **WHEN** the request is placed, chased and answered
- **THEN** the case SHALL block and release exactly as it does today
- **AND** the behaviour SHALL come from the declared obligation

#### Scenario: An obligation with a term of its own
@e2e exclude time-dependent; unit over the timer-fired listener, ObligationReleaseTest

- **GIVEN** an obligation declaring a term of ten working days
- **WHEN** the term passes unmet
- **THEN** the obligation SHALL be reported as overdue
- **AND** the case SHALL stay blocked until it is settled or withdrawn

#### Scenario: Withdrawing an obligation releases the case and says so
@e2e tests/e2e/what-a-transition-declares.spec.ts

- **GIVEN** an open obligation a handler withdraws with a reason
- **WHEN** the withdrawal is recorded
- **THEN** the case SHALL be released
- **AND** the withdrawal and its reason SHALL stay readable on the case

### Requirement: An advice request without a deadline gets the default term

`createConsultation` SHALL set `latestResponseDate` to today plus `consultation_default_deadline_days` (28 when unset or not a positive whole number) when the request carries no deadline. A given deadline SHALL be kept.

#### Scenario: No deadline given
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationTermsTest.php::testTheDefaultTermFillsAMissingDeadline (phpunit)
- GIVEN the default term is 21 days and today is 2026-10-24
- WHEN an advice request is created without `latestResponseDate`
- THEN it is stored with `latestResponseDate` 2026-11-14

### Requirement: Advice requests due within the warning offset are listed

`GET /api/consultations/due-soon` SHALL list the open and in-handling advice requests whose deadline is today or within `consultation_warning_offset_days` (5 when unset), with the offset it used.

#### Scenario: Offset 5
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationTermsTest.php::testDueSoonIsWithinTheWarningOffset (phpunit)
- GIVEN today is 2026-10-24 and deadlines 2026-10-26, 2026-10-30 and 2026-10-20
- THEN only the 2026-10-26 request is listed

### Requirement: The external invitation uses the configured response address

When `consultation_external_response_url` is an https address, inviting an external advisory body SHALL answer `responseUrl` = that address (one slash) plus the last path segment of the access link, and a `message` naming the subject, the deadline and that address. Without the setting the access link is the address.

#### Scenario: Loket address
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationTermsTest.php::testTheExternalResponseAddressUsesTheConfiguredBase (phpunit)
- GIVEN the setting `https://loket.zuiddrecht.nl/advies` and the link `https://cloud.zuiddrecht.nl/l/abc`
- THEN `responseUrl` is `https://loket.zuiddrecht.nl/advies/abc`

### Requirement: Advisory bodies past the bottleneck threshold are flagged

`GET /api/consultations/bottlenecks` SHALL give per advisory body, over requests created in the last 30 days, the total, the late ones (deadline passed while not answered, or answered after it), the late share, and `flagged` when the share is above `consultation_bottleneck_threshold` (0.2 when unset).

#### Scenario: Three of ten late
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationTermsTest.php::testBottlenecksFlagBodiesAboveTheThreshold (phpunit)
- GIVEN an advisory body with 10 requests in 30 days, 3 late, threshold 0.2
- THEN it is flagged with share 0.3

### Requirement: A consultation list shows only requests on cases the caller may read

`GET /api/consultations/due-soon` and `GET /api/consultations/overdue` SHALL keep only the advice requests whose parent case the caller may read, by the case pages' own check (`CaseAccessGuard::hasCaseReadAccess`), asked of each request before the list is built. The configured background service account, in its group `dossiq-background-service`, SHALL see every request: it is the account the scheduled consultation workflows call as. A request without a case SHALL never be listed.

#### Scenario: A reader without access
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationListAccessTest.php::testAReaderWithoutCaseAccessSeesNoRequest (phpunit)
- GIVEN a user who may read neither case of two advice requests
- WHEN they ask for the due-soon list
- THEN the list is empty

### Requirement: The bottleneck report is for coordinators

`GET /api/consultations/bottlenecks` aggregates across every case and SHALL answer only administrators, members of `dossiq-coordinators` and the background service account; any other signed-in user SHALL get 403 before the report is computed, an anonymous caller 401.

#### Scenario: A plain user
@e2e exclude covered by tests/Unit/Service/Consultation/ConsultationListAccessTest.php::testTheBottleneckReportIsForCoordinators (phpunit)
- GIVEN a signed-in user outside those groups
- THEN the report answers 403

### Requirement: A case type lists its advice types and places the mandatory ones (REQ-CN-CT-01)

A case type SHALL hold the advice types its cases know (`caseType.adviceTypes`): for each, a name, whether it is mandatory, a default advisor from the advisory body registry and a default term. When a case of the type is received (created as anything but a draft, or a draft sent), the system SHALL place one mandatory consultation for each mandatory advice type that the case does not carry yet. The consultation goes to the default advisor and is due after the default term, or after the instance's default advice term when the type names none. Placing SHALL run off the request, so that a failure to place does not stop the case being received, and running it twice SHALL NOT place a second request of the same type. An optional advice type SHALL place nothing.

#### Scenario: a mandatory advice is placed on receipt
@e2e exclude covered by tests/Unit/Service/Consultation/MandatoryAdviceRequestsTest.php::testOnlyTheMandatoryTypeIsPlaced (phpunit)

- **GIVEN** case type Omgevingsvergunning with advice types Brandveiligheid (mandatory, Brandweer, 4 weeks) and Welstandstoets (optional)
- **WHEN** a case of the type is received on 7 December 2026
- **THEN** the case carries one mandatory consultation Brandveiligheid for the Brandweer, due on 4 January 2027
- **AND** no Welstandstoets consultation

#### Scenario: placing twice places once
@e2e exclude covered by tests/Unit/Service/Consultation/MandatoryAdviceRequestsTest.php::testATypeAlreadyOnTheCaseIsNotPlacedAgain (phpunit)

- **GIVEN** a received case that already carries a Brandveiligheid consultation
- **WHEN** the placing runs again
- **THEN** no second Brandveiligheid consultation is placed

#### Scenario: a draft is not received
@e2e exclude covered by tests/Unit/AppInfo/DraftIsNotReceivedRegistrationTest.php::testASentDraftDoesItsCreationWorkOnceUnderBothEventModels (MandatoryAdviceOnReceiptListener: a draft never sent queues no advice job, a sent draft queues one) (phpunit)

- **GIVEN** a case of the type saved as a draft
- **WHEN** it is saved
- **THEN** no consultation is placed until the draft is sent

### Requirement: The case type page lists its advice types (REQ-CN-CT-02)

The Phases and tasks tab of the case type page SHALL show the case type's advice types as a table of advice type, mandatory or optional, default advisor and default term. An administrator SHALL be able to add, edit and remove an entry there, picking the advisor from the advisory body registry.

#### Scenario: the board's table

- **WHEN** an administrator opens Phases and tasks of the Omgevingsvergunning case type
- **THEN** "Adviezen bij dit zaaktype" reads Brandveiligheid · Verplicht · Brandweer · 4 weken
- **AND** "Adviestype toevoegen" adds an entry
