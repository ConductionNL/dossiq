---
status: done
---

# case-email-integration Specification

**Status:** partial — all self-contained additive work built and unit-verified (emailTemplate schema + 3 Dutch seeds, EmailTemplateService/Controller/routes, InboundEmailJob + EmailPdfRetryJob, EmailArchivalService, EmailSettings admin surface, EmailTemplateAdmin editor). Residual: pre-existing EmailComposer/EmailThread Vue from `retrofit-2026-05-24-case-management` not yet removed (leaf-first cleanup deferred); live end-to-end verification of NC Mail draft-open, IMAP auto-link, and Docudesk PDF archival deferred pending those cross-app dependencies.

## Purpose
Link every relevant email to its case and surface it on the case detail page (consuming the OpenRegister `email` integration leaf for display/compose/link per ADR-022), archive linked mail as a PDF `caseDocument` for Archiefwet/ZGW compliance, and add the only genuinely case-specific extensions the leaf cannot provide: per-zaaktype email templating, a documented shared-mailbox ingest poller, and shared-mailbox admin settings.

## Requirements

### Requirement: Email display and linking on the case consume the `email` integration leaf

Email correspondence on a `case` MUST be displayed and linked through the OpenRegister `email` integration leaf (NC Mail; provider id `email`, group `comms`, storage `link-table`), per hydra ADR-022 (integrate, don't build), ADR-019 (integration registry), and ADR-024 (app manifest). Dossiq MUST NOT build a parallel email message store, compose dialog, thread view, or link table.

- The `case` schema MUST be registered as a host surface so the leaf's email sidebar tab and `CnEmailCard` widget appear on the case detail page.
- Linking an email to a case MUST use the leaf endpoint `POST /api/objects/{register}/{schema}/{id}/email` with `{mailAccountId, mailMessageId}`; unlink is the leaf's own action.
- Composing/sending an email MUST happen in NC Mail (the leaf is link-only). Dossiq MAY prefill an NC Mail draft from a template, but MUST NOT send mail itself.
- No `emailMessage` or `emailThread` schema, no `EmailComposer.vue`, `EmailThread.vue`, `EmailTab.vue`, or `UnlinkedQueue.vue` MAY be created.

@e2e exclude Leaf display/linking is owned by NC Mail's `email` integration leaf (cross-app); rendering of the leaf tab/widget and the link endpoint cannot be exercised by dossiq UI e2e without NC Mail installed. Reviewer no-parallel-storage scan is a static code check, not a UI surface.

#### Scenario: Linked emails appear via the leaf tab on the case

- **GIVEN** NC Mail is installed and the `email` leaf is registered on the `case` surface
- **WHEN** a case worker opens the case detail page
- **THEN** the leaf's email sidebar tab MUST list emails linked to that case (subject, sender, date) without any dossiq-authored email display component

#### Scenario: Reviewer confirms no parallel email storage or UI
@e2e exclude covered by tests/Unit/Architecture/RetiredSurfacesStayGoneTest.php::testNoParallelEmailStorageOrUi (phpunit)

- **GIVEN** the dossiq codebase after this change
- **WHEN** scanned for `emailMessage`/`emailThread` schemas, `lib/Db/*email*`, `lib/Mapper/*Email*`, or `EmailComposer`/`EmailThread`/`EmailTab`/`UnlinkedQueue` Vue files
- **THEN** no such files SHALL exist; email display, compose, and link flow through the `email` leaf and NC Mail

#### Scenario: Linking uses the leaf link endpoint

- **GIVEN** an email selected for linking to case `ZAAK-2026-000142`
- **WHEN** the link is recorded
- **THEN** it MUST be persisted via `POST /api/objects/{register}/{schema}/{id}/email`, NOT a dossiq-local table

---

### Requirement: The system SHALL provide per-zaaktype email templates as a leaf extension

`emailTemplate` (`schema:DigitalDocument`) MUST be declared in `lib/Settings/dossiq_register.json` as the ONLY new email schema. It is a dossiq extension because NC Mail has no per-zaaktype templating bound to case data. Templates prefill an NC Mail draft; they do NOT introduce a send path.

No custom PHP Entity, Mapper, or database table MAY be created for `emailTemplate`; storage flows through OpenRegister `ObjectService`.

**emailTemplate fields:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `name` | string | Yes | Display name, e.g. `Ontvangstbevestiging` |
| `subject` | string | Yes | Subject pattern with `{{variable}}` placeholders |
| `body` | string (HTML) | Yes | Body with `{{variable}}` placeholders |
| `caseType` | string | Yes | OR reference to `caseType` |
| `variables` | array | No | Variable names present in subject + body |
| `version` | integer | No | Incremented on each edit (starts at 1) |
| `isActive` | boolean | No | Whether selectable (default: true) |

@e2e exclude Schema declaration + enumeration is an OpenRegister config/load-register concern; covered by PHPUnit (EmailTemplateFragmentTest) + OR schema validation, not a dossiq UI surface.

#### Scenario: Template schema loads without errors

- **GIVEN** dossiq is installed and `dossiq_register.json` contains the `emailTemplate` schema
- **WHEN** `openregister:load-register` is executed
- **THEN** the schema MUST be created without validation errors and be accessible via the OR object API

#### Scenario: No emailMessage or emailThread schema is declared
@e2e exclude covered by tests/Unit/Settings/EmailTemplateFragmentTest.php::testNoParallelEmailSchemaInvented (phpunit) and tests/Unit/Architecture/RetiredSurfacesStayGoneTest.php::testNoParallelEmailStorageOrUi (phpunit)

- **GIVEN** `dossiq_register.json` after this change
- **WHEN** its schemas are enumerated
- **THEN** `emailMessage` and `emailThread` MUST NOT be present; linked emails are held in the leaf link-table

---

### Requirement: The system SHALL prefill an NC Mail draft from a template — it SHALL NOT send mail itself

`EmailTemplateService` MUST resolve `{{variable}}` placeholders from case, contact, and caseType data and hand the rendered subject + body to NC Mail as a **draft** (via the configured Mail account). Dossiq MUST NOT operate an SMTP transport.

The method MUST return the list of unresolved variable names so the frontend can highlight them in red; a draft MUST NOT be created containing raw `{{...}}` tokens.

@e2e exclude `EmailTemplateService::prefillDraft` variable resolution, unresolved-name return, and isFinal-reject are backend service logic covered by PHPUnit + the Newman draft-prefill endpoint; opening the actual NC Mail draft is cross-app (NC Mail), not a dossiq UI surface.

#### Scenario: Template variables resolve before prefilling a draft
@e2e exclude covered in part by tests/Unit/Service/EmailTemplateServiceCoverageTest.php::testUnknownPlaceholderStaysAndIsReportedOnce (phpunit): the case number and the assignee resolve in subject and body; the contact salutation variable is not tested here

- **GIVEN** template body `Geachte {{contact.salutation}}, zaaknummer {{case.identifier}}`
- **WHEN** the draft-prefill flow runs for case `ZAAK-2026-000142`
- **THEN** the rendered body MUST contain the actual salutation and identifier — never raw `{{...}}` tokens
- **AND** the email MUST be opened as an NC Mail draft, NOT dispatched by dossiq

#### Scenario: Unresolved variables are returned, not sent blind
@e2e exclude covered by tests/Unit/Service/EmailTemplateServiceCoverageTest.php::testUnknownPlaceholderStaysAndIsReportedOnce (phpunit): a placeholder no key answers stays in the draft and its name is returned once in the unresolved list

- **GIVEN** a template containing `{{case.nonExistentField}}`
- **WHEN** the draft-prefill flow processes it
- **THEN** the method MUST return the list of unresolved names so the frontend highlights them; no draft with raw placeholder tokens MUST be created

#### Scenario: Final-status case blocks the compose action

- **GIVEN** a case with `isFinal: true` on its current status
- **WHEN** a handler views the case detail page
- **THEN** the "Verstuur email" action MUST be disabled with an explanatory message; the draft-prefill endpoint MUST reject the call server-side as well

---

### Requirement: The system SHALL version email templates on edit — old versions are retained, not overwritten

`EmailTemplateService::updateTemplate(templateId, data)` MUST create a **new** `emailTemplate` OR object with `version` incremented. The previous version MUST remain. Overwriting the existing object is forbidden.


#### Scenario: Template update creates new version, old version retained
@e2e exclude covered by tests/Unit/Service/EmailTemplateServiceCoverageTest.php::testUpdateKeepsTheOldVersionAndSavesTheNextOne (phpunit)

- **GIVEN** template `Ontvangstbevestiging` at `version: 1`
- **WHEN** an admin updates the body via `updateTemplate()`
- **THEN** a new `emailTemplate` with `version: 2` MUST be created
- **AND** the `version: 1` object MUST still exist with unchanged content

#### Scenario: Default Dutch templates are seeded per case type
@e2e exclude covered by tests/Unit/Settings/EmailTemplateFragmentTest.php::testSeedObjectsAreWellFormed (phpunit)

- **GIVEN** a newly created case type with no custom templates
- **WHEN** the admin views the templates tab
- **THEN** `Ontvangstbevestiging`, `Informatieverzoek`, and `Besluit` MUST be offered

---

### Requirement: The system SHALL ingest a shared functional mailbox and auto-link to cases — a documented ADR-022 exception

`lib/BackgroundJob/InboundEmailJob.php` MUST be a `TimedJob` (interval from `email_poll_interval`, default 300 s) that ingests a **shared/functional mailbox** (e.g. `zaken@gemeente.nl`) with no per-user NC Mail account owner. This is an explicit ADR-022 § Exceptions case, justified in `openspec/architecture/adr-002-shared-mailbox-poller-exception.md`, because the link-only `email` leaf inherits per-user Mail access and cannot ingest an owner-less mailbox unattended.

The job MUST be scoped strictly to ingest + auto-link, and MUST record every link **through the leaf link endpoint** — NOT a dossiq-local message store. Per run:

1. Connect to the configured shared IMAP mailbox
2. Fetch up to `email_poll_batch_size` (default 50) unread messages from the configured folder
3. Skip messages already linked (check the leaf link-table for the `mailMessageId`)
4. Auto-link by matching `\[([A-Z]+-\d{4}-\d{6})\]` in the **subject header only** against cases scoped to the current organization
5. Record the link via `POST /api/objects/{register}/{schema}/{id}/email`
6. Move processed messages to the "Processed" IMAP folder
7. Leave unmatched messages in the mailbox (manual linking remains a leaf affordance — no dossiq queue)
8. Catch all exceptions without rethrowing; log via `LoggerInterface`

@e2e exclude `InboundEmailJob` is a headless TimedJob ingesting a live IMAP mailbox and writing via the NC Mail leaf endpoint (cross-app); it has no dossiq UI surface. Auto-link/skip/no-queue behaviour and the ADR-022 exception doc are covered by PHPUnit + the static ADR check.

#### Scenario: Subject-tagged inbound email auto-links via the leaf
@e2e exclude covered in part by tests/Unit/Service/CaseEmailMatchServiceTest.php::testASubjectMatchLinksWithoutReadingTheBody and ::testTheLinkNamesTheCaseTheAccountAndTheMessage (phpunit): a case number in the subject links the mail to that case through the leaf, naming the case, the account and the message; the matching runs per opted-in user mailbox in CaseEmailMatchService, not in an InboundEmailJob over a shared mailbox

- **GIVEN** a shared-mailbox email with subject `[ZAAK-2026-000142] Vraag over mijn vergunning`
- **WHEN** `InboundEmailJob` runs and the regex matches case `ZAAK-2026-000142`
- **THEN** the email MUST be linked to that case via the leaf link endpoint, NOT stored in a dossiq `emailMessage` object

#### Scenario: Already-linked message is skipped
@e2e exclude covered by tests/Unit/Service/CaseEmailMatchServiceTest.php::testAnAlreadyLinkedMailIsNotLinkedTwice and ::testARerunOverTheSameMailMakesNoNewLinks (phpunit): a mail already linked to its case makes no second link, and a second run over the same mail links nothing

- **GIVEN** a `mailMessageId` already linked to a case in the leaf link-table
- **WHEN** `InboundEmailJob` encounters the same message during polling
- **THEN** it MUST NOT create a duplicate link; the job MUST continue processing remaining messages

#### Scenario: Unmatched email is left for the leaf's manual link affordance
@e2e exclude covered by tests/Unit/Service/CaseEmailMatchServiceTest.php::testAMailWithoutACaseNumberIsLeftAlone (phpunit): a mail with no case number is not searched against, links nothing and creates no object of its own

- **GIVEN** a shared-mailbox email with no recognizable case tag
- **WHEN** `InboundEmailJob` processes it
- **THEN** dossiq MUST NOT create an app-local unlinked queue; the message remains linkable via the leaf tab's "Link existing email"

#### Scenario: Exception is documented per ADR-022

- **GIVEN** this requirement ships a server-side poller
- **WHEN** a reviewer checks the ADR-022 exception discipline
- **THEN** `openspec/architecture/adr-002-shared-mailbox-poller-exception.md` MUST exist, reference ADR-022, and scope the exception to shared-mailbox ingest + auto-link only

---

### Requirement: The system SHALL archive linked emails as PDF `caseDocument` via Docudesk

When an email is linked to a case (by the shared-mailbox poller or manually via the leaf), `EmailArchivalService` MUST convert it to PDF via the existing Docudesk integration and register the PDF as a `caseDocument` linked to the case, for Archiefwet / ZGW informatieobject compliance. The leaf does not archive; this is a dossiq extension that reads the linked message's metadata via NC Mail.

`pdfStatus` tracks state: `pending` → `completed` or `failed`. Conversion is synchronous for messages ≤ 5 MB; asynchronous for larger. `EmailPdfRetryJob` (every 15 min) retries `pdfStatus: failed` up to 3× with exponential backoff (15 min, 1 h, 4 h).

@e2e exclude PDF archival + retry run via `EmailArchivalService`/`EmailPdfRetryJob` against the Docudesk integration (cross-app, headless background jobs); no dossiq UI surface. Covered by PHPUnit and live cross-app verification.

#### Scenario: Docudesk failure does not block linking

- **GIVEN** Docudesk is temporarily unavailable
- **WHEN** an email is linked to a case
- **THEN** the leaf link MUST still be recorded
- **AND** the archival MUST be marked `pdfStatus: failed` and queued for retry

#### Scenario: Retry job re-attempts failed conversions

- **GIVEN** three archival records with `pdfStatus: failed`
- **WHEN** `EmailPdfRetryJob` runs and Docudesk is available
- **THEN** all three MUST be retried; successful conversions MUST set `pdfStatus: completed` and register a `caseDocument`

---

### Requirement: The system SHALL expose template and shared-mailbox-settings operations through a controller, before the SPA catch-all

`lib/Controller/EmailTemplateController.php` is an authenticated Nextcloud controller (`@NoAdminRequired` on all methods). It MUST expose ONLY template CRUD, draft-prefill, and shared-mailbox settings — and MUST NOT expose email send/list/link/unlink (those are the leaf's). Endpoints:

| Method | Path | Handler |
|--------|------|---------|
| `GET` | `/api/casetypes/{caseTypeId}/email-templates` | `listTemplates` |
| `POST` | `/api/casetypes/{caseTypeId}/email-templates` | `createTemplate` |
| `PUT` | `/api/email-templates/{templateId}` | `updateTemplate` |
| `POST` | `/api/cases/{caseId}/email-templates/{templateId}/draft` | `prefillDraft` |
| `GET` | `/api/settings/email` | `getSettings` |
| `PUT` | `/api/settings/email` | `saveSettings` |
| `POST` | `/api/settings/email/test-imap` | `testImap` |

All routes MUST be registered in `appinfo/routes.php` BEFORE the Vue SPA catch-all per ADR-003.

@e2e exclude Controller endpoint routing + the absence of send/link routes are API/route-registration concerns covered by Newman + the route-reachability gate, not a dossiq UI surface.

#### Scenario: API routes resolve before SPA catch-all
@e2e exclude covered in part by tests/Unit/Architecture/CaseEmailRoutesStayInTheLeafTest.php::testTheTemplateListRouteResolvesToTheTemplateController (phpunit): the template list route is registered and names `emailTemplate#listTemplates`. Not tested: the dispatch order against the SPA fallback, which is a Newman concern

- **GIVEN** `GET /index.php/apps/dossiq/api/casetypes/{caseTypeId}/email-templates` is requested
- **WHEN** Nextcloud dispatches the request
- **THEN** it MUST be handled by `EmailTemplateController::listTemplates()`, not the Vue SPA fallback

#### Scenario: No bespoke email send/link endpoints are registered
@e2e exclude covered in part by tests/Unit/Architecture/CaseEmailRoutesStayInTheLeafTest.php::testNoBespokeEmailListLinkOrSmtpTestRouteIsRegistered (phpunit): no route of appinfo/routes.php lists, links, discards or tests mail under the paths the scenario names (mutation-checked: adding `POST /api/cases/{caseId}/emails` fails it). The outbound `/api/email/{caseId}/send` routes are a different path and are not covered by this scenario

- **GIVEN** `appinfo/routes.php` after this change
- **WHEN** its routes are enumerated
- **THEN** there MUST be no `POST /api/cases/{caseId}/emails`, `/api/emails/unlinked`, `.../link`, `.../discard`, or `.../test-smtp` routes; those are the leaf's responsibility

---

### Requirement: The system SHALL provide `EmailTemplateAdmin.vue` for per-case-type template CRUD

`EmailTemplateAdmin.vue` (in `CaseTypeDetail.vue`) MUST:

- List templates for the current case type
- Provide a create/edit form with subject/body fields and a variable sidebar grouped by source (case/contact/caseType) with click-to-insert
- Show a live preview with unresolved variables highlighted in red

It MUST import from `@conduction/nextcloud-vue` (ADR-004) and route all user-visible strings via `t(appName, 'text')`. No bespoke compose/thread/queue components are introduced.

#### Scenario: Unresolved variable highlighted in live preview


- **GIVEN** template body containing `{{case.nonExistentField}}`
- **WHEN** the admin views the live preview in `EmailTemplateAdmin.vue`
- **THEN** the placeholder MUST be rendered with a red background highlight and a warning listing unresolved names

#### Scenario: Composer is the leaf / NC Mail, not a dossiq component

@e2e exclude The NC Mail draft this scenario requires is not built. The case
email tab's draft action calls POST /api/cases/{caseId}/email-templates/{templateId}/draft,
and EmailTemplateService::prefillDraft only returns the rendered subject and body:
nothing in lib/ creates an NC Mail draft or returns the `draftUrl` the tab would
open, so the compose flow opens nothing to assert. The test that cited this
scenario checked admin-settings buttons instead. Cite it again once the Mail
draft handoff lands.

- **GIVEN** a handler clicks "Verstuur email" on a case
- **WHEN** the compose flow opens
- **THEN** it MUST open an NC Mail draft (optionally prefilled from a template), NOT a dossiq-authored `EmailComposer.vue`

---

### Requirement: The system SHALL provide admin settings for the shared mailbox only

`lib/Settings/EmailSettings.php` registers a Nextcloud admin settings section. `src/views/settings/EmailSettings.vue` MUST render ONLY:

- **Shared-mailbox IMAP**: host, port, encryption, username, password (masked), folder (default: INBOX)
- **Transport / source selector**: which NC Mail account or functional mailbox is the case-correspondence source
- **"Test connection" button** calling `POST /api/settings/email/test-imap`

Per-user SMTP/IMAP is NOT configured here — NC Mail owns user accounts. The shared-mailbox password is stored via `IAppConfig` with `setSensitive(true)` and MUST NOT appear in API responses in plaintext (return `***`). Layout follows ADR-004: `CnVersionInfoCard` first, then `CnSettingsSection`.

#### Scenario: Saved shared-mailbox password not returned in plaintext

@e2e exclude Password masking is an API response contract (`GET /api/settings/email` returns `***`) covered by Newman + PHPUnit; sensitive storage is verified by EmailTemplateFragmentTest. Not assertable as a dossiq UI surface (the field is a password input).

- **GIVEN** an admin saves shared-mailbox IMAP credentials
- **WHEN** `GET /api/settings/email` is called
- **THEN** the response MUST contain `"imap_password": "***"`, not the actual password

#### Scenario: No per-user SMTP send configuration is exposed

- **GIVEN** the admin email settings page
- **WHEN** the admin views the form
- **THEN** there MUST be no SMTP-send credential fields; outbound mail is sent via NC Mail

---

### Requirement: The system SHALL include seed data for the `emailTemplate` schema in `dossiq_register.json`

Per ADR-001, `dossiq_register.json` MUST include realistic seed `emailTemplate` objects using the `@self` envelope (3 templates: `Ontvangstbevestiging`, `Informatieverzoek`, `Besluit` as defined in `design.md`). No `emailMessage`/`emailThread` seeds — linked emails live in the leaf link-table, populated at runtime. Seed loading MUST be idempotent — slug-matched objects are not duplicated.


#### Scenario: Seed templates load idempotently
@e2e exclude covered in part by tests/Unit/Settings/EmailTemplateSeedsCarryAUniqueSlugTest.php (phpunit): every shipped emailTemplate seed carries a slug and no two share one, which is the key a second load matches on; that the second load then skips them is OpenRegister's load-register and is not run here

- **GIVEN** `openregister:load-register` has already run once
- **WHEN** it runs again with `force: false`
- **THEN** no duplicate `emailTemplate` objects MUST be created; slug-matched objects are skipped

#### Scenario: Seed templates appear in the draft-prefill selector
@e2e exclude covered in part by tests/Unit/Settings/EmailTemplateSeedsFillThePrefillSelectorTest.php::testTheThreeStarterTemplatesAreActiveAndShareACaseType (phpunit): the three seeds are shipped active on one case type, which is what the selector's active-by-case-type read lists; opening the selector itself is a browser step

- **GIVEN** the seed data is loaded and a case of the matching `caseType` is open
- **WHEN** a handler opens the template selector to prefill a draft
- **THEN** `Ontvangstbevestiging`, `Informatieverzoek`, and `Besluit` MUST appear

### Requirement: dossiq answers every message integriq offers it

dossiq SHALL listen for integriq's message-received event and SHALL write
an outcome into its result slot for every message: `linked` when the
message names a case, `created` when the fallback rule applies, and
`declined` with a reason otherwise. dossiq SHALL NOT leave the slot
unanswered, because on integriq's side silence and a decline land in the
same place and only one of them is a decision somebody made.

#### Scenario: A message naming a case is linked to it
@e2e exclude a cross-app event with no browser gesture; covered by MessageReceivedListenerTest over a doubled event

- **GIVEN** an incoming message whose detected reference names case 2026-114
- **WHEN** integriq offers it
- **THEN** dossiq SHALL file it on that case
- **AND** the event result SHALL read `linked`

#### Scenario: A message nobody can place is declined in words
@e2e exclude covered by tests/Unit/Listener/MessageReceivedListenerTest.php::testAMessageWithNoReferenceGetsItsOwnSentence (no reference, no fallback: outcome `declined`, the reason in dossiq's intake log) (phpunit)

- **GIVEN** an incoming message with no reference and no fallback case type
- **WHEN** integriq offers it
- **THEN** the event result SHALL read `declined`
- **AND** the reason SHALL be recorded where a handler can read it

The reason goes in dossiq's OWN intake log rather than on the event, and
that is measured rather than chosen: integriq's `setOutcome()` takes an
outcome and an object reference and has no slot for a reason at all. The
intake log entry is written before the slot is answered, and it is the
surface a handler opens anyway.

An internal failure SHALL leave the slot empty rather than declining. That
is the one silence this requirement allows: after a crash no decision was
made, and writing `declined` would be this app claiming a judgement it
never reached.

#### Scenario: The same message offered twice is filed once
@e2e exclude a duplication guard over the intake log; covered by the listener test

- **GIVEN** a message already filed through the mailbox poll
- **WHEN** integriq offers the same message id
- **THEN** it SHALL NOT be filed a second time
- **AND** the event result SHALL still be answered

### Requirement: A handler files a logged message on a case they pick

The mail intake log SHALL offer File on a case on every entry, behind the
intake role. The act SHALL take the case and a reason, SHALL be refused
when the caller may not read that case, and SHALL record who overrode the
automatic match. The automatic match SHALL keep deciding first: this act
records one person's correction and SHALL NOT change the matching rules.

#### Scenario: A wrongly matched message is moved to the right case

- **GIVEN** a logged message filed on case 2026-090 by the matcher
- **WHEN** a handler with the intake role files it on case 2026-114 with a reason
- **THEN** the message SHALL appear on case 2026-114
- **AND** the log entry SHALL name the handler and the reason

#### Scenario: A case the caller may not read is refused
@e2e exclude an authorization branch driven from the API; covered by the MailIntakeController guard test

- **GIVEN** a handler with the intake role and no access to case 2026-200
- **WHEN** they file a message on it
- **THEN** the response SHALL be 403
- **AND** the message SHALL stay where it was

#### Scenario: A new case is made from an inbox message
@e2e exclude needs a logged inbox message, which only a mail server and the intake sweep produce; covered by tests/vitest/newCaseFromMessageDialog.spec.js

- **GIVEN** a message in the inbox that belongs to no case
- **WHEN** a handler with the intake role chooses New case on it
- **THEN** the New case dialog SHALL open with the subject as the title, the text as the description and email as the intake channel
- **AND** once the case is made the message SHALL be filed on it with the sender as a party
- **AND** the new case SHALL open

### Requirement: A saved mail file is parsed by integriq and filed as a message

A `.eml` or `.msg` file on a case SHALL be readable as a message. dossiq
SHALL hand the bytes to integriq's import endpoint and file the message it
returns on the case, keeping the original file beside it. dossiq SHALL
carry no mail parser of its own, because two parsers are two answers to one
question. An instance without integriq SHALL keep the file and say the
message could not be read.

dossiq reaches integriq's reader IN PROCESS rather than over the import
endpoint. The endpoint is that same parser behind a session and a multipart
upload, and calling it from PHP would mean forwarding the caller's session
to our own server; the parser class is resolved through the fleet app id
instead, under whichever namespace this instance's integriq has.

#### Scenario: An Outlook message dropped on a case becomes readable

- **GIVEN** a case and a saved `.msg` file
- **WHEN** a handler picks Read as a message on that row
- **THEN** the case SHALL show the message with its subject, sender and date
- **AND** the original `.msg` SHALL still be in the case folder, unmoved

#### Scenario: A file that is not a message is refused rather than filed
@e2e exclude covered in part by tests/Unit/Service/Email/SavedMailImportTest.php::testAParserThatThrowsKeepsTheFile and ::testAnEmptyFileIsRefusedBeforeIntegriqIsAsked (phpunit): a file the parser cannot read, or an empty one, files nothing on the case and the answer says it could not be read as a message. Not tested: the notice shown to the handler

- **GIVEN** a row that is not a saved mail file
- **WHEN** a handler picks Read as a message on it
- **THEN** nothing SHALL be filed on the case
- **AND** the handler SHALL be told there is no message in it to read

#### Scenario: Without integriq the file is kept and the reason is given
@e2e exclude covered by tests/Unit/Service/Email/SavedMailImportTest.php::testWithNoIntegriqTheFileIsKeptAndTheReasonIsRecorded (phpunit)

- **GIVEN** an instance with no integriq installed
- **WHEN** a handler reads a `.eml` file as a message
- **THEN** the file SHALL remain on the case unchanged
- **AND** the handler SHALL be told the message could not be read and why

### Requirement: Every placeholder a shipped template names is answered (REQ-MAIL-20)

Every `{{placeholder}}` in every template dossiq ships — in
`EmailTemplateService::DEFAULT_TEMPLATES` and in every `emailTemplate` seeded by
a register fragment — SHALL be a key `EmailTemplateService::buildVariableMap()`
returns for a case.

The check SHALL derive both sets from source: the placeholders by reading the
templates, and the answerable keys by calling the map. A list of expected names
written into the test is a third copy of the same knowledge and would have
drifted with the other two.

The check SHALL ask `collectUnresolved()` rather than re-implement the match, so
it cannot disagree with the renderer it protects.

The deprecated aliases of REQ-MAIL-21 SHALL be SUBTRACTED from the answerable
set before a shipped template is checked. Without that subtraction the check
passes on a shipped body carrying `{{behandelaar}}`, which is to say it would
wave the original defect straight through: measured, reintroducing it reddens
nothing until the aliases are removed from the comparison.

#### Scenario: A shipped template names only answerable keys
@e2e exclude covered by tests/Unit/Service/TemplatePlaceholdersTest.php::testEveryShippedPlaceholderIsAnswerable, ::testTheGateCanFail and ::testBothSetsWereActuallyRead (phpunit)

- **GIVEN** every template dossiq ships
- **WHEN** its placeholders are compared with the keys the variable map answers
- **THEN** every placeholder SHALL be answerable
- **AND** a template that names an unanswerable key SHALL fail, naming the template and the key

#### Scenario: The gate is shown able to fail
@e2e exclude structural; a template carrying a deliberately unknown name is asserted to be reported by `collectUnresolved()`

- **GIVEN** a template naming a placeholder the map does not answer
- **WHEN** the check runs
- **THEN** it SHALL report that placeholder

### Requirement: The map answers the pre-rename names (REQ-MAIL-21)

`buildVariableMap()` SHALL answer `startDatum`, `einddatum` and `behandelaar`
with the same values as `startDate`, `endDate` and `handler`.

These are the names the shipped templates carried from 2026-06-11, and they are
in the bodies administrators have been editing since. An instance that upgrades
SHALL see its stored templates work again without anyone editing them, because
a migration that rewrote a stored body would be editing somebody's letter.

The catalogue returned by `getAvailableVariables()` SHALL list only the
canonical names. The aliases are a door out of the past, not a second
vocabulary: a template authored after this change SHALL be offered `handler` and
never `behandelaar`.

#### Scenario: A template stored before the rename renders again
@e2e exclude covered by tests/Unit/Service/EmailTemplateServiceCoverageTest.php::testATemplateStoredBeforeTheRenameRendersWithNoPlaceholderLeft (phpunit): a stored body carrying {{behandelaar}} renders the assignee's name, no {{ remains in subject or body, and nothing is reported unresolved

- **GIVEN** a stored template body carrying `{{behandelaar}}`
- **WHEN** it is rendered against a case with an assignee
- **THEN** the assignee's name SHALL appear
- **AND** no `{{` SHALL remain in the rendered text

#### Scenario: The editor offers the canonical name only
@e2e exclude unit; same file

- **WHEN** the variable catalogue is read
- **THEN** it SHALL contain `handler`
- **AND** it SHALL NOT contain `behandelaar`

### Requirement: A mail connected to a case from Nextcloud Mail is filed on it

When a save adds a mail to a case's linked mail ids (OpenRegister's Mail panel
connects a mail as `<accountId>/<messageId>`), dossiq SHALL file that mail on
the case after the save: the message itself as an `.eml` document of type
`E-mail` and each attachment as a document of type `Bijlage`, both incoming,
each with its file in the case's folder and its join to the case. The sender
SHALL be the documents' correspondent when a party of the case holds that
address. The message SHALL be read as the person who connected it, from their
own account, message and folder only. Filing SHALL NOT block or undo the
connection, and a mail the case already had SHALL NOT be filed again.

#### Scenario: A handler files a mail with its attachment on an existing case

- **GIVEN** a mail "Aanvulling op mijn vergunningaanvraag" with the attachment bouwtekening.pdf in the handler's own Mail account
- **AND** case 2026-4836 the handler may update
- **WHEN** the handler connects the mail to the case from the Mail panel
- **THEN** the case's dossier SHALL list "Aanvulling op mijn vergunningaanvraag.eml" as an incoming `E-mail`
- **AND** it SHALL list "bouwtekening.pdf" as an incoming `Bijlage`

#### Scenario: A case made from a mail holds the mail once

- **GIVEN** a mail with the attachment bouwtekening.pdf in the handler's own Mail account
- **WHEN** the handler makes a case from it with "+ New case from this mail" in the Mail panel
- **THEN** the panel SHALL connect the mail to the new case
- **AND** the new case's dossier SHALL list the mail's `.eml` and "bouwtekening.pdf", each exactly once

#### Scenario: Somebody else's mail files nothing
@e2e exclude covered by tests/Unit/Service/Email/ConnectedMailFilingTest.php::testAMailThePersonMayNotReadFilesNothing (phpunit)

- **GIVEN** a reference naming a mail account or message that is not the signed-in person's
- **WHEN** it is connected to a case
- **THEN** no document SHALL be written on the case

#### Scenario: A mail already on the case is not filed again
@e2e exclude a save-diff branch; covered by CaseMailConnectedListenerTest::testNothingElseIsFiled

- **GIVEN** a case that already carries mail `7/42`
- **WHEN** the case is saved again with the same mail ids
- **THEN** nothing SHALL be filed

### Requirement: An accepted inbound mail is filed on its case as the message itself

When the shared-mailbox intake accepts a message for a case, the system SHALL file the message's raw source on that
case as an incoming document of type `E-mail` named after its subject (`<subject>.eml`, format `message/rfc822`), with
the party holding the From address as its sender, through the same writer the Documents tab uses. The `caseDocument`
row the archive keeps SHALL link that document. A message without a source SHALL write no `caseDocument` row.

@e2e exclude The intake is a headless background job reading a live IMAP mailbox; covered by PHPUnit and the live
task of the archived change 2026-12-02-inbound-mail-files-the-message-on-its-case.

#### Scenario: a reply naming its case lands in the dossier
@e2e exclude covered by tests/Unit/Service/Email/InboundMessageDocumentTest.php::testAReplyNamingItsCaseIsFiledUnderItsSubject + tests/Unit/Service/Email/EmailArchivalServiceTest.php::testALinkedMessageIsRecordedAndAudited (phpunit)

- **GIVEN** a case `2026-000142` and a message in the intake mailbox with subject `Re: [ZAAK-2026-000142] Aanvulling`
- **WHEN** `InboundEmailJob` runs and accepts the message for that case
- **THEN** the case's dossier SHALL list `Re [ZAAK-2026-000142] Aanvulling.eml` as an incoming `E-mail` document
- **AND** the archive's `caseDocument` row for the message SHALL name that document

#### Scenario: a message without its source writes nothing the schema refuses
@e2e exclude covered by tests/Unit/Service/Email/EmailArchivalServiceTest.php::testAMessageWithoutASourceIsSkipped (phpunit)

- **GIVEN** the Mail app returns no source for an accepted message
- **WHEN** the archive files it
- **THEN** no `caseDocument` row SHALL be written, a warning SHALL be logged and the archive SHALL answer `pdfStatus: skipped`

### Requirement: A case made from a mail keeps the mail and its attachments

When dossiq's New case dialog, opened from a mail through OpenRegister's Mail panel, creates a case, dossiq SHALL file that mail on the new case before it hands the case back to the panel: the message as an `.eml` file named after its subject, and every attachment under its own file name. The files SHALL be stored through OpenRegister's file upload for the case object, so they are the case's documents. Dossiq SHALL read the mail through Nextcloud Mail's own API as the signed-in user.

#### Scenario: The mail and its attachment land on the new case
@e2e exclude covered by tests/vitest/mailCreateDialogFiling.spec.js ('uploads the .eml and every attachment in one call', 'files the mail on it') (vitest)
- **GIVEN** a mail in Nextcloud Mail with subject "Aanvraag kapvergunning" and one attachment `situatie.pdf`
- **WHEN** the person presses "+ New case from this mail" in OpenRegister's panel and saves dossiq's dialog
- **THEN** the case MUST be created
- **AND** the case's documents MUST hold `Aanvraag kapvergunning.eml` and `situatie.pdf`
- **AND** the panel MUST connect the mail to the case as before

#### Scenario: A mail without subject
@e2e exclude needs a mail server; covered by tests/vitest/mailCreateDialogFiling.spec.js ('is mail-<id>.eml without subject') (vitest)
- **GIVEN** a mail without subject
- **WHEN** a case is created from it
- **THEN** the mail MUST be filed as `mail-<id>.eml`

#### Scenario: Filing fails
@e2e exclude covered by tests/vitest/mailCreateDialogFiling.spec.js ('keeps the case and warns when filing fails') (vitest)
- **GIVEN** the mail cannot be read or the upload is refused
- **WHEN** the case is created from the mail
- **THEN** the case MUST stay created and be handed to the panel
- **AND** the person MUST be told that the mail and its attachments could not be saved on the case

#### Scenario: The dialog is closed without a case
@e2e exclude covered by tests/vitest/newCaseFromMessageDialog.spec.js::closes without filing when the form is closed without a case (vitest)
- **GIVEN** dossiq's dialog opened from a mail
- **WHEN** the person closes it without saving
- **THEN** nothing MUST be filed

### Requirement: A handler attaches case documents to a mail from the case (REQ-CRS-33)

Composing a mail from a case SHALL let the handler pick documents of that case as attachments. The mail draft SHALL carry the picked documents.

Rows: `6.3` (dossiq matrix).

#### Scenario: Two documents attached
@e2e exclude covered by tests/Unit/Service/Email/CaseMailDraftTest.php::testTheDraftCarriesBothPickedDocuments (phpunit)
- **GIVEN** a case with a decision and a map
- **WHEN** a handler composes a mail and picks both
- **THEN** the draft carries the decision and the map as attachments
