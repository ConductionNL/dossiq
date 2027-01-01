---
status: done
---
# kcc-werkplek-zaaksysteem-bridge Specification

## Purpose
Bridge the KCC-werkplek (contact-center workplek) to the Dossiq zaaksysteem so KCC-medewerkers get real-time case context on every inbound contact: automatic case-voorblad, contactmoment capture with audit trail, one-click quick-actions (status terugkoppelen, nieuwe zaak, klacht registreren, warm doorverbinden), datagedreven belplan-routering, and real-time sentiment detection. Burger is a Nextcloud contact entity (opaque pseudonymous reference, no PII schema, per ADR-022). Dossiq exposes the read/write API; the KCC-werkplek agent UI is rendered by pipelinq.

## Status: partial — residue (cross-app, deferred; not stubbed)
The Dossiq-side core is BUILT and tested: contactmoment capture + immutable case-activity audit, case-voorblad resolution (IDOR-scoped), identificatievragen scoring + threshold linking, quick-actions (status/nieuwe-zaak/klacht/bel-terug), belplan routing + overflow, sentiment scoring + escalation + persistence, doorverbinding record lifecycle with immutable snapshot + recipient-ownership guard, the admin settings UI, and the default seed. The following legs remain because they live in other apps and are not present in this repo:
- **DigiD authentication** (auth-code → validated BSN assertion) → OpenConnector (ZGW/mTLS). Identificatievragen + scoring + linking are built; `resolveFromDigiD()` consumes an already-resolved BSN.
- **SIP/SIPS warm phone transfer + screen-pop** → pipelinq telephony. The doorverbinding record + immutable context snapshot + accept/reject are built; the live SIP leg is not.
- **Live specialist-availability feed** → pipelinq ACD / HR system. The refresh job + stale-record aging + resilience are built; the upstream push is not.
- **KCC-werkplek agent UI** (screen-pop, quick-action dialogs, sentiment banner, specialist picker, klantreis timeline) → pipelinq, by design.
- **IdentificationReviewJob (T17)** — moot: there is no stored `[UNVERIFIED]` burger record under the no-burger-schema design.

## Requirements

### Requirement: Case-voorblad resolves for a burger on inbound contact
On an inbound contact, the system MUST resolve the burger and return a case-voorblad (open zaken, recente contactmomenten, suggested topic) within the configured limits, scoped to the burger's own cases (no IDOR).

#### Scenario: Known burger returns a case-voorblad
@e2e exclude covered by tests/Unit/Service/CaseVoorbladServiceTest.php::testAKnownBurgerGetsCappedCasesAndCappedContactmomenten (phpunit)
- **GIVEN** an authenticated KCC-medewerker
- **WHEN** a contactmoment is created with a resolvable beller-identificatie
- **THEN** `CaseVoorbladService::getCaseVoorblad(burgerId)` returns the burger's open zaken (capped at `max_zaken_voorblad`), recente contactmomenten (capped at `max_contactmomenten_history`), and a suggested topic

#### Scenario: Missing burgerId is rejected, not silently listed
@e2e exclude covered by tests/Unit/Controller/ContactMomentControllerCoverageTest.php::testIndexRequiresABurgerId (phpunit), which also proves nothing is read or recorded
- **GIVEN** an authenticated KCC-medewerker
- **WHEN** `GET /api/contactmomenten` is called without a `burgerId`
- **THEN** the endpoint returns 400 (server-validated; no cross-burger leakage)

### Requirement: Contactmoment capture records an immutable case activity
Every contactmoment and quick-action MUST append a timestamped, immutable entry to the related case `activity` array for audit.

#### Scenario: Status terugkoppelen records an activity on confirm
@e2e exclude covered by tests/Unit/Controller/ContactMomentControllerContractTest.php::testStatusGevenRecordsTheActivityUnderTheSessionEmployeeWhenConfirmed (phpunit)
- **GIVEN** a case with a known status
- **WHEN** `statusGeven` is invoked with `confirm=true`
- **THEN** a `status_given` activity entry (timestamp, medewerker, text) is appended to the case via `ContactMomentService::recordActivity()`

### Requirement: Identificatievragen score gates burger linking
The identificatievragen flow MUST compute a weighted match score and only link the burger (revealing full zaaksinfo) when the score meets the configured threshold; otherwise only openbare zaaksinfo is shown.

#### Scenario: Score below threshold does not link the burger
- **GIVEN** `identification_score_threshold` of 0.8
- **WHEN** `BurgerIdentificationService::startIdentificatievragen()` scores 0.6
- **THEN** no burger reference is linked and the contact is treated as niet-geidentificeerd

<!-- @e2e exclude DigiD OAuth2 handshake is delivered by OpenConnector (ZGW/mTLS); not exercisable from the Dossiq UI -->
#### Scenario: DigiD assertion resolves to a pseudonymous reference
@e2e exclude covered by tests/Unit/Service/BurgerIdentificationServiceTest.php::testDigiDResolutionPseudonymises (phpunit)
- **GIVEN** a DigiD-validated BSN (handshake performed by OpenConnector)
- **WHEN** `BurgerIdentificationService::resolveFromDigiD(bsn)` is called
- **THEN** an opaque `burger:<hash>` reference is returned (no PII stored at-rest)

### Requirement: Quick-actions execute standard KCC handelingen
The system MUST provide server-side quick-actions for status terugkoppelen, nieuwe zaak, klacht registreren and bel-terug, each enforcing case/zaaktype rules.


#### Scenario: Klacht registreren creates a klacht case with statutory deadline
@e2e exclude covered by tests/Unit/Service/QuickActionComplaintFindsAShippedCaseTypeTest.php::testAComplaintIsFiledOnTheShippedAwbChapterNineCaseType and tests/Unit/Service/QuickActionServiceActsTest.php::testAComplaintWithoutTimerIsFortyTwoDaysOut and tests/Unit/Service/QuickActionServiceActsTest.php::testAComplaintIsLinkedToItsCase and tests/Unit/Service/QuickActionServiceActsTest.php::testAFailingLinkIsLoggedNotRaised (phpunit)
- **GIVEN** an unsatisfied caller about an existing case
- **WHEN** `QuickActionService::executeKlachtRegistreren()` runs
- **THEN** a klacht case is created on the shipped case type `klacht-behandeling` (Klacht behandeling, Awb hoofdstuk 9) at its initial status, with a P42D deadline (Awb art. 9:11) and a link to the original case
- **AND** the link is a related case on both sides, the original case being the klacht's subject (aard `onderwerp`); a link the caller may not write is logged and the klacht still stands

#### Scenario: The seeded complaint action names a shipped case type
@e2e exclude covered by tests/Unit/Service/QuickActionComplaintFindsAShippedCaseTypeTest.php::testTheSeededComplaintActionNamesAShippedCaseType (phpunit)
- **GIVEN** a fresh install with the default KCC seed
- **WHEN** the quick action `kcc-qa-klacht-registreren` is read
- **THEN** its `targetCaseType` is `klacht-behandeling`, an identifier the register ships

### Requirement: Datagedreven belplan-routering
Belplannen MUST route a call by zaaktype/vaardigheid to the available specialist with the shortest queue, escalating to a generalist when overflow thresholds are exceeded.

#### Scenario: Routes to the lowest-queue available specialist
@e2e exclude covered by tests/Unit/Service/Kcc/BelplanRoutingServiceTest.php::testRouteCallPicksLowestQueueAvailableSpecialist and ::testRouteCallOverflowsWhenQueueExceedsThreshold (phpunit)
- **GIVEN** a belplan with a vaardigheid match and several specialists
- **WHEN** `BelplanRoutingService::routeCall()` runs
- **THEN** the available specialist with the lowest wachtrij is returned; if all are busy beyond the overflow threshold, a generalist is returned with an escalatie-flag

### Requirement: Realtime sentiment-detectie en escalatie-aanbeveling
The system MUST score contact text against a configurable Dutch trigger-word list and recommend escalation on negative sentiment or serious triggers.

#### Scenario: Serious trigger recommends escalation
@e2e exclude covered by tests/Unit/BackgroundJob/SentimentAnalysisJobWorkTest.php::testUnscoredContactsAreScoredAndEscalationsReachTheCases (phpunit)
- **GIVEN** contact text containing a serious trigger (e.g. "advocaat")
- **WHEN** `SentimentService::analyzeSentiment()` runs
- **THEN** `escalatieAanbevolen` is true and `escalatieLevel` is raised, persisted to a `klantSentiment` object and appended as a case activity by the SentimentAnalysisJob

### Requirement: Warm doorverbinding preserves an immutable context snapshot
A warm doorverbinding MUST capture an immutable context snapshot (bellergegevens, zaken, sentiment, history) and only allow the intended recipient to accept/reject (no IDOR).

#### Scenario: Recipient ownership is enforced on accept
- **GIVEN** a pending doorverbinding addressed to a specialist
- **WHEN** a different user calls accept
- **THEN** the accept is rejected (recipient-ownership guard), preserving the snapshot

<!-- @e2e exclude SIP/SIPS warm phone transfer + screen-pop are delivered by pipelinq telephony; the Dossiq side only records the doorverbinding + snapshot -->
#### Scenario: Warm transfer records the Dossiq-side intent
@e2e exclude covered by tests/Unit/Service/DoorverbindingServiceTest.php::testInitiateWarmTransferSavesAnOpenTransfer (phpunit)
- **GIVEN** a doorverbinding quick-action
- **WHEN** `DoorverbindingService::initiateWarmTransfer()` runs
- **THEN** a doorverbinding record with an immutable context snapshot is created with status pending (the live SIP leg is performed by pipelinq)

### Requirement: KCC integration is configurable from admin settings
An admin MUST be able to configure identification method/threshold, voorblad limits, sentiment trigger words and belplan overflow thresholds from the Dossiq admin settings.

#### Scenario: KCC integration settings render and persist
@e2e exclude covered in part by tests/vitest/adminKccIntegrationControls.spec.js (vitest): the section draws the identification-threshold, voorblad-limit, sentiment trigger-word and both belplan-overflow controls, each saving under a key ConfigKeys keeps; opening the section in a browser and the save round trip through /api/settings are not run here
- **GIVEN** an admin on `/settings/admin/dossiq`
- **WHEN** the KCC-werkplek Integration section is opened
- **THEN** the identification-threshold, sentiment trigger-word, voorblad-limit and belplan-overflow controls render and save through `/api/settings`

### Requirement: Default KCC quick-actions and belplannen are seeded
On install/upgrade the system MUST idempotently seed the default quick-actions and example belplannen.

#### Scenario: Seed is idempotent
- **GIVEN** the KCC schemas are configured
- **WHEN** the seed runs twice
- **THEN** the second run creates no duplicates (all rows skipped by id)

<!-- @e2e exclude Live specialist-availability feed comes from the pipelinq ACD / HR system; the refresh job only ages out stale cache -->

### Requirement: Specialist beschikbaarheid cache stays fresh
The system MUST age out stale `specialistBeschikbaarheid` records so routing never sends a call to a silent specialist.

#### Scenario: Stale records are aged out
@e2e exclude covered by tests/Unit/BackgroundJob/SpecialistBeschikbaarheidRefreshJobWorkTest.php::testOnlyStaleRecordsAreAgedOut (phpunit)
- **GIVEN** a specialistBeschikbaarheid record older than the staleness window
- **WHEN** `SpecialistBeschikbaarheidRefreshJob` runs
- **THEN** the stale record is marked so routing skips it (the authoritative push from pipelinq is cross-app)

### Requirement: A contact moment names its case (REQ-KWZ-11)

Every contact moment logged from a case says which case it is about. The
`contactmoment` schema SHALL carry `case`, a reference to one `case` object,
beside the existing `relatedCases` list. When a contact moment is created
with `case` set and `relatedCases` empty, the service SHALL copy `case` into
`relatedCases`, so the KCC voorblad lists the contact as before.

**Feature tier**: MVP

#### Scenario: A contact logged on the case carries the case
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** a case
- **WHEN** you log a contact from the case page and save it
- **THEN** the saved contact moment SHALL hold the case's id in `case`
- **AND** `relatedCases` SHALL hold that same id

#### Scenario: A KCC write keeps its own list
@e2e exclude The KCC path posts without a page; ContactMomentServiceTest asserts the untouched list.

- **GIVEN** a contact moment posted to the API with two ids in `relatedCases` and no `case`
- **WHEN** the service saves it
- **THEN** `relatedCases` SHALL still hold the two ids
- **AND** `case` SHALL stay empty

### Requirement: The case page lists its contact moments (REQ-KWZ-12)

You read every call, visit and message on the case in one place.
`CaseDetail` SHALL show a Communication list in `case-panels` that holds the
contact moments whose `case` is the open case, newest first, with the
columns date, channel, direction and summary. A case without contact
moments SHALL show that list with an empty state, not hide it.

**Feature tier**: MVP

#### Scenario: The tab lists the case's contacts
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** a case with an inbound phone contact and an outbound e-mail contact
- **AND** another case with one contact of its own
- **WHEN** you open the first case's Communication list
- **THEN** the list SHALL show two rows with their date, channel, direction and summary
- **AND** SHALL NOT show the other case's contact

#### Scenario: Newest first
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** the same case
- **WHEN** you read the list
- **THEN** the contact with the later start time SHALL be the first row

#### Scenario: An empty case still shows the list
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** a case without contact moments
- **WHEN** you open its page
- **THEN** the Communication list SHALL be present
- **AND** SHALL read No contact logged on this case yet

### Requirement: You log a contact from the case (REQ-KWZ-13)

You log a phone call or a visit without leaving the case. `CaseDetail` SHALL
offer a header action Log contact that opens a form over `contactmoment`
asking for the channel, the direction, the start time, the summary and who
called, with the open case passed as the value of `case`. After saving, the
new contact SHALL appear in the Communication tab.

**Feature tier**: MVP

#### Scenario: A logged call shows up in the list
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** a case with no contact moments
- **WHEN** you choose Log contact, pick phone and inbound, write the summary Asked about the hearing date and save
- **THEN** the Communication list SHALL show one row with channel phone, direction inbound and that summary

#### Scenario: The form does not ask for the KCC fields
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** the Log contact form is open
- **WHEN** you read its fields
- **THEN** it SHALL NOT ask for the identification method, the nature or the KCC employee
- **AND** the saved contact SHALL still carry the signed-in user as `kccEmployeeId`

#### Scenario: The form never asks which case
@e2e tests/e2e/case-communication.spec.ts

- **GIVEN** the Log contact form opened from a case
- **WHEN** you read its fields
- **THEN** it SHALL NOT ask which case the contact is about
- **AND** the saved contact SHALL still carry the open case in `case`
