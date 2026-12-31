---
status: done
note: >-
  Implemented and archived 2026-06-13 (change beschikking-generatie). BeschikkingService/BeschikkingGenerationService/BeschikkingController + adapter interfaces (template/signing/archival) + Vue dialogs shipped. Three cross-app integrations remain deferred ([~]): Berichtenbox routing (openconnector), archival ingestion (openregister), PDF/A-3 template engine (docudesk) — each consumed via an adapter interface in dossiq.
---

# beschikking-generatie Specification

## Purpose
Composes a conceptbeschikking from a template + current zaakdata, drives the verleend/geweigerd outcome with prefilled motivation, renders a PDF, attaches it as a `bijlage`, and routes it to the addressee. Dossiq owns composition + workflow; PDF rendering, archival, and Berichtenbox delivery are integrated via adapter interfaces backed by docudesk/openregister/openconnector.

## Requirements

### Requirement: Conceptbeschikking vanuit zaakgegevens samenstellen (REQ-BES-001)

The system SHALL compose a conceptbeschikking from a template (Docudesk) and the current zaakdata (Dossiq), with all required fields prepopulated and missing required fields explicitly marked.

**Feature tier**: V1

#### Scenario: Conceptbeschikking is generated with prefilled fields

- **GIVEN** a WMO case with completed indicatiestelling and the handler clicks "beschikking opstellen"
- **WHEN** the system applies the template `tpl-wmo-toekenning-huishoudelijke-hulp-v4`
- **THEN** a conceptbeschikking SHALL be generated with `geadresseerde`, `omvang`, `ingangsdatum`, and `motivering` automatically filled from case data and indicatiestelling
- **AND** the HTTP response SHALL include the full Beschikking object with `huidigeStatus: ontwerp`

#### Scenario: Missing required fields are marked and block progression

@e2e exclude covered in part by tests/Unit/Service/BeschikkingServiceTest.php::testAFieldTheHandlerMustStillFillIsMarkedRequired (phpunit): a beschikking composed without its motivering or its addressee name comes back with `motivering_required` and `geadresseerde_required` set, and one with both comes back without them. Spec drift, not built: the flags are `motivering_required` and `geadresseerde_required`, not a `_required` mark on the field, and no code refuses a move past `ontwerp` or answers a PATCH to `akkoord` with HTTP 400 for them

- **GIVEN** a required field in the template cannot be filled from zaak data (e.g., motivering must be entered by hand)
- **WHEN** the conceptbeschikking is displayed
- **THEN** the missing field SHALL be visually marked as `_required: true` in the composed beschikking
- **AND** the system SHALL reject any state transition beyond `ontwerp` until the field is manually filled
- **AND** the API response code for a PATCH to `akkoord` without the field SHALL be HTTP 400 with a specific error message listing the missing field

#### Scenario: Composition request includes zaakId and returns templated PDF preview

- **GIVEN** the handler requests composition via `POST /api/beschikkingen` with `zaakId` and optional template overrides
- **WHEN** the request is processed
- **THEN** the system SHALL call Docudesk to render the template, passing all zaakdata as context
- **AND** the response SHALL include `samengesteldeInhoud.bestandId` (Nextcloud file ID), `checksumSha256`, and `paginas` count
- **AND** the system SHALL store the bestand in Nextcloud linked to the case

### Requirement: Mandaatverificatie for akkoordstap (REQ-BES-002)

Before a beschikking can transition from `ontwerp` to `akkoord-mandaat`, the system SHALL verify that the chosen approver is authorized under the current mandaatregeling for the beschikkingType and bedrag.

**Feature tier**: V1

#### Scenario: Non-authorized mandaatlevel is rejected

- **GIVEN** a beschikking for a €18,000 WMO toekenning
- **WHEN** a handler selects a consulent (mandaat-limit €5,000) as akkoordgever
- **THEN** the system SHALL reject the PATCH to `akkoord` with HTTP 403
- **AND** the response SHALL say that the actor does not hold the mandate for this decision, and the beschikking SHALL stay a draft
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testMandaatRejectedWhenOverLimit (phpunit)

#### Scenario: Authorized mandaatlevel is accepted and recorded
@e2e exclude covered in part by tests/Unit/Service/DecisionDocument/DecisionDocumentTest.php::testABeschikkingIsApprovedUnderMandateOrNotAtAll (phpunit): the mandate is checked through the decision type's act, the state becomes `approved-mandate` and the act and allocation are recorded; the actor, the timestamp and the log entry are not asserted there

- **GIVEN** an afdelingsmanager with valid mandaat
- **WHEN** the handler submits PATCH `/api/beschikkingen/{id}/akkoord` with `akkoordDoor: afdelingsmanager-wmo-15`
- **THEN** the system SHALL verify the mandaat via the geldende mandaatregeling
- **AND** the state SHALL transition to `akkoord-mandaat`
- **AND** `mandaatGegeven` SHALL be recorded with regeling-id, niveau, actor, and timestamp
- **AND** a `StateMachineLog` entry SHALL be created

### Requirement: eIDAS-gekwalificeerde elektronische handtekening (REQ-BES-003)

Signing of a beschikking SHALL occur via an eIDAS-qualified Trust Service Provider (TSP), and the signing result SHALL produce a durably stored validation report.

**Feature tier**: V1

#### Scenario: Valid signature is recorded and beschikking transitions to ondertekend
@e2e exclude covered in part by tests/Unit/Service/BeschikkingServiceTest.php::testFilinqsSignedRequestSignsTheDecisionWithItsDocument (phpunit): a concluded signing request moves the decision to `signed`, links the signed document and records the signature; the TSP certificate fields and the log entry's evidence are not asserted

- **GIVEN** the beschikking has status `akkoord-mandaat` and the handler initiates signing
- **WHEN** the TSP flow is invoked via OpenConnector
- **THEN** the handler SHALL authenticate with the TSP (e.g., via KPN or EvidosSign)
- **AND** the signed PDF bytes SHALL be returned with a `validatieRapportId`
- **AND** the system SHALL store the signed PDF in Nextcloud and link it to the beschikking
- **AND** `handtekening.ondertekeningTijdstip`, `certificaatSerienummer`, and `validatieRapportId` SHALL be recorded
- **AND** the state SHALL transition to `ondertekend`
- **AND** a `StateMachineLog` entry SHALL be created with `bewijsMateriaal.soort: tsp-handtekening-rapport`

#### Scenario: Invalid signature blocks transition
@e2e exclude covered in part by tests/Unit/Service/BeschikkingServiceTest.php::testARequestThatEndsUnsignedIsShownAsNotConcluded (phpunit): an expired, declined or cancelled request leaves the decision at `approved-mandate` with no signature and a new request can be asked; the warning to the handler is not asserted

- **GIVEN** the TSP returns an invalid or expired certificate
- **WHEN** the system processes the TSP response
- **THEN** the state SHALL remain `akkoord-mandaat` (no transition)
- **AND** the error SHALL be logged with a warning to the handler
- **AND** the handler SHALL be prompted to retry

### Requirement: A sent beschikking records what the delivery transport answered (REQ-BES-004)

Dossiq holds no delivery code. When the handler sends a signed beschikking, the delivery transport (Integriq) chooses the channel, takes the beschikking and answers with the channel, a message id and the time it sent. Dossiq SHALL store that answer on the decision and SHALL NOT pick MijnOverheid, eHerkenning or print-post itself. When no transport can deliver the beschikking, the send SHALL be refused and the decision SHALL stay signed.

**Feature tier**: V1

#### Scenario: A sent decision records what the transport answered
@e2e exclude covered by tests/Unit/Service/DecisionDocument/DecisionDocumentSendingTest.php::testASentBeschikkingIsStoredWithItsTermAndStartsTheClock (phpunit): a service rule with no rendered surface; the test asserts the decision is stored as `sent` with the channel, message id and time sent that the transport answered

- **GIVEN** a signed beschikking and a delivery transport that takes it
- **WHEN** the handler sends it
- **THEN** the decision SHALL be stored as `sent` with the channel, the message id and the time sent that the transport answered
- **AND** the objection term and its reminder SHALL be set from the day of sending

#### Scenario: A decision no transport takes asks for an address
@e2e exclude covered by tests/Unit/Service/DecisionDocument/DecisionDocumentSendingTest.php::testABeschikkingNoTransportTookIsNotSavedAndStartsNoClock and tests/Unit/Service/DecisionDocument/DecisionDocumentSendRecorderTest.php::testNoChannelAsksForAnAddress (phpunit): a service rule with no rendered surface; the tests assert nothing is saved and no term starts, and that the refusal is `beschikking-no-address` with a sentence asking for an address

- **GIVEN** a signed beschikking that no transport can deliver
- **WHEN** the handler sends it
- **THEN** the send SHALL be refused with `beschikking-no-address`
- **AND** the decision SHALL stay `signed`, with no objection term started

### Requirement: State-machine voor beschikkingsstatus (REQ-BES-005)

The system SHALL enforce a formal state-machine with the sequence: `ontwerp` → `akkoord-mandaat` → `ondertekend` → `verzonden` → `ontvangen-bevestiging` → `gearchiveerd`. Every transition SHALL be logged with actor, timestamp, and evidence material.

**Feature tier**: V1

#### Scenario: Invalid state transition is rejected
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testARefusedTransitionNamesTheAllowedNextStates and tests/Unit/Controller/BeschikkingControllerTest.php::testARefusedTransitionListsTheAllowedNextStates (phpunit)

- **GIVEN** a beschikking with status `ondertekend`
- **WHEN** an attempt is made to jump directly to `gearchiveerd`
- **THEN** the system SHALL reject the transition with HTTP 409
- **AND** the state SHALL remain `ondertekend`
- **AND** the error message SHALL list the allowed next states

#### Scenario: Every transition is logged

- **GIVEN** a beschikking transitions from one state to another
- **WHEN** the transition is processed
- **THEN** a `stateMachineLog` entry SHALL be created for the beschikking (`decisionId`) with, under `overgang`:
  - `van`, `to`, `moment`, `actor`, `actorType`
  - `trigger` (manual | automatic)
  - `evidenceMaterial` (TSP report id, message id, etc.)

@e2e exclude covered by tests/Unit/Service/DecisionMovesLogTest.php::testLogWritesTheTransitionRecord and ::testLogDefaultsToTheSystemActor (phpunit)

### Requirement: Bezwaartermijn-trigger op bekendmakingsdatum (REQ-BES-006)

The system SHALL automatically start a 6-week bezwaar term (per Awb art. 6:7) on the bekendmakingsdatum, schedule a reminder 1 week before expiry, and when a bezwaarschrift is received, automatically link it to the original beschikking.

**Feature tier**: V1

#### Scenario: Bezwaar-termijn is calculated and reminder scheduled
@e2e exclude covered by tests/Unit/Service/DecisionDocument/ObjectionTermDatesTest.php::testADecisionAnnouncedOnTheSecondOfAprilEndsItsTermOnTheFourteenthOfMay (phpunit)

- **GIVEN** a beschikking is delivered with `bekendmakingDatum: 2026-04-02`
- **WHEN** the state transitions to `verzonden`
- **THEN** `bezwaarTermijnEindDatum` SHALL be calculated as `2026-05-14` (6 weeks later)
- **AND** `herinneringDatum` SHALL be set to `2026-05-07` (1 week before end)
- **AND** the decision's remedy term SHALL be bound and run on the case, its breach archiving the decision
- **AND** no `bezwaarTrigger` object SHALL be created; that record and its own timer are retired

#### Scenario: Received bezwaarschrift is linked to the decision

- **GIVEN** a bezwaarschrift is received and registered against a beschikking
- **WHEN** the bezwaar-system processes the input
- **THEN** the original beschikking's `bezwaarOntvangen` flag SHALL be set to `true`
- **AND** the `bezwaarZaakId` SHALL be recorded
- **AND** the remedy term SHALL be completed, so the decision is not archived while the bezwaar is pending

### Requirement: Archiefoverdracht met TMLO/MDTO-metadata (REQ-BES-007)

After the bezwaar term expires (or bezwaar is denied/withdrawn), the beschikking SHALL be automatically consolidated to an immutable archived copy and transferred to the archief (OpenRegister) with complete TMLO or MDTO metadata.

**Feature tier**: V1

#### Scenario: Beschikking is archived after bezwaar-term expiry

@e2e exclude covered in part by tests/Unit/Service/Term/RemedyExpiryActsTest.php::testADeclaredArchiveArchivesTheDecision and tests/Unit/Service/DecisionDocument/DecisionDocumentArchiveTest.php::testAnArchivedBeschikkingCarriesTheArchivesAnswer (phpunit): when the remedy term runs out the declared `archiveDecision` act archives the decision, and archiving ingests it with TMLO-1.2 metadata, records the archive id, the destruction date and the archive time, and moves the status to archived. Not asserted: the daily batch itself and the comparison of the term end date with the run date, which the term capability owns; the state is `archived` in code, `gearchiveerd` in the spec

- **GIVEN** a beschikking with `bezwaarTermijnEindDatum: 2026-05-14` and no bezwaar received
- **WHEN** a daily batch job runs on 2026-05-15
- **THEN** the system SHALL call OpenRegister to ingest the beschikking
- **AND** TMLO-1.2 metadata SHALL be generated based on gemeente-config
- **AND** the state SHALL transition to `gearchiveerd`
- **AND** `archief.gearchiveerdOp`, `archief.archiefId`, and `archief.vernietigingsdatum` SHALL be recorded

#### Scenario: MDTO is used if configured for the gemeente

- **GIVEN** a gemeente is configured to use MDTO instead of TMLO
- **WHEN** the archival job runs
- **THEN** the system SHALL generate MDTO-format metadata instead of TMLO
- **AND** the metadata block SHALL be passed to OpenRegister

### Requirement: Niet-wijzigbare beschikking na ondertekening (REQ-BES-008)

A beschikking with status `signed` or later SHALL NOT be edited substantively; only process
events (delivery, receipt confirmation, bezwaar linking) are allowed.

The freeze SHALL be enforced at the persistence boundary, not in a single service method. Any
write that reaches the object store SHALL be refused, whichever route it arrived on: the
dossiq API, OpenRegister's generic object API, or an import. The stored state decides whether
a write is refused, never the incoming payload.

A refused write SHALL name the successor as the way forward, so a handler who is told no is
also told what to do instead.

**Feature tier**: V1

#### Scenario: Substantive edit is rejected after ondertekend
@e2e exclude covered by tests/Unit/Controller/BeschikkingControllerTest.php::testAnEditAfterSigningIsRefusedWith409AndTheImmutableSentence and tests/Unit/Service/BeschikkingServiceTest.php::testImmutabilityAfterSigning (phpunit)

- **GIVEN** a beschikking with status `signed`
- **WHEN** an attempt is made to modify `rationale` or `decision`
- **THEN** the system SHALL reject the PATCH with HTTP 409
- **AND** the response SHALL say the beschikking is immutable in its current status
  (shipped: "Beschikking is immutable in its current status"; the correction, a
  wijzigingsbeschikking with its own number, is started from the board DqCaseDecisions
  "Correctie starten", and the register lifecycle's own freeze message names it)

#### Scenario: The generic object API is refused the same edit
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone (the freeze is declared on the schema, so OpenRegister refuses it on every route) (phpunit)

- **GIVEN** a beschikking with status `sent`
- **WHEN** a client writes `rationale` through OpenRegister's object API, bypassing the dossiq
  beschikking routes
- **THEN** the write SHALL be refused before the row is changed
- **AND** the stored beschikking SHALL be byte-identical to what it was before the attempt

#### Scenario: A signed beschikking cannot be deleted
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testEveryFrozenStateRefusesDeleteForEveryoneWithTheSuccessorAsTheWayOut (phpunit)

- **GIVEN** a beschikking with status `archived`
- **WHEN** a delete is attempted through any route
- **THEN** the delete SHALL be refused before the row is removed

#### Scenario: Process events stay allowed after signing
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testProcessRecordsStayWritableAfterSigningWhileContentIsFrozen (phpunit)

- **GIVEN** a beschikking with status `signed`
- **WHEN** the dispatch record, the receipt confirmation or the bezwaar link is written
- **THEN** the write SHALL succeed
- **AND** the decision content SHALL be unchanged

#### Scenario: A draft is still editable
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testADraftAndAnApprovedBeschikkingFreezeNothing (phpunit)

- **GIVEN** a beschikking with status `draft` or `approved-mandate`
- **WHEN** `rationale` is modified
- **THEN** the write SHALL succeed

#### Scenario: Wijzigingsbeschikking references the original
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testACorrectionIsANewNumberedSuccessor and ::testTheNumberedSuccessorFitsTheRealSchema (phpunit)

- **GIVEN** a handler decides to correct a signed beschikking
- **WHEN** they issue a wijzigingsbeschikking
- **THEN** a new beschikking SHALL be created that references the original
- **AND** the original SHALL remain signed and unmodified
- **AND** the successor SHALL follow REQ-BES-012 for its number and its chain pointers

### Requirement: Audit-bewijs voor juridische verificatie (REQ-BES-009)

The system SHALL provide an exportable audit-proof package containing all state transitions, mandaat references, TSP validation reports, delivery proofs, and receipt confirmations.

**Feature tier**: V1

#### Scenario: Audit-pakket is exported with all evidence
@e2e exclude covered in part by tests/Unit/Service/DecisionDocument/AuditPacketBuilderTest.php::testThePacketCarriesFiveEntriesWithTheReportLogsAndManifest and tests/Unit/Controller/BeschikkingControllerContractTest.php::testAuditPakketExportsThePacketForTheIdInThePath (phpunit): the ZIP holds the decision, the state-machine log, the validation report, a manifest and a SHA-256 signature entry, and the route exports the id from the path; the archived PDF, the mandaat regeling, delivery proofs and a real PKCS#7 signature are not in the packet, and the zip content-type and download headers are not testable because symfony/http-foundation is absent from the unit-test vendor tree

- **GIVEN** a request to export an audit-pakket for a beschikking
- **WHEN** the handler calls `GET /api/beschikkingen/{id}/audit-pakket` (download-endpoint)
- **THEN** the system SHALL generate a ZIP file containing:
  - The archived PDF (final version)
  - All `StateMachineLog` entries (JSON)
  - The `MandaatRegeling` object (state at time of akkoord)
  - The TSP validatierapport (referenced by ID)
  - Berichtenbox delivery proofs (berichtId, timestamps)
  - Any linked bezwaar-zaak ID
  - A manifest file describing the package contents
- **AND** the ZIP SHALL be cryptographically signed by Dossiq (PKCS#7)
- **AND** the response SHALL include `Content-Type: application/zip` with appropriate download headers

#### Scenario: eIDAS-signature is verifiable in audit-pakket
@e2e exclude covered in part by tests/Unit/Service/DecisionDocument/AuditPacketBuilderTest.php::testWithoutASignatureTheReportIsEmpty (phpunit): the packet carries the validation report id and says no report is available; verifying the certificate chain against the Trust List needs a TSP and is not tested here

- **GIVEN** an audit-pakket for a beschikking
- **WHEN** the TSP validatierapport and the signed PDF are verified
- **THEN** the signature integrality SHALL be confirmed
- **AND** the TSP certificate chain SHALL be verifiable against the Europese Trust List at the time of signing

### Requirement: Templates versiebeheer met effectieve datum (REQ-BES-010)

Beschikking templates in Docudesk SHALL be versioned with an effective date (`ingangsdatum`). The composition of a beschikking SHALL always use the template version that was effective on its bekendmakingsdatum.

**Feature tier**: V1

#### Scenario: Correct template version is selected based on known date
@e2e exclude covered in part by tests/Unit/Service/BeschikkingServiceTest.php::testComposeAsksForTheTemplateVersionInForceOnTheDayOfComposing and ::testComposeStoresTheResolvedTemplateVersion, and tests/Unit/Service/DecisionDocument/FilinqTemplateEngineAdapterTest.php::testResolveVersionAsksFilinqForTheVersionInForceAtTheEndOfTheDate (phpunit): composing asks for the version in force on the day of composing, filinq answers from its version chain, and the answer is stored on the beschikking. Not tested: the choice between version 3 and 4 by `ingangsdatum`, which filinq owns

- **GIVEN** template `tpl-wmo-toekenning-huishoudelijke-hulp` has:
  - version 3 with `ingangsdatum: 2025-01-01`
  - version 4 with `ingangsdatum: 2026-01-01`
- **WHEN** a beschikking is composed on 2026-04-01
- **THEN** version 4 SHALL be used (since 2026-04-01 ≥ 2026-01-01)

#### Scenario: Old beschikking re-issued uses original template version
@e2e exclude spec drift, no test can hold: `BeschikkingService::compose` always asks for the version in force on today's date; it has no `bekendmakingDatum` input, and a correction is composed as a new numbered beschikking, so a re-issue does not use the original template version. The spec needs a decision: let compose take the original bekendmakingsdatum, or drop the scenario

- **GIVEN** a beschikking from 2025 is re-issued (corrected copy)
- **WHEN** the composition occurs with the original `bekendmakingDatum: 2025-06-15`
- **THEN** the system SHALL use template version 3 (valid in 2025), not version 4
- **AND** the beschikking text SHALL be consistent with the original

### Requirement: Data Model for Beschikking (REQ-BES-011)

The Dossiq register SHALL define the `beschikking`, `stateMachineLog` and
`mandateArrangement` entities with all required properties, constraints, and relations per the
data model in design.md.

**Feature tier**: V1

#### Scenario: Beschikking entity is fully queryable

- **GIVEN** a Dossiq instance with seeded beschikkingen
- **WHEN** the system queries `GET /api/beschikkingen?currentStatus=signed`
- **THEN** the response SHALL include all signed beschikkingen with their full payloads

#### Scenario: Immutability of ondertekend beschikking is enforced at schema level
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone + ::testNoContentFieldCarriesAReadOnlyFlag (phpunit)

- **GIVEN** the `beschikking` schema, whose content fields must stay editable while the
  beschikking is a draft
- **WHEN** immutability is enforced
- **THEN** it SHALL be enforced by a guard that reads the stored `currentStatus` at write time
- **AND** it SHALL NOT be expressed as a `readOnly` property flag, because that freezes a
  property from creation onward and would make a draft unwritable

### Requirement: The template seam SHALL say whether a real renderer is behind it

`TemplateEngineAdapterInterface` SHALL be bound from the `beschikking_template_adapter`
app-config key, so an integrator can substitute a renderer without editing dossiq.
When no class is named and filinq is enabled, the seam SHALL bind
`FilinqTemplateEngineAdapter`. When no class is named and filinq is not enabled, the
seam SHALL bind `MockTemplateEngineAdapter` and SHALL log a translated warning that
tells the reader to install filinq. When an administrator names the mock, the seam
SHALL bind it and SHALL log that the mock was chosen. The Integrations page SHALL
carry a Document templates card that reads Live when filinq's adapter is bound and
Simulated when the mock is bound, decided by the same rule the seam uses.

The filinq probe SHALL resolve through `FleetAppId`, never a literal app id. Filinq
renamed from docudesk, both names are in the field, and a hardcoded lookup against the
wrong one returns false and takes the integration dark without erroring.

**Feature tier**: MVP

#### Scenario: Filinq absent, and the warning says to install it
@e2e exclude covered by tests/Unit/AppInfo/AdapterHonestyTest.php::testWithoutFilinqTheMockRunsAndTheWarningSaysInstallIt (phpunit)

- **GIVEN** an instance where filinq is not installed
- **WHEN** the template seam resolves
- **THEN** it SHALL bind the mock
- **AND** the warning SHALL tell the reader to install filinq, then name its adapter class

#### Scenario: Filinq present but no adapter named, and the warning says which
@e2e exclude Same absent surface; asserted by AdapterHonestyTest.

- **GIVEN** an instance where filinq is installed and enabled and `beschikking_template_adapter` is empty
- **WHEN** the template seam resolves
- **THEN** it SHALL bind `FilinqTemplateEngineAdapter`, not the mock
- **AND** no fallback warning SHALL be logged, and the Document templates card SHALL name filinq's adapter as the one that answers

#### Scenario: An administrator chose the mock
@e2e exclude Same absent surface; asserted by AdapterHonestyTest.

- **GIVEN** an instance where filinq is enabled and `beschikking_template_adapter` names `MockTemplateEngineAdapter`
- **WHEN** the template seam resolves
- **THEN** it SHALL bind the mock
- **AND** the warning SHALL say the mock was chosen and name the key to clear

#### Scenario: The card reads what the seam bound

- **GIVEN** filinq enabled and `beschikking_template_adapter` empty
- **WHEN** an administrator opens the Integrations page
- **THEN** the Document templates card SHALL read Live
- **AND** with filinq disabled and the key still empty, the card SHALL read Simulated

### Requirement: The remedy clause is declared on the case type and printed (REQ-DEC-03)

A case type SHALL declare the remedy open against its decisions: the kind,
the term in days, and the body it is lodged with. The decision document
SHALL print that clause from the declaration and SHALL NOT take it from a
document template. Publishing a case type whose decisions carry no remedy
declaration SHALL warn, naming the case type.

#### Scenario: a besluit carries its bezwaarclausule
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** a case type declaring bezwaar, 42 days, at the college
- **WHEN** a besluit is generated
- **THEN** the document SHALL print that kind, that term and that body

#### Scenario: a change in the law is one configuration change
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** two case types sharing a document template
- **WHEN** one declares a different remedy term
- **THEN** its decisions SHALL print the new term
- **AND** the other's SHALL be unchanged

#### Scenario: a missing declaration is warned about
@e2e exclude covered by tests/Unit/Service/RemedyClauseDeclarationTest.php::testTheWarningIsTranslatedWithTheTitleFilledIn (phpunit)

- **GIVEN** a case type whose decisions declare no remedy
- **WHEN** it is published
- **THEN** publication SHALL warn, naming the case type

### Requirement: Sending a decision starts the remedy term (REQ-DEC-04)

Sending a decision SHALL bind a term instance of kind `remedy`, from the
case type's declared remedy term, clocked on the administered working
calendar. Whether a decision is still open to a remedy SHALL be answerable
from the case without arithmetic.

#### Scenario: the bezwaartermijn starts when the besluit goes out
@e2e exclude covered by tests/Unit/Service/DecisionDocument/DecisionDocumentSendingTest.php::testASentBeschikkingIsStoredWithItsTermAndStartsTheClock (phpunit)

- **GIVEN** a case type declaring a remedy term of 42 days
- **WHEN** the besluit is sent
- **THEN** a remedy term SHALL be bound, ending 42 working days later

#### Scenario: is this still open to bezwaar
@e2e tests/e2e/decision-outcomes-on-the-case.spec.ts

- **GIVEN** a decision sent 50 days ago with a 42 day remedy term
- **WHEN** a handler opens the case
- **THEN** it SHALL read that the remedy term has expired

### Requirement: A schema a service resolves SHALL have a configured key

Every OpenRegister schema that dossiq code resolves through an appconfig key SHALL have that
slug registered in the schema slug map and that key in the settings allowlist. A key nothing
writes leaves the service that reads it dead, and a dead service reports no error until a user
calls it.

**Feature tier**: V1

#### Scenario: Every resolved schema key is reconciled
@e2e exclude covered by tests/Unit/Service/Settings/SchemaKeyCoverageTest.php::testEverySchemaKeyIsReconciledOrRecorded (phpunit)

- **WHEN** the schema key reconciler runs after the register is imported
- **THEN** every appconfig key that app code passes to the config resolver SHALL have been
  written with a live schema id

#### Scenario: The beschikking lifecycle resolves its three schemas
@e2e exclude covered by tests/Unit/Service/Settings/BeschikkingLifecycleSchemasResolveTest.php::testTheSchemaIsDeclaredMappedAndAllowed (phpunit)

- **GIVEN** a Dossiq instance with the register imported
- **WHEN** a beschikking, a state machine log entry or a mandate
  arrangement is saved
- **THEN** the save SHALL resolve its schema and succeed
- **AND** it SHALL NOT fail with a not-configured error

### Requirement: A correction is a numbered successor, never an edit (REQ-BES-012)

A handler who must correct a signed beschikking SHALL do so by issuing a new beschikking that
references the one it replaces. The original SHALL remain exactly as it was served.

The successor SHALL carry its own reference number, distinct from the original's, and SHALL
record which beschikking it replaces. The original SHALL record which beschikking replaced it,
so the chain reads in both directions without a query.

A beschikking that has already been replaced SHALL NOT be replaced a second time. The chain is
linear: the correction of a correction succeeds the correction, not the original.

Every beschikking SHALL be numbered when it is composed, as the document series `beschikking`
of the generic capability `numbered-document-series` (REQ-NDS-001 to REQ-NDS-003, decisions 167
and 182): one running number per organisation per calendar year, `B-<year>-<six digits>` unless
the case type configures another prefix. When no number can be reserved the beschikking SHALL NOT
be composed, and the refusal SHALL say the request can be retried.

Who may issue a successor is whoever may change the case the beschikking belongs to.

**Feature tier**: V1

#### Scenario: A correction is issued as a successor
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testTheNumberedSuccessorFitsTheRealSchema and ::testACorrectionIsANewNumberedSuccessor (phpunit)

- **GIVEN** a beschikking with status `sent` and reference `B-2026-000123`
- **WHEN** a handler issues a correction
- **THEN** a new beschikking SHALL be created with `decisionType: amendment`
- **AND** the new beschikking SHALL record the original's id
- **AND** the new beschikking SHALL carry its own reference, the next number of its
  organisation's year, distinct from `B-2026-000123`
- **AND** the original SHALL still read `sent`, with its content unchanged

#### Scenario: The original points forward to its successor
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testACorrectionIsANewNumberedSuccessor (phpunit)

- **GIVEN** a beschikking that has been replaced by a correction
- **WHEN** the original is read
- **THEN** it SHALL name the beschikking that replaced it
- **AND** that pointer SHALL be the only field the freeze allows a successor to write on it

#### Scenario: A withdrawal is a successor too
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testACorrectionIsANewNumberedSuccessor (phpunit)

- **GIVEN** a signed beschikking a handler must withdraw
- **WHEN** an intrekkingsbeschikking is issued
- **THEN** it SHALL be created with `decisionType: withdrawal` and reference the original
- **AND** the original SHALL remain readable in the form it was served

#### Scenario: A superseded beschikking cannot be superseded twice
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testSuccessorRefusals (phpunit)

- **GIVEN** a beschikking that already names a successor
- **WHEN** a second correction of that same beschikking is attempted
- **THEN** the attempt SHALL be refused
- **AND** the refusal SHALL name the successor to correct instead

#### Scenario: A draft is changed, not succeeded
@e2e exclude covered by tests/Unit/Service/BeschikkingServiceTest.php::testSuccessorRefusals (phpunit)

- **GIVEN** a beschikking with status `draft`
- **WHEN** a handler tries to issue a correction of it
- **THEN** the attempt SHALL be refused with HTTP 409
- **AND** the refusal SHALL say to change the draft instead

#### Scenario: Each organisation numbers its own year
@e2e exclude covered by tests/Unit/Service/DocumentSeries/DocumentSeriesNumbererTest.php::testEachOrganisationHasItsOwnRunningNumber and ::testTheNumberRestartsEachYear (phpunit)

- **GIVEN** organisation A has issued `B-2026-000041` and organisation B has issued `B-2026-000007`
- **WHEN** a beschikking is composed on a case of organisation A
- **THEN** it SHALL be numbered `B-2026-000042`
- **AND** organisation B's next beschikking SHALL be numbered `B-2026-000008`
- **AND** on 1 January the next beschikking of either SHALL be numbered `B-<new year>-000001`

#### Scenario: No number, no beschikking
@e2e exclude covered by tests/Unit/Controller/BeschikkingControllerTest.php::testCreateWithoutANumberIs503 (phpunit)

- **GIVEN** the counter cannot be reached
- **WHEN** a beschikking is composed
- **THEN** nothing SHALL be saved
- **AND** the response SHALL be HTTP 503, naming the rule `document-number-unavailable`

#### Scenario: Only a case handler may issue a successor
@e2e exclude covered by tests/Unit/Controller/BeschikkingControllerTest.php::testSuccessorRefusals (phpunit)

- **GIVEN** a user without mutation access on the case of a signed beschikking
- **WHEN** they request a correction of it
- **THEN** the request SHALL be refused with HTTP 403
- **AND** no beschikking SHALL be composed

### Requirement: Generate a document from the case (REQ-BES-012)

You generate a letter without leaving the case. `CaseDetail` SHALL carry a
header action Generate document that runs `DossiqMergeTemplateNode` with the
case as subject and a template picked from the library. When the node's
config names no `targetField`, `MergeTemplateHandler` SHALL store the
rendered result as an `informatieobject` with status draft, direction
outgoing, the signed-in user as author and the template name as title, and
SHALL link it to the case through a `zaakinformatieobject`. On success the
Documents tab SHALL refresh and show the new row. When `targetField` is
present the handler SHALL keep writing into the case field, so existing
flows do not change.

#### Scenario: Generate a letter onto the Documents tab
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** an open case and a library template Ontvangstbevestiging
- **WHEN** you press Generate document, pick Ontvangstbevestiging and confirm
- **THEN** the Documents tab SHALL show a draft row titled Ontvangstbevestiging with direction Outgoing
- **AND** the row's author SHALL be you

#### Scenario: A targetField keeps the old behaviour
@e2e exclude The two handler branches are a PHPUnit test over MergeTemplateHandler; no page exercises targetField.

- **GIVEN** a node config with `templateSlug` and `targetField` set to `motivation`
- **WHEN** the handler runs for a case
- **THEN** the case field `motivation` SHALL hold the rendered text
- **AND** no informatieobject SHALL be created

#### Scenario: A failed render leaves the dossier untouched

- **GIVEN** a template that references a field the case does not have
- **WHEN** the handler runs for the case
- **THEN** it SHALL return a failed ActionResult with the field name
- **AND** no informatieobject and no zaakinformatieobject SHALL be created

### Requirement: The case shows which beschikking was served (REQ-BES-013)

The case page SHALL list every beschikking of the case in issue order, each with its reference
number, and SHALL say for each whether it is in force or which beschikking replaced it. A
beschikking is in force while it names no successor.

**Feature tier**: V1

#### Scenario: The case shows which beschikking was served

@e2e tests/e2e/decision-letter-chain.spec.ts

- **GIVEN** a case with a beschikking and two corrections
- **WHEN** the case is opened
- **THEN** all three SHALL be listed in issue order with their reference numbers
- **AND** each SHALL show whether it is in force or has been replaced

#### Scenario: A correction can be started from a signed beschikking

@e2e tests/e2e/decision-letter-chain.spec.ts

- **GIVEN** a signed beschikking that names no successor
- **WHEN** a handler with mutation access on the case chooses to correct it
- **THEN** a wijzigingsbeschikking SHALL be created as a draft with its own number
- **AND** the list SHALL show the original as replaced by it

### Requirement: A decision template may render through a document vendor (REQ-BG-VENDOR-01)

A decision template SHALL be able to name a vendor engine (SmartDocuments or Xential, as integriq sources), and generating a decision from such a template SHALL send the case data to that vendor through filinq and store the returned document on the case. When the vendor source is unreachable, generation SHALL fail with a message naming the source and SHALL NOT fall back to the mock.

#### Scenario: A decision renders through SmartDocuments

- **GIVEN** a decision template whose engine is `vendor:smartdocuments` and a reachable SmartDocuments source in integriq
- **WHEN** the handler generates the decision on a case
- **THEN** the document returned by SmartDocuments SHALL be stored on the case as the decision document
- @e2e exclude the vendor is an external system; asserted against integriq's mock source in Newman

#### Scenario: An unreachable vendor fails loudly

- **GIVEN** a template on `vendor:xential` and the Xential source down
- **WHEN** the handler generates the decision
- **THEN** generation SHALL fail with "Xential is niet bereikbaar" and no document SHALL be stored
- @e2e exclude the vendor is an external system; asserted in PHPUnit on the adapter

### Requirement: The beschikking lifecycle is declared on the register (REQ-BES-014)

The beschikking schema SHALL declare its states, its permitted transitions, the fields each state freezes and the states that refuse delete in `x-openregister-lifecycle`, and `supersededBy` SHALL be declared `immutable`, so OpenRegister refuses an undeclared move, a content edit after signing, a second successor pointer and a delete of a signed beschikking on every route. dossiq SHALL hold no copy of these rules: it asks OpenRegister which moves a beschikking may make before a side effect, and answers OpenRegister's refusals with its own 409.

#### Scenario: A content edit through the object API is refused by the declaration
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testTheFrozenStatesFreezeExactlyTheContentFieldsForEveryone and tests/Unit/Service/DecisionDocument/FrozenDecisionRefusalTest.php::testAContentEditInAFrozenStateIsTheFreeze (phpunit)

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** an administrator writes `rationale` through OpenRegister's object API
- **THEN** the write SHALL be refused naming `rationale` and the signed state
- **AND** the stored `rationale` SHALL be unchanged

#### Scenario: A process event is still written
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testTheDispatchRecordIsWritableInEveryFrozenState (phpunit)

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** `dispatch` is written through OpenRegister's object API
- **THEN** the write SHALL succeed

#### Scenario: An undeclared move is refused
@e2e exclude covered by tests/Unit/Service/DecisionMovesTest.php::testInvalidTransitionsRejected and tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testTheDeclaredEdgesAreExactlyTheBeschikkingAndDecisionDocumentGraphs (phpunit)

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** `currentStatus` is written as `archived`
- **THEN** the write SHALL be refused and the status SHALL stay `signed`

#### Scenario: The successor pointer is written once
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testTheWriteOnceFieldsAreImmutable and tests/Unit/Service/DecisionDocument/FrozenDecisionRefusalTest.php::testASecondSuccessorPointerIsTheFreeze (phpunit)

- **GIVEN** a beschikking whose `supersededBy` holds a value
- **WHEN** a different value is written
- **THEN** the write SHALL be refused

#### Scenario: A signed beschikking refuses delete on the register
@e2e exclude covered by tests/Unit/Service/DecisionLifecycleDeclarationTest.php::testEveryFrozenStateRefusesDeleteForEveryoneWithTheSuccessorAsTheWayOut (phpunit)

- **GIVEN** a beschikking stored with status `signed`
- **WHEN** it is deleted through OpenRegister's object API, soft or permanently
- **THEN** the delete SHALL be refused with 409 and the successor message, and the beschikking SHALL remain
