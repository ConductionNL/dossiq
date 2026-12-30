---
status: done
note: >-
  Citizen-portal "Mijn gemeente" delivered inside the host dossiq app (ADR-037).
  Backend services, schemas, controller and the four citizen forms (DocumentList,
  MessagingWidget, BezwaarForm, KlachtForm) are shipped and tested (PHPUnit 46,
  vitest 53, defensive Playwright). The original app-shell/router tasks
  (TASK-ZMP-26, TASK-ZMP-28) are SUPERSEDED by the dossiq manifest-v2 migration
  (menu + routes are declarative in src/manifest.d/50-zaakportaal.json) and were
  not rebuilt. Live-instance items (DigiD/eHerkenning edge session, IP binding,
  full E2E/axe/pentest, n8n fan-out, subsidie via opencatalogi) remain DEFERRED
  with reasons recorded in the archived change tasks.md.
status-note: >-
  2026-07-07 (move-portals-to-portaliq, ADR-046, procest#162): the in-app
  citizen portal VIEWS (MyCases/MijnNotificaties + the four forms) and their
  nav/routes/manifest fragment are RETIRED — the citizen surface moved to the
  shared Portaliq portal as the `citizen` audience of
  PortalContributionProvider (case→portaalSubject, portaalBericht inbox,
  portaalVerzoek + createKlacht). Backend services, /api/portaal/* endpoints and
  the schemas remain (Portaliq reads OpenRegister directly).
---
# zaakportaal-mijngemeente Specification

## Purpose
Zaakportaal ("Mijn gemeente") is a citizen-facing portal, delivered inside the
host dossiq app, that grants authenticated burgers and bedrijven real-time
access to their cases, ACL-filtered documents, status timelines, handler
messaging, and objection (bezwaar) / complaint (klacht) filing — all IDOR-safe
and audit-logged. Authentication (DigiD/eHerkenning, minimum trust level
"substantieel", Machtigen/Ketenmachtiging) is established at the OpenConnector
edge and surfaced as a pseudonymous subject reference; the host app never
accepts or returns a raw BSN/KvK.

## Requirements

### Requirement: DigiD and eHerkenning authentication with Wdo-mandated trust levels

REQ-POR-001: The system SHALL authenticate citizens via DigiD and businesses via eHerkenning, enforcing minimum trust level "substantieel", and SHALL reject lower trust levels and non-supported authentication methods.

#### Scenario: Burger logs in via DigiD
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a burger navigates to mijn.gemeente.nl
- **WHEN** she clicks "Inloggen" and selects "Persoonlijk account (DigiD)"
- **THEN** she is redirected to DigiD login (via OpenConnector)
- **AND** after entering credentials, OpenConnector returns her BSN and `betrouwbaarheidsniveau`
- **AND** if `betrouwbaarheidsniveau >= "substantieel"` (i.e., "substantieel" or "hoog"), a session is created with `ingelogdAls.type = "burger"`, `ingelogdAls.bsn = "123456789"`, and `sessieVerloopt` set to 15 minutes from now
- **AND** she is redirected to "Mijn zaken" overview page

#### Scenario: Low-trust DigiD attempt is rejected
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a user has a DigiD account with `betrouwbaarheidsniveau = "laag"`
- **WHEN** she logs in via DigiD
- **THEN** OpenConnector returns her BSN and trust level to the portal
- **AND** the portal displays an error message: "Je vertrouwensniveau is onvoldoende. Log in via een verificatiemiddel op niveau 'substantieel' of hoger" ("Your trust level is insufficient...")
- **AND** the session is NOT created
- **AND** the attempt is logged to OpenRegister audit trail

#### Scenario: Ondernemer logs in via eHerkenning
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** an ondernemer for "Janssen & Partners B.V." navigates to mijn.gemeente.nl
- **WHEN** he clicks "Inloggen" and selects "Bedrijfsaccount (eHerkenning)"
- **THEN** he is redirected to eHerkenning login
- **AND** after authentication, OpenConnector returns his `kvkNummer`, `vestigingsnummer`, company name, his personal name, and `betrouwbaarheidsniveau`
- **AND** if trust level >= "substantieel-plus", a session is created with `ingelogdAls.type = "bedrijf"`, `ingelogdAls.kvkNummer = "12345678"`, and role stored as `namensPersoon`
- **AND** the session is valid for 15 minutes of inactivity

### Requirement: Session binding to IP and user-agent for security

REQ-POR-002: The system SHALL bind each session token to the client's IP address and user-agent string, and SHALL invalidate the session if either changes.

#### Scenario: Session is bound on creation
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a burger logs in from IP 203.0.113.42 using Safari/Chrome browser
- **WHEN** the session is created
- **THEN** the session JWT includes claims: `ip = "203.0.113.42"`, `userAgent = "Mozilla/5.0 ... Safari/..."`
- **AND** subsequent requests must include the same IP and user-agent in headers

#### Scenario: Request from different IP is rejected
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a burger has an active session from IP 203.0.113.42
- **WHEN** she makes a request from IP 203.0.113.99 (e.g., mobile network changed)
- **THEN** the portal validates the incoming request IP against the session's stored IP
- **AND** the request is rejected with a 403 Forbidden error
- **AND** the session is terminated
- **AND** the user is redirected to login with a message: "Je sessie is verlopen vanwege een IP-verandering. Log alsjeblieft opnieuw in."
- **AND** the mismatch is logged to OpenRegister audit trail

### Requirement: DigiD Machtigen and eHerkenning Ketenmachtiging support

REQ-POR-003: The system SHALL allow a gemachtigde (wettelijk vertegenwoordiger, bewindvoerder, mantelzorger) to log in on behalf of another person using DigiD Machtigen, and SHALL similarly allow professional advisors to act via eHerkenning Ketenmachtiging.

#### Scenario: Mantelzorger logs in via DigiD Machtigen for a dependent
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a mantelzorger has been granted a DigiD Machtigen delegation for burgerBS = 123456789
- **WHEN** she logs in and authorizes the delegation at the DigiD Machtigen challenge
- **THEN** OpenConnector returns: her own BSN (555666777), the dependent's BSN (123456789), `machtigingsType = "mantelzorger"`, `geldig_tot = "2027-04-15"`
- **AND** a session is created with `ingelogdAls.type = "gemachtigde"`, `ingelogdAls.bsn = "555666777"` (the gemachtigde), and a `machtiging` object with the dependent's details
- **AND** when she fetches "Mijn zaken", the portal queries cases where the dependent (123456789) is involved
- **AND** in the UI, she sees a banner: "Ingelogd als [Gemachtigde] namens [Dependent naam] tot [datum]"

#### Scenario: Machtiging restriction by zaaktype
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a gemachtigde's DigiD Machtigen delegation is limited to WMO (social care) cases only
- **WHEN** she logs in and fetches the case list
- **THEN** OpenConnector includes `machtiging.zaaktypeBeperking = ["WMO-aanvraag"]`
- **AND** the portal filters the returned cases to show only those with zaaktype "WMO-aanvraag"
- **AND** if she tries to access a non-WMO case via direct URL (e.g., /cases/zaak-omgeving-123), the portal returns a 403 and logs the unauthorized attempt

#### Scenario: Professional advisor via eHerkenning Ketenmachtiging
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** an accountant acting on behalf of "Janssen & Partners B.V." logs in via eHerkenning Ketenmachtiging
- **WHEN** OpenConnector returns his personal BSN and the company's KvK, plus `machtiging.type = "professionele-bewindvoerder"`
- **THEN** a session is created with both the company KvK and his personal identity
- **AND** when fetching cases, the portal returns cases for that KvK number
- **AND** a UI banner shows: "Ingelogd als [Advisor naam] voor onderneming [Company naam]"

### Requirement: Case overview filtered by BSN or KvK

REQ-POR-004: Dossiq SHALL contribute the resident's case list to the portal as one collection, `CitizenCaseCollection`, scoped to the subject reference of the signed-in resident (or their mandate). The collection never carries a raw BSN or KvK, and it never carries a uuid. Portaliq draws the list; Dossiq decides what is in it.

#### Scenario: Burger sees her cases
@e2e exclude covered by tests/Unit/Portal/PortalCaseDeclarationsTest.php::testAResidentSignedInWithDigidReadsTheirCases and tests/Unit/Portal/PortalContributionProviderTest.php::testTheCaseListDeclaresLabelledColumnsWithoutUuids (phpunit: the case collection is scoped by `portalSubject` and declares its labelled columns without uuids). Returning only the subject's own cases is Portaliq's read of the register with that scope, so it is not asserted here.
- **GIVEN** a burger has two cases in Dossiq, one as aanvrager and one as belanghebbende
- **WHEN** the portal asks the `citizen` contribution for the case collection with her subject reference
- **THEN** both cases are returned, and no case of another subject
- **AND** each row carries exactly the columns of `PortalContributionProvider::CITIZEN_CASE_COLUMNS`: zaaknummer, onderwerp, status, uitkomst, gestart op, uiterlijk klaar op, termijn loopt vanaf and ontvangen buiten kantoortijd

#### Scenario: Ondernemer sees business cases
@e2e exclude covered by tests/Unit/Portal/PortalCaseDeclarationsTest.php::testACompanyOnEherkenningReadsItsCasesBesideProcurement (phpunit: a company reads only the cases filed under its own subject). The register read itself is Portaliq's.
- **GIVEN** an ondernemer signs in for a KvK number and has two cases in Dossiq
- **WHEN** the portal asks for the case collection with the organisation's subject reference
- **THEN** both cases are returned and no case of another organisation

#### Scenario: No cases for a citizen
@e2e exclude no dossiq behaviour to test: an empty list is what the scoped register read answers, and the text for it is Portaliq's (ConductionNL/portaliq#5677).
- **GIVEN** a burger has no cases in Dossiq
- **WHEN** the portal asks for the case collection with her subject reference
- **THEN** the collection is empty
- **AND** the text the resident reads for an empty list belongs to the portal's case-list page, specified in ConductionNL/portaliq#5677, not here

### Requirement: Document access control — only citizen-addressable documents

REQ-POR-005: Dossiq SHALL decide which documents of a case a resident may see, in `PortalCaseDocuments`: a document reaches the resident only when its status is `final` or `archived`, its confidentiality is one the parties to a case may read, and it is the decision or was sent by the organisation. Internal documents are left out entirely, not even as titles.

#### Scenario: Citizen downloads only her documents
@e2e exclude covered by tests/Unit/Portal/PortalCaseDocumentsTest.php::testTheResidentSeesTheDecisionAndWhatWasSentToThem (phpunit: only the final, readable, outgoing documents and the decision are returned).
- **GIVEN** a case has documents that are final and sent by the organisation, and documents that are drafts, `intern` or incoming
- **WHEN** the portal asks for the documents of the case after it proved the case is the resident's
- **THEN** only the final, readable, outgoing documents (and the decision) are returned
- **AND** a draft, an `intern` document and an incoming letter are not returned

#### Scenario: Geadresseerde in bezwaar sees the decision document
@e2e exclude covered by tests/Unit/Portal/PortalCaseDocumentsTest.php::testTheResidentSeesTheDecisionAndWhatWasSentToThem (phpunit: the linked document comes back with `kind: decision` and the decision's date).
- **GIVEN** a resident is the geadresseerde of a decision on a bezwaar case, and a `decisionDocument` links the besluit document to that decision
- **WHEN** the portal asks for the documents of the case
- **THEN** the besluit document is returned with `kind: decision` and the decision's date

#### Scenario: Audit logging of document access
@e2e exclude no dossiq behaviour to test: the download record belongs to Portaliq (ConductionNL/portaliq#5677), and dossiq writes none.
- **GIVEN** a resident downloads a document of her case
- **WHEN** the download is served
- **THEN** the record of that download belongs to the portal that serves the file, specified in ConductionNL/portaliq#5677
- **AND** Dossiq writes no `document-download` record itself

### Requirement: Status timeline visualization with deadline tracking

REQ-POR-006: Dossiq SHALL contribute the public entries of a case as the portal's case timeline (`PortalContributionProvider::caseTimeline`, read through `CaseTimelineInterface`) and the case's deadline fields (`startDate`, `deadline`, `termStartsAt`) in the case collection. Drawing the timeline, the remaining-time bar and the warning colours is the portal's, specified in ConductionNL/portaliq#5677.

#### Scenario: Timeline for active omgevingsvergunning case
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testTheCitizenCaseDeclaresATimeline and ::testTheTimelineIsWhatPublicEntriesAnswers (phpunit: the timeline is exactly the public status entries), and ::testTheCaseListDeclaresLabelledColumnsWithoutUuids for the `deadline` column.
- **GIVEN** a case has public status entries and a `deadline`
- **WHEN** the portal asks for the timeline of the case
- **THEN** the public entries are returned in order, each with its date and public label
- **AND** the case collection carries the case's `deadline`

#### Scenario: Warning when deadline approaches
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testTheCaseListDeclaresLabelledColumnsWithoutUuids (phpunit: the case collection carries `deadline` and the status). The warning is Portaliq's (ConductionNL/portaliq#5677).
- **GIVEN** a case has a `deadline` five days from today and is not completed
- **WHEN** the portal asks for the case
- **THEN** the case collection carries that `deadline` and the case status
- **AND** the warning colour and its text are the portal's, specified in ConductionNL/portaliq#5677

#### Scenario: Deadline exceeded
@e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testTheCaseListDeclaresLabelledColumnsWithoutUuids (phpunit: the case collection carries `deadline` and the status). The overdue indicator and its action are Portaliq's (ConductionNL/portaliq#5677).
- **GIVEN** a case has a `deadline` in the past and is not completed
- **WHEN** the portal asks for the case
- **THEN** the case collection carries that `deadline` and the case status
- **AND** the overdue indicator and the "Vraag om uitleg" action are the portal's, specified in ConductionNL/portaliq#5677

### Requirement: Messaging between citizen and case handler

REQ-POR-007: Citizens SHALL be able to send messages to their case handler, with optional file attachments. Messages SHALL be stored in Dossiq and trigger notifications to the handler; handler replies SHALL surface in the portal.

#### Scenario: Citizen sends a question message
@e2e exclude partly covered by tests/Unit/Portal/PortalContributionProviderTest.php::testCitizenContributionShape (phpunit: the citizen contribution declares the `askAboutCase` and `replyToMessage` actions). Not covered, spec drift: there is no `PortaalBericht` with the fields this scenario lists, no `PUT /messages` and no handler email; the send form moved to Portaliq.
- **GIVEN** burger is viewing case Z/2026/09128 with treatment handler "K. Bakker"
- **WHEN** she clicks "Bericht sturen", types "Kunt u uitleggen wat voorwaarde 3 betekent?", and clicks Send
- **THEN** the portal creates a PortaalBericht with:
  - `zaakId = "zaak-2026-vth-09128"`
  - `verzender = {type: "burger", bsn: "123456789", naam: "M.A. Janssen-de Vries"}`
  - `onderwerp = "Vraag"` (auto-generated or user-specified)
  - `inhoud = "Kunt u uitleggen wat voorwaarde 3 betekent?"`
  - `verzondenOp = now`
- **AND** the message is posted to Dossiq API (PUT /messages)
- **AND** an n8n notification workflow is triggered, sending the handler an email: "Nieuwe vraag van burger op zaak Z/2026/09128"
- **AND** the message appears in the citizen's "Berichten" tab with status "Verzonden op [timestamp]"

#### Scenario: Handler's reply is visible in the portal
@e2e exclude partly covered by tests/Unit/Portal/PortalCaseMessagesTest.php::testTheResidentReadsTheirOwnMessagesOnTheCaseNewestFirst (phpunit: the resident's question and the handler's answer are both returned for the case, newest first, with their direction). Not covered: the notification that the handler has replied.
- **GIVEN** the handler K. Bakker replied to the message within Dossiq (backend system)
- **WHEN** the citizen refreshes the case detail page
- **THEN** the portal queries Dossiq for messages on this case
- **AND** her original message is shown with the handler's reply below it
- **AND** she receives a notification (email or Berichtenbox) saying "Je behandelaar K. Bakker heeft een antwoord gegeven"

#### Scenario: Message with file attachment
@e2e exclude partly covered by tests/Unit/Portal/PortalCaseMessagesTest.php::testTheResidentReadsTheirOwnMessagesOnTheCaseNewestFirst (phpunit: a message comes back with its attachment ids). Not covered, spec drift: the upload, the malware scan and the copy in the audit trail are not dossiq code.
- **GIVEN** a citizen wants to attach a document to her question
- **WHEN** she clicks "Bericht sturen", types a message, clicks "Bijlage toevoegen", selects a PDF file, and sends
- **THEN** the file is uploaded to OpenRegister (via the portal's FileService)
- **AND** the PortaalBericht includes a reference to the uploaded file
- **AND** the file is scanned for malware before being stored (integration with antivirus if configured)
- **AND** a copy is attached to the audit trail

### Requirement: Bezwaar (objection) filing within legal deadline

REQ-POR-008: When a decision is issued, the citizen SHALL be able to file a formal objection (bezwaarschrift) if the deadline (typically 6 weeks after decision) has not passed. The submit SHALL create a bezwaar case in dossiq in the same request, with the contested case and decision as cross-references. No intermediate object SHALL be written.

#### Scenario: Bezwaar form appears when deadline is open
@e2e exclude not covered, spec drift: `BezwaarForm` does not exist in dossiq and nothing derives a bezwaar term of six weeks to show or hide an action; the form moved to Portaliq with the citizen views.
- **GIVEN** case Z/2026/09128 has a decision "Beschikking omgevingsvergunning" issued on 2026-04-02
- **AND** the bezwaarschrifttermijn is 6 weeks, so deadline is 2026-05-14
- **AND** current date is 2026-04-12 (32 days before deadline)
- **WHEN** the citizen opens the case detail
- **THEN** the "Mogelijke acties" section shows a button: "Bezwaar indienen"
- **AND** when clicked, a BezwaarForm opens with:
  - Pre-filled: `contestedCase`, decision title, decision date
  - Fields: Motiveringveld (text area), file upload area for supporting documents
  - A checkbox: "Ik ben het ermee eens dat mijn gegevens voor deze procedure worden gebruikt"

#### Scenario: Bezwaar is submitted within deadline
@e2e exclude partly covered by tests/Unit/Portal/RequestsAreFiledCasesTest.php::testTheRequestsAreTheResidentsBezwaarAndKlachtCases (phpunit: the resident's bezwaar cases are what the requests page lists). Not covered: the deadline check, the confirmation with the case number and term, and the case detail line "Bezwaar ingediend op".
- **GIVEN** case Z/2026/09128 has a decision issued on 2026-04-02 with a bezwaar term until 2026-05-14
- **AND** the citizen fills in the motivering and attaches one document on 2026-04-12
- **WHEN** the citizen sends the bezwaar
- **THEN** a bezwaar case exists before the response returns, with `contestedCase` Z/2026/09128 and the attachment as a case document
- **AND** the confirmation names the bezwaar case number, the received moment, the term start and the deadline
- **AND** the case detail shows "Bezwaar ingediend op 12 april 2026" with the bezwaar case number

#### Scenario: Bezwaar deadline has expired
@e2e exclude not covered, spec drift: no code hides a bezwaar action after a term or shows the expiry message; there is no bezwaar term in the citizen contribution.
- **GIVEN** current date is 2026-05-20 (6 days after the 2026-05-14 deadline)
- **WHEN** the citizen opens the case detail
- **THEN** the "Bezwaar indienen" button is hidden
- **AND** a message says the bezwaar term ended on 14 May, with a link to "Vraag om uitleg"

### Requirement: Klacht (complaint) filing and optional subsidie aanvragen

REQ-POR-009: Citizens SHALL be able to file formal complaints (klacht) independently of any case. The submit SHALL create a case of case type `klacht` in the same request and return its number. Subsidie-aanvragen SHALL be directed to the appropriate application system.

#### Scenario: Klacht intake form
@e2e exclude not covered, spec drift: `KlachtForm` does not exist in dossiq, so the category list and the optional fields are not asserted here; the form moved to Portaliq.
- **GIVEN** a citizen navigates to a standalone "Klacht indienen" form (accessible from the main menu or homepage)
- **WHEN** she selects "Klacht indienen"
- **THEN** KlachtForm opens with fields:
  - `categorie`: dropdown (Bejegening, Doorlooptijd, Communicatie, Medische/Zorgkwaliteit, Andere)
  - `omschrijving`: text area ("Beschrijf je klacht")
  - `betrokkenMedewerker`: optional (name or department of the employee)
  - `aanvullingenVerzenden`: optional checkbox to allow handler to request more info

#### Scenario: Klacht is submitted
@e2e exclude partly covered by tests/Unit/Portal/RequestsAreFiledCasesTest.php::testTheComplaintStartsTheRequestsPage and ::testTheRequestsAreTheResidentsBezwaarAndKlachtCases (phpunit: the requests page lists the resident's bezwaar and klacht cases, and the `createKlacht` action starts the page). Not covered: the status "ontvangen", the receipt mail with the case number and the routing to the complaints coordinator.
- **GIVEN** the klacht form is filled with categorie "Bejegening" and an omschrijving
- **WHEN** the citizen sends it
- **THEN** a klacht case with status "ontvangen" exists before the response returns
- **AND** the confirmation and the receipt mail name that case number
- **AND** the case is routed to the klachtencoördinator

#### Scenario: Subsidie-aanvraag selection
@e2e exclude not covered, spec drift: `SubsidieForm` does not exist in dossiq and nothing queries opencatalogi for subsidies.
- **GIVEN** a citizen navigates to "Subsidie aanvragen"
- **WHEN** the SubsidieForm loads
- **THEN** it queries opencatalogi for available subsidies in the municipality
- **AND** displays a list: "Dakisolatie huiseigenaren 2026", "Monument gevelrenovatie", etc.
- **AND** for each subsidy, a button "Aanvragen" links to either:
  - An external application system URL (gemeente website)
  - An embedded form if available (future phase)

### Requirement: Notification preferences management

REQ-POR-010: Citizens SHALL be able to choose which notification channels (email, Berichtenbox, SMS) and which events (status change, document added, message from handler, deadline reminder) trigger notifications. Berichtenbox MUST always remain active for statutory notifications.

#### Scenario: Citizen disables email notifications
@e2e exclude not covered, spec drift: `PortaalNotificatieVoorkeur` appears nowhere in lib, src or tests, so no preference is stored or patched by dossiq.
- **GIVEN** a citizen navigates to "Instellingen > Notificaties"
- **WHEN** she views her current preferences (email enabled, Berichtenbox enabled)
- **AND** unchecks the "Ontvang e-mailnotificaties" checkbox
- **THEN** the portal submits a PATCH to update PortaalNotificatieVoorkeur with `kanalen.email.actief = false`
- **AND** Dossiq persists this preference
- **AND** a confirmation message displays: "Voorkeur opgeslagen. Je ontvangt voortaan geen e-mailnotificaties meer (behalve wettelijk verplichte berichten)."

#### Scenario: Selective event notifications
@e2e exclude not covered, spec drift: `PortaalNotificatieVoorkeur` appears nowhere in lib, src or tests, so there are no event preferences for a notification workflow to check.
- **GIVEN** the citizen opens the event preferences
- **WHEN** she unchecks "Statuswijziging" but leaves "Bericht van behandelaar" enabled
- **THEN** the portal sends updates:
  - `gebeurtenissen.statuswijziging = false`
  - `gebeurtenissen.berichtVanBehandelaar = true`
- **AND** n8n's notification workflow checks these preferences before sending emails

#### Scenario: Email verification when adding new email address
@e2e exclude not covered, spec drift: `geverifieerd` appears nowhere in lib, src or tests; no verification mail, pending address or seven-day expiry exists.
- **GIVEN** a citizen wants to change her notification email from marja@example.nl to marja.new@example.nl
- **WHEN** she enters the new email and clicks "Opslaan"
- **THEN** the portal sends a verification email to marja.new@example.nl with a link
- **AND** the new email is marked `geverifieerd = false` until she clicks the link
- **AND** the old email remains active for notifications until the new one is verified
- **AND** if she doesn't verify within 7 days, the new email is discarded

#### Scenario: Berichtenbox always active for legal notifications
@e2e exclude not covered, spec drift: the warning text "Berichtenbox is wettelijk verplicht" appears nowhere in lib, src or tests, and no portal preference page exists in dossiq.
- **GIVEN** a citizen disables email and wants to disable Berichtenbox
- **WHEN** she unchecks "Ontvang berichten via Berichtenbox"
- **THEN** the portal shows a warning: "Berichtenbox is wettelijk verplicht voor officiële bekendmakingen (beschikkingen, dwangsommen). Dit kan niet worden uitgeschakeld."
- **AND** the Berichtenbox checkbox remains checked and disabled

### Requirement: Accessibility — WCAG 2.2 AA compliance

REQ-POR-011: The portal MUST meet Web Content Accessibility Guidelines (WCAG) 2.2 Level AA. All interactive elements MUST be keyboard accessible; all information conveyed visually MUST have a text alternative; color contrast MUST meet WCAG standards.

#### Scenario: Keyboard navigation through case list
@e2e exclude not covered, spec drift: the citizen views this scenario describes are no longer in dossiq (`src/registry.js` records that the Zaakportaal "Mijn gemeente" portal moved to Portaliq), so no dossiq page, form or button exists to check; its accessibility is Portaliq's to prove.
- **GIVEN** a citizen uses only a keyboard (no mouse) to navigate the portal
- **WHEN** she presses Tab to navigate through the case list
- **THEN** focus moves visibly through each case row
- **AND** pressing Enter on a case opens the detail page
- **AND** all buttons (Bericht sturen, Bezwaar indienen) are reachable via Tab and activatable via Enter/Space

#### Scenario: Screen reader announces case timeline
@e2e exclude not covered, spec drift: the citizen views this scenario describes are no longer in dossiq (`src/registry.js` records that the Zaakportaal "Mijn gemeente" portal moved to Portaliq), so no dossiq page, form or button exists to check; its accessibility is Portaliq's to prove.
- **GIVEN** a citizen uses a screen reader (NVDA, JAWS, VoiceOver)
- **WHEN** she navigates to the timeline section
- **THEN** the screen reader announces:
  - "Status timeline, 4 steps completed"
  - "Step 1: Ingediend, January 12, 2026, Aanvraag ontvangen"
  - "Step 2: Ontvankelijkheid getoetst, January 15, 2026, Aanvraag is volledig"
  - etc.
  - "Deadline: April 15, 2026, 5 days remaining, on track"

#### Scenario: Sufficient color contrast in timeline
@e2e exclude not covered, spec drift: the citizen views this scenario describes are no longer in dossiq (`src/registry.js` records that the Zaakportaal "Mijn gemeente" portal moved to Portaliq), so no dossiq page, form or button exists to check; its accessibility is Portaliq's to prove.
- **GIVEN** the timeline uses color to indicate status (green = on-track, orange = approaching, red = exceeded)
- **WHEN** measured with a contrast checker (e.g., WebAIM)
- **THEN** all text against colored backgrounds meets WCAG AA minimum contrast ratio of 4.5:1 for text

#### Scenario: Form error messages are associated with inputs
@e2e exclude not covered, spec drift: the citizen views this scenario describes are no longer in dossiq (`src/registry.js` records that the Zaakportaal "Mijn gemeente" portal moved to Portaliq), so no dossiq page, form or button exists to check; its accessibility is Portaliq's to prove.
- **GIVEN** a citizen submits a bezwaarschrift form without filling "Motivering"
- **WHEN** the form validation fails
- **THEN** an error message appears inline near the field
- **AND** the error is programmatically linked to the input via `aria-describedby`
- **AND** the input receives focus with `aria-invalid="true"`
- **AND** a screen reader announces "Motivering, text area, invalid, Veld is verplicht"

### Requirement: NL Design System styling and components

REQ-POR-012: The portal SHALL use NL Design System components (Button, Link, TextInput, Select, etc.) for visual consistency and to align with government digital standards.

#### Scenario: Buttons follow NL Design System
@e2e exclude not covered, spec drift: the citizen views this scenario describes are no longer in dossiq (`src/registry.js` records that the Zaakportaal "Mijn gemeente" portal moved to Portaliq), so no dossiq page, form or button exists to check; its accessibility is Portaliq's to prove.
- **GIVEN** the portal uses buttons throughout (Bezwaar indienen, Bericht sturen, etc.)
- **WHEN** rendered
- **THEN** all buttons match the NL Design System Button component style:
  - Rounded corners, standard padding, NL blue primary color (#007BC7), white text
  - Hover state: darker blue, visible focus indicator (outline)
  - Disabled state: gray background, lower opacity

#### Scenario: Form inputs use NL Design System
@e2e exclude not covered, spec drift: the citizen views this scenario describes are no longer in dossiq (`src/registry.js` records that the Zaakportaal "Mijn gemeente" portal moved to Portaliq), so no dossiq page, form or button exists to check; its accessibility is Portaliq's to prove.
- **GIVEN** forms (bezwaar, klacht, messaging) use text inputs and textareas
- **WHEN** rendered
- **THEN** all inputs use the NL Design System TextInput/Textarea style:
  - Bordered boxes, left-aligned labels, help text below
  - Focus state: blue border + outline
  - Error state: red border + error message

### Requirement: A resident from another EU country logs in with eIDAS (REQ-CRS-40)

The portal SHALL offer login with eIDAS next to DigiD and eHerkenning when a broker offers it. A login below the substantial assurance level SHALL be refused.

Rows: `12.8` (dossiq matrix).

#### Scenario: A low assurance login
@e2e exclude not covered, spec drift: sign-in, trust levels, sessions and mandates moved to the shared Portaliq portal (see the status note). Dossiq has no session or login code: `ingelogdAls`, `sessieVerloopt`, `betrouwbaarheidsniveau`, `zaaktypeBeperking` and `namensPersoon` appear nowhere in lib, src or tests. It only receives a signed `X-Portal-Subject` assertion from Portaliq on its `/api/portal/*` routes, so no dossiq test can hold this scenario.
- **GIVEN** a resident logging in with an eIDAS means at assurance level low
- **WHEN** the broker returns the login
- **THEN** the portal refuses it and says a higher level is needed
