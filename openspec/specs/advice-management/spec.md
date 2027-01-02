---
status: done
retrofit_extensions:
  - REQ-001
  - REQ-002
  - REQ-003
---

## Purpose

Advice management lets behandelaars request, track, and process internal and external advice (adviezen) on a case, with deadline tracking, reminders, and a workflow guard that blocks case completion while advice is still pending.

## Requirements

**Advice surface (UI surface)**

### Requirement: Advice surface

Per-case advice SHALL reach the user through the `besluitvorming` leaf on
CaseDetail and the `case-decidesk-decisions` widget. `/advice/:id` SHALL stay
registered so every advice detail link keeps resolving.

REPLACED 2026-09-02. The standalone `/advice` index page is retired, not hidden.
`consume-decidesk-besluitvorming-leaf` moved decision-making to decidesk, which
owns the `adviceRequestRecord` model and the CROSS-CASE advice queue by design. dossiq
keeps the per-case view and the detail route. A dossiq-side list over a model
dossiq no longer owns is the duplication that change set out to remove.

#### Scenario: An advice link still opens, and there is no advice index

- **GIVEN** a link to `/advice/:id` for an existing advice request
- **WHEN** a user opens it
- **THEN** the advice detail SHALL open
- **AND** dossiq SHALL offer no `/advice` index page of its own

**ADDED Requirements**

### Requirement: Advice request schema

The system SHALL store advice requests as `adviceRequestRecord` objects in OpenRegister supporting internal and external advice lifecycle with deadline tracking.


**Feature tier**: V1
**ZGW mapping**: Custom extension (extends Zaak with advice tracking)
**Schema.org**: schema:AskAction (request), schema:InformAction (response)

#### Scenario: Create internal advice request
@e2e exclude covered in part by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testAnInternalAdviceRequestIsAnAssignedAdviceTask (phpunit): an internal advice request is filed as an advice task on the case, assigned to the adviseur, due on the deadline and requested by the handler. Spec drift: the advice is a task, not an `adviceRequestRecord`, and its title is the subject, not "Advies uitbrengen voor [case identifier]"; the timeline entry is not asserted

- **WHEN** the behandelaar clicks "Advies aanvragen" on a case and selects an internal adviseur (e.g., welstandscommissie)
- **THEN** the system SHALL create an `adviceRequestRecord` with: case (reference), adviseur (user UID), type="intern", onderwerp (string), deadline (date), status="aangevraagd", requestedAt (datetime)
- **THEN** a task SHALL be created for the adviseur: "Advies uitbrengen voor [case identifier]"
- **THEN** the case timeline SHALL record: "Advies aangevraagd bij [adviseur]"

#### Scenario: Create external advice request
@e2e exclude covered in part by tests/Unit/Service/Advice/AdviceTaskStoreTest.php::testAnExternalAdvisorIsNotTheAssignee (phpunit): an external advisor is filed as an external party on the advice task, never its assignee; tests/Unit/Service/Advice/AdviceTimerTest.php::testAnOpenRequestIsArmedOnTheJobsDays shows the reminder armed on the day the setting names before the deadline (3 by default) and the request expiring the day after it. The escalation notification to the handler and the team leader is not asserted

- **WHEN** the behandelaar requests advice from an external party (e.g., Veiligheidsregio)
- **THEN** the system SHALL create an `adviceRequestRecord` with type="extern" and the external organization name as adviseur
- **THEN** a reminder notification SHALL be generated 3 days before the deadline
- **THEN** overdue advice SHALL trigger an escalation notification to behandelaar and teamleider

#### Scenario: Receive and process advice
@e2e exclude covered in part by tests/Unit/Service/AdviceServiceAuthorizationTest.php::testReceivingAdviceWritesTheStatusTheMomentAndTheDocument (phpunit): receiving advice writes the `received` status, the moment it arrived and the advice document onto the request. Not asserted: the handler notification "Advies ontvangen voor [case identifier]" and the case document link; the status is `received` in the rows, not `ontvangen`

- **WHEN** the adviseur uploads an advies document and marks the request as completed
- **THEN** the adviceRequestRecord status SHALL change to "ontvangen" and receivedAt SHALL be set
- **THEN** the advies document SHALL be linked to the case via a document link
- **THEN** the behandelaar SHALL be notified: "Advies ontvangen voor [case identifier]"

#### Scenario: Advice timeout
@e2e exclude background job: AdviceDeadlineJob expires the request when the deadline passes, without a user gesture

- **WHEN** an adviceRequestRecord deadline passes without response
- **THEN** the status SHALL change to "verlopen"
- **THEN** a task SHALL be created for the behandelaar: "Advies verlopen: beoordeel of vergunningprocedure kan doorgaan zonder dit advies"

### Requirement: Advice panel on case dashboard

The system SHALL display an advice panel on the case dashboard showing all advice requests with their status and deadlines.


**Feature tier**: V1

#### Scenario: Display advice overview

- **WHEN** a user views the case dashboard for a case with 3 adviesAanvragen
- **THEN** the "Adviezen" panel SHALL show all 3 with: adviseur name, type badge (intern/extern), status badge (aangevraagd=blue, ontvangen=green, verlopen=red), deadline date
- **THEN** overdue advice SHALL be highlighted in red with days overdue count

#### Scenario: Quick actions on advice panel

- **WHEN** the behandelaar views the advice panel
- **THEN** each request SHALL have quick actions: "Herinnering sturen" (for pending), "Bekijk advies" (for received), "Markeer als ontvangen" (for pending with document uploaded)

### Requirement: Advice request form

The system SHALL provide a form for creating advice requests from the case dashboard.


**Feature tier**: V1

#### Scenario: Create advice request form

- **WHEN** the behandelaar clicks "Advies aanvragen" on the case dashboard
- **THEN** a dialog SHALL appear with fields: adviseur (user selector for intern, text input for extern), type (intern/extern toggle), onderwerp (text), deadline (date picker, default: 2 weeks from now), specific questions (text area)
- **THEN** the form SHALL validate that adviseur and deadline are filled before submission

#### Scenario: Advice guard on workflow transition

@e2e exclude covered in part by tests/Unit/Service/AdviceServiceCaseReadTest.php::testTheGuardReadsTheRows (phpunit): `AdviceService::applyWorkflowGuard` returns the case's requested advice and leaves out an advice that was received, so a transition guard can block while any is outstanding. Spec drift, not built: the guard returns the pending records, and no code builds the violation message "[adviseur]: advies verwacht voor [deadline]"; the status the spec calls `aangevraagd` is `requested` in the rows

- **WHEN** a workflow transition has a guard requiring "all advice received"
- **THEN** the transition SHALL be blocked if any adviceRequestRecord has status "aangevraagd"
- **THEN** the guard violation message SHALL list the pending advice requests: "[adviseur]: advies verwacht voor [deadline]"

<!-- BEGIN retrofit-2026-05-24-advice-management -->

**Controller + Service + Deadline Job (retrofit)**

### Requirement: AdviceController SHALL expose advice transition + reminder endpoints

`OCA\Dossiq\Controller\AdviceController` SHALL provide `POST /api/advice/{id}/transition` (transition the advice between statuses with optional payload) and `POST /api/advice/{id}/reminder` (manually dispatch a reminder to the assigned adviseur). Each endpoint SHALL delegate to `AdviceService` and SHALL enforce that the calling user has authority on the parent case.


#### Scenario: Manual reminder dispatch
@e2e exclude covered by tests/Unit/Controller/AdviceControllerContractTest.php::testDispatchReminderUsesTheAuthorizedSeamAndAcknowledges (phpunit); the controller now answers through `AdviceService::dispatchReminderAsUser()`, the authorized seam, and keeps `dispatchReminder()` for the cron; the page button is scenario 'An open request can be reminded'
- **WHEN** a behandelaar calls `POST /api/advice/{id}/reminder`
- **THEN** the controller SHALL call `AdviceService::dispatchReminder($id)` and respond with the dispatch outcome

### Requirement: AdviceService SHALL implement the full advice lifecycle + workflow guard

`OCA\Dossiq\Service\AdviceService` SHALL provide `transitionStatus()`, `dispatchReminder()`, `getAdviceForCase()`, `getOpenAdvice()`, `expireAdvice()`, and `applyWorkflowGuard()`. The workflow guard SHALL block parent-case status transitions while open advice requests are still pending for that case — releasing only when all advice is `received`, `withdrawn`, or `expired`. Status transitions SHALL be append-only audit-trailed.


#### Scenario: Workflow guard blocks case completion while advice pending
@e2e exclude covered by tests/Unit/Service/AdviceServiceCaseReadTest.php::testTheGuardReadsTheRows (phpunit), which proves the guard returns exactly the requested rows; the guard now returns those rows and the caller words the refusal, so the reason text is not asserted there; the page-level block is scenario 'Advice guard on workflow transition'
- **GIVEN** a case with one advice request at status `requested`
- **WHEN** `AdviceService::applyWorkflowGuard($caseId)` is evaluated for a "complete case" transition
- **THEN** the guard SHALL block the transition with the reason "Open advice request — awaiting reply"

#### Scenario: Expire overdue advice
@e2e exclude covered by tests/Unit/Service/AdviceServiceAuthorizationTest.php::testExpireAdviceSavesTheExpiredStatus (phpunit) and tests/Unit/Listener/AdviceTimerFiredListenerTest.php (the engine timer, which replaced AdviceDeadlineJob, calls `expireAdvice()`); nothing asserts the guard release beyond the saved `expired` status
- **WHEN** `AdviceService::expireAdvice($adviceId)` is called for an advice whose deadline has passed
- **THEN** the advice status SHALL transition to `expired` and the parent case workflow guard SHALL release this dependency

### Requirement: AdviceDeadlineJob SHALL send reminders and auto-expire overdue advice

`OCA\Dossiq\BackgroundJob\AdviceDeadlineJob` SHALL run on the Nextcloud BackgroundJob schedule and: (a) dispatch reminders to assigned adviseurs at the configured thresholds before the deadline, (b) call `AdviceService::expireAdvice()` on requests whose deadline has passed without response. The job SHALL be idempotent — duplicate runs SHALL NOT send duplicate reminders for the same threshold.


#### Scenario: Reminder is sent once per threshold
@e2e exclude background job: AdviceDeadlineJob running twice in one threshold window
- **GIVEN** an advice with deadline 3 days away and a 3-day reminder configured
- **WHEN** `AdviceDeadlineJob::run()` runs twice within the same threshold window
- **THEN** the reminder SHALL be dispatched only once

<!-- END retrofit-2026-05-24-advice-management -->

### Requirement: An advice request keeps its kind, subject and outcome

An advice request SHALL be stored in the advice request schema the list reads, with its kind (`intern`/`extern`),
subject and question. An external advisor is an organisation and SHALL NOT be notified as a user. A received advice
SHALL keep its conclusion, text and the conditions checked, and the notification SHALL carry the summary.

#### Scenario: External advice
@e2e exclude covered by tests/Unit/Service/AdviceKindAndOutcomeTest.php::testAnExternalRequestKeepsItsKindAndNotifiesNobody (phpunit)

- **WHEN** a handler asks the Veiligheidsregio for advice
- **THEN** the request is stored with type `extern` and nobody is notified as its advisor

#### Scenario: Received with conditions
@e2e exclude covered by tests/Unit/Service/AdviceKindAndOutcomeTest.php::testReceivingStoresTheOutcome (phpunit)

- **WHEN** the advice is received as positive with conditions
- **THEN** the request keeps the conclusion, the text and the conditions

### Requirement: A handler asks for advice from the case (REQ-ADV-CASE-01)

The case page SHALL hold the card board DqCaseDecisions draws on the Decisions tab: the internal and external advice requested on the case, each with its advisor, when it was asked, its deadline or the date the answer came in, and its state. Ask for advice in the card's title row SHALL record the advisor, internal or external, the subject, the questions and a deadline, linked to the case. An open request SHALL offer Remind. The per-case advice routes SHALL live under `/api/cases/{id}/advice-requests`, with the old `/api/vth/` address answering for one release. An advice request on the personal queue SHALL open its case on the tab with this card.

#### Scenario: Asking for advice with a deadline

- **GIVEN** a case in status "in behandeling"
- **WHEN** the handler asks "Welstand" for advice with deadline 20 November
- **THEN** an advice request SHALL be linked to the case with state "requested"
- **AND** the case's advice card SHALL show it with "antwoord uiterlijk 20 nov" and the state "Open", as the board DqCaseDecisions draws "antwoord uiterlijk 10 okt" with Open
- @e2e tests/e2e/advice-on-the-case.spec.ts

#### Scenario: The answer shows on the case

- **GIVEN** an advice request on a case
- **WHEN** the answer comes in
- **THEN** the case's advice card SHALL show the request as received
- @e2e tests/e2e/advice-on-the-case.spec.ts

#### Scenario: An open request can be reminded
@e2e exclude covered by tests/Unit/Service/AdviceServiceCoverageTest.php::testReminderAsUserAuthorizesThenNotifiesTheAdvisor (phpunit)

- **GIVEN** an open advice request
- **WHEN** the handler chooses Remind
- **THEN** a reminder SHALL be sent to the advisor
- @e2e tests/e2e/advice-on-the-case.spec.ts
