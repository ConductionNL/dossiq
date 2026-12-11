# portal-contribution Specification

## Purpose

dossiq contributes its portal data to portaliq rather than rendering portals
itself. One provider declares three audiences: supplier, citizen and inspector.
Each audience is scoped to what that reader may see, by subject and by field.
The in-app portal views retire; the backend API and the schemas stay.

## Requirements

### Requirement: REQ-PORTAL-001 — The provider MUST declare three portal audiences (supplier, citizen, inspector)

`OCA\Dossiq\Portal\PortalContributionProvider` MUST expose
`getAudiences()` returning exactly `['supplier','citizen','inspector']` and keep
`getAudience()` returning `'supplier'` as the contract-v1 fallback. It MUST remain
a plain class — no Portaliq import, no `implements`, no info.xml dependency, no
constructor dependencies — so it is inert when Portaliq is absent.
`getContribution($subject)` MUST branch on `$subject['audience']` and MUST return
`null` for any audience dossiq does not serve (fail-closed, ADR-005).

#### Scenario: Provider advertises all three audiences

- GIVEN the Portaliq registry probes the dossiq provider
- WHEN it calls `getAudiences()`
- THEN it receives `['supplier','citizen','inspector']` and `getAudience()` returns `'supplier'`
- @e2e exclude {a provider-registry probe made by Portaliq in PHP; no dossiq page calls getAudiences(); asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testAdvertisesFiveAudiences; gap: test asserts FIVE audiences ['supplier','citizen','client','business','inspector'] while the THEN says exactly three (spec text predates REQ-PORTAL-009/REQ-SBA-001); the 'supplier' fallback is in testPrimaryAudienceFallbackIsSupplier}

#### Scenario: Unserved audience contributes nothing

- GIVEN a resolved subject whose `audience` is not one dossiq serves
- WHEN `getContribution($subject)` is called
- THEN it returns `null`
- @e2e exclude {getContribution() is called only by Portaliq's registry; no dossiq page reaches it; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testUnservedAudienceContributesNull}

### Requirement: REQ-PORTAL-002 — The citizen audience MUST expose the 'Mijn gemeente' surface as subject-scoped, field-projected collections plus one safe create

For `audience: 'citizen'`, `getContribution()` MUST return `mijnZaken` (`case`) and `berichten` (`portaalBericht`, `kind: 'inbox'`), and, when a filing case type is set, `verzoeken`: the resident's own cases filtered on `caseType` to the filing case types. Each carries a `fields` whitelist without staff columns. Nothing MAY read or write `portaalVerzoek`.

#### Scenario: Citizen sees their own cases, inbox and requests

- GIVEN a resolved citizen subject and the filing case types `bezwaar` and `klacht-behandeling`
- WHEN `getContribution()` runs for `audience: 'citizen'`
- THEN the manifest lists `mijnZaken`, `berichten` and `verzoeken`, each with a `fields` whitelist
- AND `verzoeken` reads `case`, scopeField `portalSubject`, filtered on `caseType` in those two case types
- AND its page starts with `createKlacht`
- @e2e exclude {the manifest is read only by Portaliq; the 'Mijn gemeente' surface renders in Portaliq; asserted in tests/Unit/Portal/RequestsAreFiledCasesTest.php::testTheRequestsAreTheResidentsBezwaarAndKlachtCases; gap: asserts verzoeken = case, scopeField portalSubject, caseType filter on the two filing types; 'page starts with createKlacht' is in RequestsAreFiledCasesTest::testTheComplaintStartsTheRequestsPage; the fields whitelist of mijnZaken/berichten is not asserted in this method}

#### Scenario: No filing case type, no requests list

- GIVEN no filing case type is set
- WHEN `getContribution()` runs for `audience: 'citizen'`
- THEN the manifest declares no `verzoeken` collection and no `verzoeken` page
- @e2e exclude {manifest shape read only by Portaliq; asserted in tests/Unit/Portal/RequestsAreFiledCasesTest.php::testWithoutAFilingCaseTypeThereIsNoRequestsList}

#### Scenario: Every citizen scopeField and projected field exists on its schema

- GIVEN the citizen collections' schemas in `dossiq_register.json`
- WHEN each collection's `scopeField` and each `fields` entry is checked against the schema properties
- THEN every one exists (register-drift pin)
- @e2e exclude {register-drift pin between manifest and dossiq_register.json; nothing rendered; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryDeclaredFieldExistsOnItsSchema}

### Requirement: REQ-PORTAL-003 — The inspector audience MUST expose an external field inspector's assigned inspections, scoped by a non-NC-account reference

For `audience: 'inspector'`, `getContribution()` MUST return the read collections
`inspectieRapporten` (`inspectieRapport`) and `checklistRuns`
(`inspectionChecklistRun`), both scoped by `assignedInspectorRef` — the external
inspector's pseudonymous portal reference, distinct from the internal `inspector`
NC-user-UID column — and both field-projected to the inspector's own result-level
data. No create action is declared (deferred run-submit, portaliq#16).

#### Scenario: External inspector sees only their assigned inspections

- GIVEN a resolved inspector subject
- WHEN `getContribution()` runs for `audience: 'inspector'`
- THEN the manifest lists `inspectieRapporten` and `checklistRuns`, both scoped by `assignedInspectorRef`, with no create action
- @e2e exclude {an external inspector session exists only in Portaliq; dossiq has no inspector portal page (retired, REQ-PORTAL-004); asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testInspectorContributionShape}

### Requirement: REQ-PORTAL-004 — The in-app portal Vue surfaces MUST be retired while the backend API and schemas remain

The in-app supplier portal (`/leverancier`), citizen portal (`/portaal/*`) and
field-inspection nav page (`/inspecties`) Vue views, their manifest fragments,
their `PortaalGroup` nav group and their routes MUST be removed from the dossiq
frontend. The backend controllers/services and their `/api/leverancier-portaal/*`,
`/api/portaal/*` and `/api/inspections/*` endpoints, and the OpenRegister schemas,
MUST remain unchanged (Portaliq reads OpenRegister directly).

#### Scenario: Retired portal nav entries no longer render

- GIVEN the dossiq app navigation is built from the manifest fragments + menu-layout
- WHEN the sidebar renders
- THEN no `LeverancierDashboard`, `MyCases`, `MijnNotificaties` or `Inspecties` menu entry and no `PortaalGroup` group appears

#### Scenario: Backend supplier/portal/inspection endpoints still resolve

- GIVEN the retired in-app views are deleted
- WHEN a request hits `/api/leverancier-portaal/*`, `/api/portaal/*` or `/api/inspections/*`
- THEN the backend controllers still resolve (only the in-app Vue surfaces were removed)

### Requirement: Feed entries default to internal and the portal sees only public ones (REQ-PC-10)

Every note, contact moment and status change dossiq writes SHALL carry the
visibility flag, defaulting to internal; the note and contact forms SHALL
offer "Visible to the applicant". Berichtenbox messages, portal messages
and delivered beschikkingen SHALL be public. The portal contribution,
`#PublicStatus` and an access link the case is shared through SHALL show only
public entries, and no entry any of them serves SHALL name who wrote it.

#### Scenario: A note stays inside
@e2e tests/e2e/timeline-visibility.spec.ts

- **GIVEN** you add a note to a case without ticking Visible to the applicant
- **WHEN** the applicant opens the case through the link it was shared with
- **THEN** the note SHALL NOT be shown

#### Scenario: A delivered letter is on the timeline
@e2e tests/e2e/timeline-visibility.spec.ts

- **GIVEN** a beschikking delivered on the case
- **WHEN** the applicant opens the case through the link it was shared with
- **THEN** the delivery SHALL be listed with its date

#### Scenario: The contribution carries the same list
@e2e exclude cross-app; covered by PortalContributionProviderTest asserting the timeline equals `publicEntries()`

- **GIVEN** a case with two public and three internal entries
- **WHEN** the contribution is built
- **THEN** its timeline SHALL hold the two public entries

### Requirement: A portal write that names a case SHALL declare that case as a guarded reference (REQ-PC-20)

Every create the citizen audience declares that accepts a case reference
SHALL declare that field in `crossRefs`, naming the `case` schema and the
`portalSubject` scope field. It SHALL mark it required, except for
`createKlacht`, whose case is optional: a reference it carries is still
guarded against the citizen's own cases. No such create SHALL accept a case
reference without a guard.

#### Scenario: A citizen objects to their own case

- **GIVEN** the citizen audience's `createBezwaar`
- **WHEN** it is declared
- **THEN** `againstCaseId` SHALL be guarded against the citizen's own cases
- @e2e exclude {the guard is enforced inside Portaliq and has no dossiq browser path; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryCitizenCreateNamingACaseGuardsIt}

#### Scenario: A citizen replies about their own case

- **GIVEN** the citizen audience's `replyToMessage`
- **WHEN** it is declared
- **THEN** `caseId` SHALL be guarded against the citizen's own cases, and the reply SHALL be scoped by who sent it
- @e2e exclude {same enforcement point; asserted in the same test}

#### Scenario: A citizen complains about their own case

- **GIVEN** the citizen audience's `createKlacht`
- **WHEN** it is declared
- **THEN** `againstCaseId` SHALL be guarded against the citizen's own cases and SHALL NOT be required
- @e2e exclude {the guard is enforced inside Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryCitizenCreateNamingACaseGuardsIt}

### Requirement: What a portal write IS SHALL come from the server (REQ-PC-21)

The `kind` of a bezwaar and the `direction` of a message SHALL be stamped
from the action's `defaults` and SHALL NOT appear in its whitelisted fields.

#### Scenario: A bezwaar cannot arrive as a klacht

- **GIVEN** the citizen audience's `createBezwaar`
- **WHEN** it is declared
- **THEN** `kind` SHALL be absent from its fields and present in its defaults
- @e2e exclude {a manifest shape; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheKindAndDirectionAreStampedNotOffered}

### Requirement: The inspector submit SHALL accept no case or template (REQ-PC-22)

Submitting a checklist run SHALL be an update on a run the inspector is
already assigned, whose whitelisted fields carry neither the case nor the
template, and whose resulting status SHALL come from the action rather than
the request.

#### Scenario: An inspector submits the run they hold

- **GIVEN** the inspector audience
- **WHEN** its actions are declared
- **THEN** `submitChecklistRun` SHALL be an update scoped by `assignedInspectorRef`, accepting no `case` and no `template`
- @e2e exclude {an external inspector session cannot be staged from dossiq's own browser surface; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testInspectorContributionShape}

### Requirement: REQ-PORTAL-005: An inbox collection MUST name the fields that carry its message

Every `kind: inbox` collection dossiq contributes SHALL declare `messageFields`, naming which of its schema's fields carry the inbox's text, date, read date and attachments. Each named field SHALL exist on the schema and, when the collection declares `fields`, SHALL be among them, because portaliq projects before it maps. The citizen `berichten` collection SHALL declare `filesDownload: true`, so the files a handler attaches to a message reach the resident.

#### Scenario: A handler's message shows its text, date and files
- **GIVEN** a `portaalBericht` to a resident with `content`, `sentAt` and an attached file
- **WHEN** the resident opens their portal inbox
- **THEN** the message shows its text, its date, unread, and the file as a download
- @e2e exclude {the resident's inbox is drawn by Portaliq; dossiq only declares the field mapping; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheInboxNamesItsMessageFields; gap: asserts messageFields (body:content, receivedAt:sentAt, readAt:readByRecipientAt, attachments:attachments) and filesDownload true; showing text/date/unread/download is Portaliq's inbox render, not asserted}

#### Scenario: Every named field reaches portaliq
- **GIVEN** the inbox collections of every audience
- **WHEN** each `messageFields` entry is checked against the schema and the `fields` whitelist
- **THEN** every named field exists on the schema and survives the projection
- @e2e exclude {manifest/schema consistency check; nothing rendered by dossiq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryMessageFieldIsProjectedAndOnItsSchema}

### Requirement: REQ-PORTAL-021: A resident MUST open their own case on a page that can withdraw it

The resident contribution SHALL declare `pages`. The page with id `mijnZaken` SHALL be the first page that shows the `mijnZaken` collection and SHALL carry a `citizenCase` block on it, so portaliq's case screen (status, amend, documents, withdraw) renders for the case a resident opens. Every other listable collection SHALL keep a page with its collection id as page id, the first create action of its schema, the collection table and the selected row.

#### Scenario: A resident withdraws their Woo request from Mijn zaken
- **GIVEN** a resident with an open Woo request whose case type declares a portal withdrawal
- **WHEN** the resident opens the request from "Mijn zaken" on the portal site
- **THEN** the case page shows the case screen with a withdraw button
- **AND** after confirming, the case shows as withdrawn
- @e2e exclude {the resident's case page and withdraw button are Portaliq's citizenCase screen; asserted in tests/Unit/Portal/PortalCasePageTest.php::testMyCasesOpensACaseOnThePageThatCanWithdrawIt; gap: asserts the first page showing mijnZaken carries a citizenCase block; the withdraw button, the confirm and the 'withdrawn' state are Portaliq's case screen}

#### Scenario: The other collections keep their pages
- **GIVEN** the resident contribution
- **WHEN** portaliq resolves its pages
- **THEN** `berichten` and `verzoeken` each have a page with their create action, table and detail, under their own collection id
- @e2e exclude {page declarations resolved by Portaliq; asserted in tests/Unit/Portal/PortalCasePageTest.php::testEveryCollectionKeepsThePagePortaliqGaveIt}

### Requirement: REQ-PORTAL-022: Mijn zaken MUST show the status in words

The `mijnZaken` collection SHALL declare `statusLabelField: statusPublicLabel`, a field it projects, so portaliq's "Mijn zaken" list shows the status's public label instead of the statusType uuid in `status`.

#### Scenario: A resident reads the status of their Woo request
- **GIVEN** a resident's Woo request with status Ontvangen
- **WHEN** the resident opens "Mijn zaken" on the portal site
- **THEN** the row shows "Ontvangen", not a uuid
- @e2e exclude {'Mijn zaken' on the portal site is Portaliq's list; asserted in tests/Unit/Portal/PortalCasePageTest.php::testMyCasesShowsTheStatusInWords; gap: asserts statusLabelField statusPublicLabel and that it is projected; the row reading 'Ontvangen' instead of a uuid is Portaliq's render and the statusPublicLabel value is not asserted here}

### Requirement: Every dossiq portal page names its menu group
The contribution MUST declare its pages for every audience it serves, and every page MUST carry a `group`: "Mijn
zaken en verzoeken" for `citizen` and `client`, "Opdrachten en facturen" for `supplier`, "Inspecties" for
`inspector`. No resident page MAY be named "Mijn zaken" or "Berichten", the names of the site's own case list and
inbox. A page MUST still show the `mijnZaken` collection with its detail, so a case opens from the site's case list
and from a notice link.

#### Scenario: The resident menu
- **GIVEN** a resident signed in on the site
- **WHEN** the site builds the menu from dossiq's contribution
- **THEN** dossiq's pages MUST sit under "Mijn zaken en verzoeken" as "Mijn verzoeken" and "Mijn afspraken", beside the site's "Mijn taken", as the menu board `MyMenu` draws it
- **AND** "Mijn zaken" and "Berichten" MUST appear once, as the site's own sections
- @e2e exclude {the site menu is built by Portaliq (board MyMenu); asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheResidentPagesShareOneGroupAndDoNotRepeatTheSiteSections; gap: asserts every resident page has group 'Mijn zaken en verzoeken' and menu:false; the THEN's 'Mijn verzoeken' and 'Mijn afspraken' menu entries do not exist (no afspraken page; the berichten page is labelled 'Berichten' with menu:false) - THEN is stale vs REQ-SRPD-005}

#### Scenario: A case opens from the site's case list
- **GIVEN** a resident with a dossiq case in the site's "Mijn zaken"
- **WHEN** they open it
- **THEN** the case MUST open on its own case page, as the board `Zaak` draws it
- @e2e exclude {opening from the site's case list is Portaliq navigation (navKeyFor); asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testACaseStillOpensOnItsPage; gap: asserts page mijnZaken is a record page on mijnZaken (heading record, under cases) carrying citizenCase; that it draws as board Zaak is Portaliq's}

### Requirement: The decision notice says what happened
When the decision on a Woo request case is published for the first time and a resident follows the case
(`portalSubject`), dossiq MUST write one `portalMessage` in portaliq's register, in Dutch only, with subject "Het
besluit op uw Woo-verzoek is gepubliceerd", a body that names the request and holds an absolute link to the
publication page of the site (`/index.php/apps/portaliq/site?route=/publicatie/<id>`), `ruleKey`
`dossiq.wooRequest.published` and `recordLink` `{app: dossiq, collection: mijnZaken, id: <case>}`. The citizen
contribution MUST declare that key in `notifications` and MUST NOT declare a change rule for the publish. A
republish MUST NOT write a second message. A message that cannot be written MUST NOT fail the publish.

#### Scenario: The first publish
- **GIVEN** a Woo request case the resident started on the portal
- **WHEN** the Woo coordinator publishes the decision
- **THEN** the resident's inbox MUST hold "Het besluit op uw Woo-verzoek is gepubliceerd" with a link to the publication on the site
- **AND** the inbox MUST NOT also hold "<case> is bijgewerkt" for that publish
- @e2e exclude {the message is written into Portaliq's register and read in the resident's Portaliq inbox; dossiq's UI never shows it; asserted in tests/Unit/Disclosure/DisclosureDecisionNoticeTest.php::testTheMessageSaysWhatHappenedAndLinksToThePublication; gap: asserts the one portalMessage (Dutch subject, body with /publicatie/<id> link, ruleKey, recordLink, unread); the absence of '<case> is bijgewerkt' is only indirectly pinned by PortalContributionProviderTest::testTheWooDecisionNoticeIsADeclaredKeyNotAChangeRule (asserts notifications == ['dossiq.wooRequest.published'], not that no change rule exists)}

#### Scenario: A republish
- **GIVEN** a case whose decision is already published
- **WHEN** the coordinator publishes it again
- **THEN** no new message MUST be written
- @e2e exclude {the (absent) second message would be in Portaliq's register/inbox; asserted in tests/Unit/Service/Publication/SourceCollectionReturnTest.php::testOnlyTheFirstPublishTellsTheResident}

### Requirement: The case page offers bezwaar and klacht for the case on screen

The citizen actions `createBezwaar` and `createKlacht` SHALL declare `onCase`
on their `contestedCase` cross reference, so portaliq lists them on the page of
the resident's own case and fills in that case. The bezwaar SHALL come first.
The bezwaar's placement SHALL carry a window of 42 days from the case field
`decisionSentOn` and a closing sentence. Each action SHALL carry a
`successMessage`. Neither the overview nor the case page SHALL declare them as
calls to action. A klacht's case reference SHALL NOT be required.

#### Scenario: A resident objects from their case page

- **GIVEN** a resident on the page of one of their cases, whose decision was sent less than six weeks ago
- **WHEN** portaliq lists the actions placed on that case
- **THEN** "Bezwaar maken" SHALL be listed, placed on `contestedCase`, before "Klacht indienen"
- @e2e exclude {a declaration; asserted in tests/Unit/Portal/PortalCasePageTest.php::testBezwaarAndKlachtArePlacedOnTheCase}

#### Scenario: The bezwaar closes after its term

- **GIVEN** a case whose decision was sent more than 42 days ago
- **WHEN** the resident opens its page
- **THEN** portaliq SHALL show the bezwaar's closing sentence instead of a button
- @e2e exclude {the window is computed by portaliq; dossiq's declaration is asserted in tests/Unit/Portal/PortalCasePageTest.php::testBezwaarAndKlachtArePlacedOnTheCase}

#### Scenario: A klacht without a case is still accepted

- **GIVEN** the "Klacht indienen" page, which opens no case
- **WHEN** the resident files a klacht
- **THEN** the klacht SHALL be accepted without `contestedCase`
- @e2e exclude {a declaration; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryCitizenCreateNamingACaseGuardsIt}

### Requirement: The case page orders its blocks as the Zaak board

The case page SHALL declare the requests on the case below the steps, as
"Uw taken bij deze zaak", and Gegevens before Stukken and the timeline.

#### Scenario: The facts come before the documents

- **GIVEN** the resident's case page
- **WHEN** it is declared
- **THEN** its blocks SHALL read citizenCase (outcome), steps, tasks, detail, documents, timeline, the calls to action, citizenCase
- @e2e exclude {a declaration; asserted in tests/Unit/Portal/PortalCasePageTest.php::testTheCasePageCarriesTheResidentsOwnCase}

### Requirement: The case collection publishes the documents a resident may see (REQ-PORTAL-018)
`mijnZaken` MUST declare `documents: {label: "Stukken", provider: "caseDocuments"}`.
`caseDocuments(caseId)` MUST return, for that case only, each document whose
status is final or archived, whose confidentiality is `openbaar`, `beperkt_openbaar` or
`zaakvertrouwelijk`, and that a decision on the case links or that the
organisation sent, as `{id, title, kind, date, file}` with the file on the
case object. A document a decision links MUST carry `kind: decision` and the
decision date.

#### Scenario: The resident sees the decision and the letters sent to them
- **GIVEN** a case with a final decision letter, a final outgoing letter, a draft, an internal note and a neighbour's incoming letter
- **WHEN** the resident opens the case in the portal
- **THEN** the decision letter MUST be listed first under Decision and the outgoing letter under Documents, and nothing else from the organisation
- @e2e exclude {caseDocuments() is a provider answer drawn on Portaliq's case page; asserted in tests/Unit/Portal/PortalCaseDocumentsTest.php::testTheResidentSeesTheDecisionAndWhatWasSentToThem; gap: asserts the provider answers exactly doc-letter, doc-decision, doc-archived with kind decision + decision date; 'decision listed first under Decision' is Portaliq's grouping/order (provider returns the letter first)}

#### Scenario: Nothing is answered without a case
- **GIVEN** OpenRegister is not available, or the case id is empty
- **WHEN** portaliq asks for the case's documents
- **THEN** the answer MUST be an empty list
- @e2e exclude {provider answer to Portaliq; no dossiq page; asserted in tests/Unit/Portal/PortalCaseDocumentsTest.php::testNothingIsAnsweredWithoutACaseOrOpenRegister}

### Requirement: The inbox names the message box recipient (REQ-PORTAL-019)
The `berichten` inbox MUST declare `messageBox: {recipientProvider: "messageBoxRecipient"}`.
`messageBoxRecipient(messageId)` MUST return the applicant's BSN only for an
organisation's message on a case whose applicant is a person with a valid BSN
and to whom the message is addressed, and null for every other message.

#### Scenario: A letter to the applicant reaches their message box
- **GIVEN** a handler's message on a case filed by a resident with a valid BSN, addressed to that resident
- **WHEN** portaliq asks who receives it in the message box
- **THEN** the answer MUST be that resident's BSN
- @e2e exclude {messageBoxRecipient() is asked by Portaliq's MijnOverheid Berichtenbox send; no dossiq page; asserted in tests/Unit/Portal/PortalMessageBoxRecipientTest.php::testALetterToTheApplicantNamesTheirBsn}

#### Scenario: A reply or a message to a representative names nobody
- **GIVEN** a resident's own reply, or a message addressed to someone other than the applicant
- **WHEN** portaliq asks who receives it
- **THEN** the answer MUST be null and nothing MUST be sent
- @e2e exclude {provider answer to Portaliq; no dossiq page; asserted in tests/Unit/Portal/PortalMessageBoxRecipientTest.php::testEverythingElseNamesNobody; gap: asserts null for reply, representative, company, bad BSN, no case, unknown; 'nothing MUST be sent' is Portaliq's behaviour on null}

### Requirement: The overview greets and names its lists (REQ-ROD-001)
The citizen contribution's `overzicht` page MUST open with a portaliq `greeting` block without
the date, so the page greets the resident by the time of day and their first name. Its `tasks`
block MUST carry the label "Wat u nog moet doen", its `cases` block "Lopende zaken" and its
`inbox` block "Nieuwe berichten". Nothing else on the page MUST change.

#### Scenario: Sanne opens her overview in the afternoon
@e2e exclude PHPUnit tests/Unit/Portal/PortalContributionProviderTest.php reads the declaration; the words are portaliq's (GreetingBlock) and the coordinator sees them live
- **GIVEN** the Zuiddrecht example resident, signed in at 14:00
- **WHEN** the overview opens
- **THEN** it reads "Goedemiddag, Sanne", then "Wat u nog moet doen", "Lopende zaken" and "Nieuwe berichten" above their lists

#### Scenario: Only the declaration changes
@e2e exclude PHPUnit tests/Unit/Portal/PortalCasePageTest.php pins the case page's blocks
- **GIVEN** the citizen contribution
- **WHEN** the pages are built
- **THEN** the case page's blocks are as before, in the same order

### Requirement: The overview ends with Recent (REQ-ROD-002)
After the "Nieuwe berichten" list the citizen contribution's `overzicht` page MUST end with an
`inbox` block on `berichten` with `display: "recent"`, the label "Recent" and a limit of 5, which
portaliq fills with the messages about the resident's records (board MyOverview, portaliq#3325).
Those are the messages that carry a case (REQ-PORTAL-035).

#### Scenario: Sanne's overview ends with what changed on her cases
@e2e exclude PHPUnit tests/Unit/Portal/PortalContributionProviderTest.php and ResidentStartPointsTest read the declaration; portaliq renders it (tests/zuiddrecht-resident-boards.spec.mjs)
- **GIVEN** the citizen contribution
- **WHEN** the overview's blocks are built
- **THEN** the last block is the "Recent" inbox on `berichten` with `display: recent`, after "Nieuwe berichten"

### Requirement: The overview reads in the portal's language
The words dossiq writes on the citizen `overzicht` page (the page label, the `tasks` block's
label and button, the heading and line over the start tiles, and the labels of the `cases`
and both `inbox` blocks) MUST be translated with dossiq's own translations, asked on every
contribution call by their English key, so they read in the language portaliq forces for the
call (portaliq: the portal API asks contributing apps in the portal's language). In Dutch they
MUST read as REQ-ROD-001 and REQ-ROD-002 name them. A label the portal configures for a page
or for `lopendeZaken` MUST still win. Without translations (a unit test) the words MUST read
Dutch.

#### Scenario: Esther reads her overview in English
@e2e exclude PHPUnit tests/Unit/Portal/PortalPagesTest.php reads the declaration; checked live on the MijnOverheid (voorbeeld) site, signed in as Esther van Dam, in English and in Dutch
- **GIVEN** the MijnOverheid (voorbeeld) portal, which serves Dutch and English
- **WHEN** Esther opens her overview with the English language chosen
- **THEN** it reads "What you still have to do", "What can I arrange", "Open cases", "New messages" and "Recent"
- **AND** with Dutch chosen it reads "Wat u nog moet doen", "Wat kan ik regelen", "Lopende zaken", "Nieuwe berichten" and "Recent"

### Requirement: A resident's writes on their own case are declared (REQ-PORTAL-013)
The contribution MUST declare exactly one `type: update` action on `case`
carrying `citizenWrite` with `typeField: caseType`, `typeRegister: dossiq` and
`typeSchema: caseType`, scoped by `portalSubject`, whose `fields` whitelist
holds only fields the applicant supplied, and MUST serve it to every audience
the case collection is served to.

#### Scenario: A resident opens their case screen
- **GIVEN** a resident signed in with DigiD with a dossiq case of type "Melding openbare ruimte"
- **WHEN** they open the case in the portal
- **THEN** the case screen MUST show the case instead of "This case cannot be changed from the portal."
- @e2e exclude {the case screen is Portaliq's citizenCase; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testOneUpdateActionOpensTheCaseForTheResident; gap: asserts exactly one update on case with citizenWrite (caseType,dossiq,caseType), scoped portalSubject; the screen showing the case instead of 'This case cannot be changed' is Portaliq's}

#### Scenario: A resident corrects their description
- **GIVEN** the same case in status Ontvangen, where the case type opens `description` to `client`
- **WHEN** the resident corrects the description and saves
- **THEN** the case MUST carry the new description, and the handler MUST see the amendment on the case timeline

### Requirement: The case type decides what a resident may change and withdraw (REQ-PORTAL-014)
A case type MUST be able to declare `portalWritable`, `portalAmendmentWindow`,
`portalDocumentWindow` and `portalWithdrawal` in the shapes portaliq reads. A
case type MUST NOT be saved with a `portalWithdrawal` whose `targetStatus` is
not reachable from each of its open statuses.

#### Scenario: A resident withdraws a report still waiting to be picked up
- **GIVEN** a case type declaring withdrawal while Ontvangen, onto Ingetrokken, and a resident's case in Ontvangen
- **WHEN** the resident withdraws it in the portal and confirms
- **THEN** the case MUST be in status Ingetrokken and the assignee MUST be told

#### Scenario: An unreachable withdrawal status is refused
- **GIVEN** a functional administrator editing a case type whose workflow has no transition from Ontvangen to Ingetrokken
- **WHEN** they save a withdrawal onto Ingetrokken while Ontvangen
- **THEN** the save MUST be refused with a sentence naming Ingetrokken

### Requirement: The Woo request action declares its three steps (REQ-SWS-001)
The actions `startWooVerzoek` and `startWooVerzoekAlgemeen` MUST declare `steps`: "Uw verzoek"
(`onderwerp`, `omschrijving`, `periodeVan`, `periodeTot`, `documentSoorten`, `toelichting`),
"Uw gegevens" (`verzoekerNaam`, `verzoekerEmail`, `verzoekerType`) and "Controleren en
versturen" as a review of every answer. Every whitelisted field MUST belong to exactly one
step. Each step MUST use the keys `id`, `title`, `description` and `fields`; the review step
MUST carry `review: true` and no fields. The step titles MUST be the ones of the portal boards
`WooRequest`, `WooRequestDetails` and `WooRequestReview`. The period and the kinds of
document MUST keep their input, their options and the checks the route makes on them. No field MUST be declared `required`: portaliq
drops `required` on an action without a schema (portaliq REQ-SMF-023). The steps, draft and
confirmation follow portaliq REQ-SMF-020 to REQ-SMF-022, which cover endpoint actions with
`fields`. This builds on REQ-PORTAL-020 and keeps its endpoint, method
and assertion.

#### Scenario: A resident moves through the steps
- **GIVEN** a resident signed in with DigiD on a site that renders declared steps
- **WHEN** they start "Informatie opvragen (Woo-verzoek)"
- **THEN** the form MUST show step 1 of 3, "Uw verzoek", with the question, the period and the kinds of document
- **AND** step 3 MUST list every answer with a link to change the step it came from
- @e2e exclude {the stepped form is rendered by Portaliq (REQ-SMF-020); asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryWooFieldSitsInExactlyOneStep; gap: asserts the three steps vraag/gegevens/controleren with their titles and the review step; 'step 1 of 3' with the question, period and kinds (testTheWooRequestAsksThePeriodAndDocumentsInTheFirstStep) and the change-step links are Portaliq's form}

#### Scenario: The period and the kinds of document keep their checks
- **GIVEN** the declared action
- **WHEN** a resident sends an end date before the start date, a date that does not exist, or a kind of document that is not on the list
- **THEN** the route MUST refuse the request and name that field
- @e2e exclude {the request reaches dossiq only as a Portaliq-forwarded POST with a signed assertion; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheWooRequestAsksThePeriodAndDocumentsInTheFirstStep; gap: asserts DisclosureRequestForm::normalise refuses periodeVan 31-02-2026, periodeTot before periodeVan and an unknown documentSoort, each naming its field; the route's HTTP answer to that refusal is in Controller/PortalWooRequestControllerTest::testARefusalAnswersItsStatus}

#### Scenario: No form-only required field
- **GIVEN** the declared action
- **WHEN** the provider test reads its `fieldConfigs`
- **THEN** no field MUST carry `required`
- @e2e exclude {manifest shape read by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testARequiredFieldIsDeclaredWherePortaliqReadsOne}

#### Scenario: Every field has a step
- **GIVEN** the declared action
- **WHEN** the provider test compares `fields` with the fields of all steps
- **THEN** each field MUST appear in exactly one step
- @e2e exclude {manifest shape read by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testEveryWooFieldSitsInExactlyOneStep}

### Requirement: A resident starts a Woo request without a dossier (REQ-SWS-002)
The citizen contribution MUST offer `startWooVerzoekAlgemeen`, posting to the same route as
`startWooVerzoek`, with the same steps and fields except `collectionId`, and without
`attachTo`. `startWooVerzoek` MUST keep `attachTo` and `rowField` unchanged.

#### Scenario: From the home page
- **GIVEN** a resident with no dossier
- **WHEN** they send a Woo request through `startWooVerzoekAlgemeen`
- **THEN** dossiq MUST answer 201 and the case MUST show under the resident's cases without case objects
- @e2e exclude {the start tile and form are Portaliq's; the case is created by Portaliq's writer; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheWooRequestHasADoorWithoutADossier; gap: asserts startWooVerzoekAlgemeen is now a plain create on case scoped by portalSubject, same steps, no attachTo/rowField/collectionId; the THEN's '201 from the route' is stale (the door no longer posts to the route) and 'shows under the resident's cases' is Portaliq's}

### Requirement: A half-filled Woo request can be saved and resumed (REQ-SWS-003)
Both Woo actions MUST declare `draft` with `retentionDays: 30`. Dossiq MUST NOT receive or store
anything before the resident sends the request.

#### Scenario: Save and come back
- **GIVEN** a resident on step 2 of the Woo request on a site that stores drafts
- **WHEN** they choose "Opslaan en later verdergaan" and return the next day
- **THEN** the form MUST reopen on step 2 with their answers
- **AND** no case MUST exist for the unsent request
- @e2e exclude {drafts live in Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheWooRequestSavesHalfwayAndNamesTheCaseWhenItIsIn; gap: asserts draft (retentionDays:30) on both doors; reopening on step 2 and 'no case exists for the unsent request' are Portaliq's draft store and are not asserted}

### Requirement: The confirmation names the case and the date (REQ-SWS-004)
Both Woo actions MUST declare a `confirmation` with a title, a body using `{identifier}` and
`{deadline}`, and a sentence on where to find the request. A body sentence whose placeholder has
no value MUST be left out.

#### Scenario: The resident reads their case number
- **GIVEN** a request sent and answered with identifier 2026-0003 and deadline 30 October 2026
- **WHEN** the confirmation shows
- **THEN** it MUST read "Uw zaaknummer is 2026-0003. U krijgt uiterlijk 30 oktober 2026 antwoord."
- @e2e exclude {the confirmation is drawn by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheWooRequestSavesHalfwayAndNamesTheCaseWhenItIsIn; gap: asserts the confirmation title and that the body uses (identifier) and (deadlineDay) (not (deadline)); the exact sentence 'Uw zaaknummer is 2026-0003. U krijgt uiterlijk 30 oktober 2026 antwoord.' and dropping a sentence with an empty placeholder are not asserted (Portaliq fills it)}

### Requirement: A resident starts a Woo request from the portal (REQ-PORTAL-020)
The citizen contribution, served to `citizen` and `client`, MUST offer the
endpoint action `startWooVerzoek` (`POST
/index.php/apps/dossiq/api/portal/woo-verzoek`, fields `collectionId`,
`onderwerp`, `omschrijving`, `periodeVan`, `periodeTot`), attached to the
dossier page by `attachTo: {app: "opencatalogi", schema: "collection"}` and
`rowField: "collectionId"`. The receiving
route MUST verify portaliq's `X-Portal-Subject` assertion before anything else,
take the resident from its `sub` claim and never from the body, and call
`WooRequestIntake::start()` with `origin: portal`. It MUST answer 201 with
`{caseId, caseUrl}`, 401 for a missing or invalid assertion, 403 for an
audience other than `citizen` or `client`, 400 for an
unusable request and 404 for a dossier that is not the resident's. Implements
hydra `openspec/changes/woo-citizen-journey/specs/woo-citizen-journey/spec.md`, "A Woo request MUST be created by one dossiq path, from the portal and
from pipelinq alike".

#### Scenario: A signed-in resident submits the form
- **GIVEN** a resident signed in with DigiD (audience `client`) on their dossier page
- **WHEN** they submit "Start een Woo-verzoek" with an onderwerp
- **THEN** portaliq forwards the action and dossiq answers 201 with the new case
- **AND** the case MUST show under Mijn zaken with its deadline
- @e2e exclude {the route takes only Portaliq's signed X-Portal-Subject forward; the dossier page and Mijn zaken are Portaliq's; asserted in tests/Unit/Controller/PortalWooRequestControllerTest.php::testAValidForwardOpensTheCaseForTheAssertedResident; gap: asserts 201 with (caseId, caseUrl) and the intake called for the asserted subject with origin portal; 'shows under Mijn zaken with its deadline' is Portaliq's}

#### Scenario: A forged request
- **GIVEN** a request to the route without a valid assertion, or with a subjectRef in the body
- **WHEN** it arrives
- **THEN** dossiq MUST answer 401 for the missing assertion and MUST ignore any subjectRef in the body
- @e2e exclude {server-to-server forward from Portaliq; no dossiq page; asserted in tests/Unit/Controller/PortalWooRequestControllerTest.php::testWithoutAValidAssertionTheAnswerIs401; gap: asserts 401 and no intake call; ignoring a body subjectRef is asserted in PortalWooRequestControllerTest::testAValidForwardOpensTheCaseForTheAssertedResident}

### Requirement: A resident reads dossiq's messages in full in the portal inbox (REQ-PORTAL-005)
The citizen `berichten` inbox collection MUST project `body`, `receivedAt` and
`read` from `portaalBericht`, and MUST declare `filesDownload`, so the shared
portal inbox shows a dossiq message's text, date, read state and attachments.
Marking a message read MUST record when the resident read it.

#### Scenario: A message from the handler shows in full
- **GIVEN** a handler sent a message with one attachment about the resident's
  case
- **WHEN** the resident opens the inbox in the portal
- **THEN** they MUST see the subject, the text, the date and the attachment
- **AND** opening the attachment MUST download it

@e2e exclude Rendered by portaliq's inbox, a sibling repo; dossiq's declarations are pinned by tests/Unit/Portal/PortalConversationTest.php and PortalContributionProviderTest.php.

### Requirement: A reply carries its case without the resident typing it (REQ-PORTAL-006)
The `berichten` collection MUST declare a reply through `replyToMessage` that
carries `caseId` from the message answered. `replyToMessage` MUST offer the
resident's own cases as a choice for `caseId` and MUST accept files as
attachments.

#### Scenario: Reply to a message
- **GIVEN** a message from the handler about case "Kapvergunning Dorpsstraat 4"
- **WHEN** the resident presses Reply, writes a text, adds a photo and sends
- **THEN** the reply MUST be stored on that case with the photo attached
- **AND** the resident MUST NOT have been asked for a case number

@e2e exclude Rendered by portaliq's reply form, a sibling repo; the reply, carry and case choice are pinned by tests/Unit/Portal/PortalConversationTest.php.

### Requirement: A resident asks a question from the case and finds the answer there (REQ-PORTAL-007)
The `mijnZaken` detail MUST offer "Ask a question about this case", which
creates a message on that case, and MUST list the messages about that case in
both directions, newest first, through a `caseMessages` provider that answers
only the resident's own messages.

#### Scenario: Ask on the case page
- **GIVEN** a resident viewing their case in the portal
- **WHEN** they ask "When will I hear back?"
- **THEN** the message MUST be stored on that case
- **AND** the handler's answer MUST appear under Berichten on the same case page

@e2e exclude Rendered by portaliq's case page, a sibling repo; the question and the caseMessages provider are pinned by tests/Unit/Portal/PortalConversationTest.php and PortalCaseMessagesTest.php.

### Requirement: The handler sees a resident's message on the case and answers from it (REQ-PORTAL-008)
A message a resident sends about a case MUST appear on that case's timeline as
an internal portal message entry with a follow-up. The case page MUST let the
handler send a message to the resident of a case with a portal subject, and
Reply on a resident's message. The handler's message MUST reach the resident's
portal inbox and close the follow-up.

#### Scenario: Answer a resident's question from the case
- **GIVEN** a resident asked a question about their case in the portal
- **WHEN** the handler opens the case
- **THEN** the timeline MUST show the question with an open follow-up
- **AND** after the handler presses Reply and sends an answer, the follow-up
  MUST be closed and the answer MUST be in the resident's inbox

### Requirement: The resident sees what the organisation still needs from them (REQ-SRPD-001)
An `aanvullingsverzoek` on a case that has a `portalSubject` MUST carry the same
`portalSubject`, written when the request is asked. The citizen contribution, served to
`citizen` and `client`, MUST offer the collection `vragenAanU` on schema `aanvullingsverzoek`,
scoped by `portalSubject` and projected to `case`, `summary`, `missingItems`,
`hersteltermijn`, `state` and `requestedAt`. No other field of the request MAY be projected.
This is a new requirement: today no request reaches the portal.

#### Scenario: A handler asks, the resident sees the question
- **GIVEN** a resident's Woo request case with a `portalSubject`
- **WHEN** the handler asks for a clarification with summary "Bedoelt u alleen de kap van maart 2026?" and a hersteltermijn of 12 October
- **THEN** the resident's `vragenAanU` MUST list one open request for that case with that summary and that date
- **AND** the request MUST NOT expose `rationale`, `requestedBy` or `pauseReason`
- @e2e exclude {vragenAanU is read and listed only by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheQuestionsToTheResidentAreScopedAndMinimal; gap: asserts vragenAanU on aanvullingsverzoek, scoped portalSubject, projected fields and that rationale/requestedBy/pauseReason are not projected; copying portalSubject onto the request is in Service/AanvullingsverzoekServiceTest::testTheRequestNamesWhoMayReadItInThePortal; the list showing one open request with summary + date is Portaliq's}

#### Scenario: Someone else's request stays invisible
- **GIVEN** an open request on another resident's case
- **WHEN** the resident reads `vragenAanU`
- **THEN** the request MUST NOT be returned
- @e2e exclude {scope enforcement happens in Portaliq's collection reader; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheQuestionsToTheResidentAreScopedAndMinimal; gap: asserts scopeField portalSubject only; the filtering itself is Portaliq's reader}

### Requirement: A case says who must act (REQ-SRPD-002)
The case schema MUST carry `portalTurn`, a calculation that is `applicant` when
`waitingOnApplicant` is true or `waitingOn` is `applicant`, `thirdParty` when `waitingOn` is
`thirdParty`, `us` otherwise, and empty when the case has an `endDate`. The citizen case
projection MUST include `portalTurn`, `waitingOnApplicant` and `waitingOn`. The `mijnZaken`
collection MUST declare `turnField: 'portalTurn'`, `dueField: 'deadline'` and value labels on
`portalTurn`, so a case card reads "Wacht op u" when it is `applicant` and "In behandeling" when it is
`thirdParty` or `us`. A closed case MUST show no such line. This is a new requirement.

#### Scenario: The case waits on the resident
- **GIVEN** a running case with an open aanvullingsverzoek
- **WHEN** the resident's overview lists the case
- **THEN** the case card MUST read "Wacht op u"
- @e2e exclude {the case card is drawn by Portaliq; dossiq UI does not show portalTurn; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheCaseCardSaysWhoIsAtTurnAndWhereTheCaseStands; gap: asserts turnField portalTurn and valueLabels applicant->'Wacht op u'; the portalTurn calculation (applicant when an aanvullingsverzoek is open) is asserted by no unit test}

#### Scenario: The card reads one declared field
- **GIVEN** the `mijnZaken` collection
- **WHEN** portaliq normalises the manifest
- **THEN** `turnField` MUST be `portalTurn` and `portalTurn` MUST be a projected field
- @e2e exclude {manifest shape normalised by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheCaseCardSaysWhoIsAtTurnAndWhereTheCaseStands}

#### Scenario: The case waits on the organisation
- **GIVEN** a running case in a status whose `waitingOn` is `us` and no open request
- **WHEN** the overview lists it
- **THEN** the card MUST read "In behandeling"
- @e2e exclude {the case card is drawn by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheCaseCardSaysWhoIsAtTurnAndWhereTheCaseStands; gap: asserts valueLabels us/thirdParty->'In behandeling'; the calculation giving 'us' (and empty on an ended case) is asserted by no unit test}

### Requirement: A case hands the portal its steps (REQ-SRPD-003)
The provider MUST answer `caseSteps(caseId)` with the case type's statuses in `order`, folded
so that consecutive statuses sharing a public label form one step. Each step MUST carry the
public label (or the status name when none is declared), the public description, a state
`done`, `current` or `todo`, and for a done or current step the date the case entered it. The
`mijnZaken` collection MUST declare it as `steps` with the label "Waar staat uw aanvraag?".
The steps MUST come from the case type and never from the page. This is a new requirement.

#### Scenario: A Woo request in assessment
- **GIVEN** a case of the seeded Woo type in status "Zoeken documenten"
- **WHEN** portaliq asks `caseSteps` for it
- **THEN** the answer MUST hold five steps: Ontvangen (done), In behandeling (current), Besluit, Besluit genomen and Afgerond (todo), Afgerond being the closing status's public label as boards rijkshuisstijl/PtOverview, kvk/PtOverview and zuiddrecht/PtCaseTypeDisplay draw it (its status name stays Afgehandeld)
- @e2e exclude {caseSteps() is a provider answer drawn by Portaliq ('Waar staat uw aanvraag?'); asserted in tests/Unit/Portal/CaseStepsTest.php::testTheSeededWooTypeFoldsToFiveSteps; gap: uses a synthetic fixture whose last label is 'Afgehandeld', not the seeded type; the shipped 81-woo-verzoek fold is in ShippedCaseTypePublicStepsTest::testEveryShippedCaseTypeFoldsToItsPublicSequence but reads 'Received...Completed', not 'Afgerond' - the THEN's labels look stale; current/done for 'Zoeken documenten' on the seeded type is not asserted}

#### Scenario: Another resident's case
- **GIVEN** a case id that is not in the resident's `mijnZaken`
- **WHEN** portaliq asks for its steps on the resident's behalf
- **THEN** portaliq MUST refuse before calling the provider, as it does for `caseTimeline`

### Requirement: A case names its handling team in public words (REQ-SRPD-004)
The case schema MUST carry `assignedGroupPublicName`, a calculation over the handling team's
public name, empty when the team declares none. It MUST be on the citizen detail fields. An
internal team name MUST never reach the portal. This is a new requirement.

#### Scenario: A team without a public name
- **GIVEN** a case handled by a team that declares no public name
- **WHEN** the resident opens the case
- **THEN** "Behandeld door" MUST NOT be shown
- @e2e exclude {'Behandeld door' is a label on Portaliq's case page; dossiq UI does not show assignedGroupPublicName; asserted in tests/Unit/Settings/RegisterSchemaGroupFieldsTest.php::testThePublicNameIsReadThroughTheRoleBoundToTheGroup; gap: asserts the assignedGroupPublicName calculation reads only @ref.team.publicName through the ncGroupId lookup; an absent publicName evaluating to empty is not evaluated, and hiding 'Behandeld door' is Portaliq's}

### Requirement: A case names the organisation that handles it in public words
The case schema MUST carry `organisationPublicName`, a plain string naming the organisation
that handles the case as a resident reads it (Gemeente Zuiddrecht, Dienst Voorbeeldregelingen).
It MUST be on the citizen case fields, so a portal that shows cases of more than one
organisation can put it in front of a case row and over the open case (board
rijkshuisstijl/PtOverview). It MUST NOT hold an OIN or RSIN; those are `competentAuthority`
and `sourceOrganisation`. Empty means the portal names the organisation itself.

#### Scenario: Cases at three organisations
- **GIVEN** Esther van Dam's cases MVZ-2026-1187, DVR-2026-33019 and Z-2026-04412 in the voorbeeldzaken example set
- **WHEN** portaliq projects them to the citizen case fields
- **THEN** each MUST carry its organisation: Ministerie van Voorbeeldzaken, Dienst Voorbeeldregelingen and Gemeente Zuiddrecht

#### Scenario: A case without one
- **GIVEN** a case whose `organisationPublicName` is empty
- **WHEN** a portal line reads `{organisationPublicName} · {identifier}`
- **THEN** the organisation part MUST be left out, not drawn empty

### Requirement: The resident pages are declared, and none of them is a menu entry (REQ-SRPD-005)
The citizen contribution MUST declare the pages `overzicht`, `mijnZaken`, `berichten` and
`verzoeken` with the blocks of design D4, using only block types and keys portaliq
`site-mijn-omgeving-components` defines (`tasks`, `inbox`, `cases`, `steps`, `documents`,
`timeline`, `collection`, `detail`, `action`, `cta`, `citizenCase`). `overzicht` MUST declare
`home: true`. `mijnZaken` MUST be a record page on the case collection, so opening a case
lands on it with that case chosen. Its open-question block MUST be a `tasks` block on
`vragenAanU` with `recordField: case`. "Bericht sturen" MUST be a `cta` on `replyToMessage` with
`withRecord: true`, and `replyToMessage` MUST declare `recordField: 'caseId'`. Every resident page MUST
declare `menu: false`, so the site menu shows one "Zaken" and one "Berichten", both portaliq's
own. The case page MUST hold, in this order, the open question for the case, the steps, the
documents, "Wat er is gebeurd", and beside them the facts, "Bericht sturen" and the
withdrawal.

#### Scenario: One Zaken, one Berichten
- **GIVEN** a resident signed in on a site where portaliq honours `menu: false`
- **WHEN** the menu is built
- **THEN** "Zaken" and "Berichten" MUST each appear once
- **AND** no dossiq page MUST appear as a menu entry
- @e2e exclude {the site menu is Portaliq's; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheResidentPagesShareOneGroupAndDoNotRepeatTheSiteSections; gap: asserts every resident page declares menu:false; 'Zaken' and 'Berichten' appearing once is Portaliq's menu build}

#### Scenario: No placeholder block names
- **GIVEN** the declared resident pages
- **WHEN** portaliq normalises them
- **THEN** no block MUST be dropped as an unknown type
- @e2e exclude {normalisation happens in Portaliq; asserted in tests/Unit/Portal/PortalCasePageTest.php::testEveryBlockResolvesWithinTheContribution; gap: asserts every block resolves to a declared collection/action/page and the case page's exact type list (testTheCasePageCarriesTheResidentsOwnCase); no test checks the block types against Portaliq's site-mijn-omgeving-components vocabulary}

#### Scenario: Only this case's question
- **GIVEN** a resident with open questions on cases 2026-0003 and 2026-0004
- **WHEN** case 2026-0003 is open on the case page
- **THEN** the tasks block MUST list only the question on 2026-0003
- @e2e exclude {the case page is Portaliq's; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheCasePageAsksOnlyAboutTheCaseOnScreen; gap: asserts the case page's tasks block on vragenAanU with recordField case; listing only 2026-0003's question is Portaliq's filter}

#### Scenario: A case opens on its page
- **GIVEN** the resident's case 2026-0003 in portaliq's case list
- **WHEN** they open it
- **THEN** the page `mijnZaken` MUST open with the open question first, the steps, "Documenten", "Wat er is gebeurd", "In het kort" and "Verzoek intrekken"
- @e2e exclude {the case page is Portaliq's; asserted in tests/Unit/Portal/PortalCasePageTest.php::testTheCasePageCarriesTheResidentsOwnCase; gap: asserts blocks citizenCase(outcome), steps, tasks, detail, documents, timeline, cta, citizenCase - the open question is no longer first, so the THEN's order ('open question first ... In het kort ... Verzoek intrekken') is stale vs 'The facts come before the documents'}

### Requirement: Dossiq offers its start points to the signed-out home (REQ-SRPD-006)
Each action a resident may start without a dossier, `startWooVerzoekAlgemeen`,
`createBezwaar` and `createKlacht`, MUST carry a one-sentence `summary` of at most 200
characters and the `audiences` it serves, a subset of dossiq's audiences, so a site page can list them as
"Wat wilt u regelen?" tiles. A visitor who is not signed in and picks one MUST be asked to
sign in before the form opens.

#### Scenario: The home lists what a resident can arrange
- **GIVEN** a site page with the start points widget and dossiq installed
- **WHEN** a signed-out visitor opens it
- **THEN** it MUST list "Informatie opvragen (Woo-verzoek)", "Bezwaar maken" and "Klacht indienen" with their summaries
- @e2e exclude {the start points widget renders on a Portaliq site page; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheStartPointsCarryTheirOwnSentence; gap: asserts bezwaar/klacht labels, a <=200-char summary and audiences [citizen, client]; the Woo start's label/summary is in testTheWooRequestHasADoorWithoutADossier; the widget listing and the sign-in prompt are Portaliq's}

### Requirement: REQ-PORTAL-030: The citizen contribution MUST offer the resident's permits as products tagged with their theme

Dossiq MUST record a `permit` for the resident when a case whose case type declares `issuesPermit` gets a granted decision, with the decision's validity and the details the case type names, and MUST mark it revoked when a later decision revokes it. The citizen contribution MUST declare a collection `mijnVergunningen` on schema `permit`, scoped by `portalSubject`, with `kind: products`, the permit's `theme`, and the title, validity, meta and count fields portaliq's products contract reads. It MUST NOT project a revoked permit. It MUST declare an `update` action that asks for a new licence plate by opening a change case, and MUST NOT let the portal write the permit itself.

#### Scenario: a granted resident permit shows on the theme page
- **WHEN** a "Parkeervergunning bewoners" case of resident S gets a granted decision effective 1 January 2026 until 31 December 2026
- **THEN** a permit for S exists with theme `parkeren`, title "Bewonersvergunning binnenstad", the licence plate from the case and those dates
- **AND** dossiq's citizen contribution for S lists it in `mijnVergunningen` with `kind: products`
- @e2e exclude cross-app render belongs to portaliq's ThemeOverview e2e; the contribution and the issuing are covered by PHPUnit

#### Scenario: a revoked permit leaves the list
- **WHEN** a later decision on that case revokes the permit
- **THEN** the permit's status is `revoked` and it is no longer in the collection
- @e2e exclude backend listener; covered by PHPUnit

#### Scenario: the resident asks for a new licence plate
- **WHEN** resident S submits "Kenteken wijzigen" with plate GZ-123-X on her permit
- **THEN** a change case is opened with the permit and the new plate, and the permit's plate is unchanged until that case is decided
- @e2e exclude cross-app write path; covered by PHPUnit and portaliq's action e2e

#### Scenario: another resident's permit
- **WHEN** resident T reads `mijnVergunningen`
- **THEN** S's permit is not returned
- @e2e exclude scope check; covered by PHPUnit

#### Scenario: the permit card writes the plate and the visitor hours as the board
- **GIVEN** resident S holds a resident permit with plate `GZ482K` and a visitor permit with `bezoekersurenOver` 26
- **WHEN** portaliq draws them on the theme page Parkeren
- **THEN** `mijnVergunningen` declares `kenteken` with `format: nl-licence-plate` and `bezoekersurenOver` as a meta field with the template "Nog {value} bezoekersuren over", so the cards read "Kenteken GZ-482-K" and "Nog 26 bezoekersuren over" as board ThemeOverview draws them
- @e2e exclude declaration; pinned by `CitizenManifestPermitTest::testThePermitCardWritesThePlateAndTheHoursLeftAsTheBoard`, the rendering is portaliq's

### Requirement: The Woo request form asks dates as dates and the requester as a choice (REQ-WDI-004)

Both Woo request actions (`startWooVerzoek`, `startWooVerzoekAlgemeen`) SHALL declare `periodeVan` and `periodeTot` with `input: date`, and `verzoekerType` as choices whose Dutch words (Inwoner, Journalist, Organisatie) stand over the values the route keeps.

#### Scenario: The period step
- GIVEN a resident opens the Woo request from the overview tile or from a dossier
- WHEN she reaches the period step
- THEN the two dates are asked as dates
- @e2e exclude pinned by `PortalContributionProviderTest::testTheWooRequestAsksDatesAsDatesAndTheRequesterAsAChoice`; the rendering is portaliq's

### Requirement: The Woo request starts from the signed-in resident's name and e-mail address

Both Woo request actions MUST declare `prefill: name` on `verzoekerNaam` and `prefill: email` on `verzoekerEmail`, so portaliq starts those fields from the signed-in resident's own details. The resident MUST still be able to change them.

#### Scenario: Step 3 knows who is asking
- GIVEN Henk Bakker is signed in to the portal
- WHEN he reaches "Uw gegevens" in the Woo request
- THEN his name and e-mail address are already filled in
- @e2e exclude pinned by `PortalContributionProviderTest::testTheWooRequestPrefillsTheRequesterFromTheProfile`; the filling itself is portaliq's and pinned there

### Requirement: A case records the day its decision was sent (REQ-CAP-001)

Sending a decision SHALL write the day it went out on its case, in the
server-set date field `decisionSentOn`. A later decision on the same case SHALL
overwrite it. A decision without a case SHALL write nothing.

#### Scenario: Sending a decision stamps its case

- **GIVEN** a case with a signed decision
- **WHEN** the decision is sent on 2026-09-01
- **THEN** the case SHALL carry `decisionSentOn` 2026-09-01
- @e2e exclude {a server-side stamp; asserted in tests/Unit/Service/RemedyTermBindingTest.php::testSendingStampsTheDaySentOnTheCase}

### Requirement: The requester answers a question from Mijn zaken, and the answer lands on the open request (REQ-WDS-001)

The citizen manifest SHALL declare an endpoint action `beantwoordVraag` on the collection `vragenAanU`, for the audiences `citizen` and `client`, scoped to the row's `portalSubject`. It SHALL take `antwoord` (text, required, at most 4000 characters). It SHALL declare `files: {field: bijlagen, max: 5, maxBytes: 10485760}`, so the requester can add up to five files of at most 10 MB under "Bestanden toevoegen" (board CaseWooRequest); portaliq forwards them multipart (portaliq row-action-carries-files REQ-RAF-001). dossiq SHALL check the number and size again and refuse with 422 before anything is written, and SHALL store each file in the case's folder, where the document projection files it as an incoming document; a file that cannot be stored SHALL be logged and SHALL NOT undo the answer. dossiq SHALL accept it only for a request in the state `open` on a case of the same portal subject; any other request SHALL be refused with 404 and nothing written. On acceptance dossiq SHALL call `AanvullingsverzoekResolutionService::recordAnswer(caseId, received: [], complete: false, userId: 'portal', when: now)`, store the text on the request as the requester's answer, and call `ApplicantPortalActs::recordWrite()` with act `answer`, naming `documents` among the fields when files were stored, so the handler is told. The request SHALL stay `open` and the term SHALL stay paused until the handler records the request complete, as `termijn-pause-extension` already requires.

#### Scenario: The requester answers the clarification question
- **GIVEN** a Woo case 2026-0087 with an open `aanvullingsverzoek` of kind `verduidelijking`, asked on 6 October 2026
- **WHEN** the requester sends the answer "Het gaat om de speeltuinen in Oosthaven, 2023 tot nu" through `beantwoordVraag`
- **THEN** the request carries that answer and stays `open`
- **AND** the handler gets one notification and one timeline entry on the case
- **AND** the term of the case is still paused
- e2e: `tests/e2e/woo-dossier-shared-with-the-requester.spec.ts` "the requester answers the clarification question"

#### Scenario: The answer brings a file
<!-- @e2e exclude Multipart through portaliq's live forward; proven by PortalWooAnswerTest::testTheAttachmentsAreFiledOnTheCase (file stored on the case) and portaliq's PortalRowActionControllerTest::testDeclaredFilesAreForwardedWithTheBody. Live pass: the e2e above with a file added. -->
- **GIVEN** the same open request
- **WHEN** the requester adds `speeltuinen.pdf` under "Bestanden toevoegen" and sends the answer
- **THEN** `speeltuinen.pdf` is stored in the case's folder and shows among the case's incoming documents
- **AND** the handler's notification names the documents with the answer

#### Scenario: Somebody else's question is not answerable
<!-- @e2e exclude Fail-closed scope check at the portal seam; proven by PortalWooAnswerTest::testAnotherSubjectsRequestIsRefused, which asserts 404 and zero writes. -->
- **GIVEN** an open request whose `portalSubject` is not the caller's
- **WHEN** `beantwoordVraag` names it
- **THEN** the answer is 404 and nothing on the request or the case changes

#### Scenario: An answered request is not answered twice
<!-- @e2e exclude State guard; proven by PortalWooAnswerTest::testAClosedRequestIsRefused. -->
- **GIVEN** a request the handler closed as complete
- **WHEN** `beantwoordVraag` names it
- **THEN** the answer is 404 and nothing is written

### Requirement: The applicant reads the decision date and the state of the term (REQ-WDS-002)

The applicant term note is a capability of every case type, not of one procedure (decision 182). On every save of a case, dossiq SHALL write on the case, which is the row the portal reads, `legalDecisionDate`, the date part of the case `deadline` that `one-term-engine` keeps, and `termNote`, one sentence of at most 200 characters. dossiq SHALL compute no date for either, and SHALL write only the fields whose value changed. `termNote` SHALL read:

- while a request for completion (`aanvullingsverzoek`) is open, which the case carries as `waitingOnApplicant` with `waitingOnApplicantSince`: "De termijn staat stil sinds {day}. Hij loopt weer zodra wij uw antwoord hebben.", where `{day}` is the day the request was sent, in words;
- after an extension: "Wij hebben de termijn met {period} verlengd. De reden: {reason}", where `{period}` is the case type's `extensionPeriod` in words (`P14D` reads "twee weken") and `{reason}` is the reason of the last `extend` entry in the case's lifecycle journal. A case type whose period cannot be read as one unit gives "Wij hebben de termijn verlengd." A sentence longer than 200 characters SHALL be cut and end in "…";
- otherwise: empty.

While the term stands still, `legalDecisionDate` SHALL be empty: the date is not known until the term runs again. Both fields SHALL be on the fields of the citizen cases collection.

The Woo case type takes part by its configuration alone: its `extensionPeriod` is `P14D` (Woo art. 4.4 lid 2, two weeks), and its extension reason is the reason the handler gives when extending.

#### Scenario: A paused term says why and gives no date
- **GIVEN** a Woo case with an open `aanvullingsverzoek` asked on 6 October 2026
- **WHEN** the case is saved
- **THEN** `termNote` reads "De termijn staat stil sinds 6 oktober 2026. Hij loopt weer zodra wij uw antwoord hebben."
- **AND** `legalDecisionDate` is empty
- e2e: `tests/e2e/woo-dossier-shared-with-the-requester.spec.ts` "a paused term says why"

#### Scenario: An extension is told with its reason
<!-- @e2e exclude Text projection; proven by ApplicantTermNoteListenerTest::testAnExtensionWritesItsReasonAndTheTermsDeadline, which reads the reason from the case's journal, the period from the case type, and the deadline the statutory term's listener wrote into the same save. -->
- **GIVEN** a Woo case extended once with the reason "Wij moeten derden om hun mening vragen."
- **WHEN** the case is saved
- **THEN** `termNote` reads "Wij hebben de termijn met twee weken verlengd. De reden: Wij moeten derden om hun mening vragen."
- **AND** `legalDecisionDate` is the date part of the case deadline

#### Scenario: Another case type tells its own period
<!-- @e2e exclude Text projection; proven by ApplicantTermNoteTest::testThePeriodIsToldInWords, which runs the periods case types ship (P14D, P42D, P1M) and the unreadable ones. -->
- **GIVEN** a case of a type whose `extensionPeriod` is `P42D`, extended once with the reason "Het advies is nog niet binnen."
- **WHEN** the case is saved
- **THEN** `termNote` reads "Wij hebben de termijn met zes weken verlengd. De reden: Het advies is nog niet binnen."

#### Scenario: The request closes and the date is back
<!-- @e2e exclude State projection; proven by ApplicantTermNoteListenerTest::testAClosedRequestClearsTheSentenceAndBringsTheDateBack. -->
- **GIVEN** a case whose `termNote` says the term stands still
- **WHEN** the handler closes the request and the case is saved
- **THEN** `termNote` is empty and `legalDecisionDate` is the date part of the case deadline

### Requirement: The requester sees where the decision became public (REQ-WDS-003)

When `wooPublicationStatus` becomes `published`, dossiq SHALL write `resultLink` `{label: "Bekijk wat openbaar is gemaakt", url: wooPublicationUrl}` on the portal case. When it becomes `withdrawn`, dossiq SHALL clear `resultLink`. dossiq SHALL never write a `resultLink` whose url is not the case's `wooPublicationUrl`.

#### Scenario: The link appears after publishing
- **GIVEN** a Woo case whose decision dossiq has just published into OpenCatalogi
- **WHEN** the requester opens the case in Mijn zaken
- **THEN** the case shows "Bekijk wat openbaar is gemaakt", linking to the publication
- e2e: `tests/e2e/woo-dossier-shared-with-the-requester.spec.ts` "the link appears after publishing"

#### Scenario: The link goes with a withdrawn publication
<!-- @e2e exclude State projection; proven by WooPortalResultLinkTest::testWithdrawingClearsTheLink. -->
- **GIVEN** a published Woo case with a `resultLink`
- **WHEN** the publication is withdrawn
- **THEN** `resultLink` is empty

### Requirement: A clarification asks one question in plain words (REQ-WDS-004)

An `aanvullingsverzoek` SHALL accept the kind `verduidelijking` on a case of the Woo case type only. It SHALL carry one `summary` (the question) and no `missingItems`. `recordAnswer()` on it SHALL accept an empty `received` list with `complete` true once an answer is stored. The question the requester reads SHALL be the `summary` as written. The Woo legal ground the handler names (Woo art. 4.1 lid 5) SHALL stay at the desk.

#### Scenario: A clarification is asked on a Woo case
<!-- @e2e exclude Schema and service contract; proven by WooClarificationTest::testAClarificationHasNoItems and ::testItClosesOnceAnswered. -->
- **GIVEN** a Woo case in the status Ontvangst
- **WHEN** the handler asks "Over welke speeltuinen en welke jaren gaat uw verzoek?" as a `verduidelijking`
- **THEN** the request is open with that question and no items
- **AND** the term of the case stands still

#### Scenario: A clarification is refused on another case type
<!-- @e2e exclude Validation; proven by WooClarificationTest::testOnlyAWooCaseTakesAClarification. -->
- **GIVEN** a case of the type Omgevingsvergunning
- **WHEN** a request of kind `verduidelijking` is created on it
- **THEN** it is refused and nothing is stored

### Requirement: The requester never reads the officer's work on a Woo case (REQ-WDS-005)

No collection, field or document the citizen manifest offers SHALL carry a Woo document assessment, the search plan or corpus of the request, a redaction proposal, the name of a reviewer, or a document whose status is not `final` or `archived`. The rule of `PortalCaseDocuments` SHALL hold for the Woo case type without exception.

#### Scenario: Assessments stay at the desk
<!-- @e2e exclude Negative projection; proven by WooRequesterSeesNoDeskWorkTest, which walks every collection and field the citizen manifest declares and fails on any Woo assessment, corpus or reviewer key. -->
- **GIVEN** a Woo case with 40 assessed documents, 12 of them withheld
- **WHEN** the requester opens the case in Mijn zaken
- **THEN** no assessment, ground, reviewer or unpublished document is in any answer to the portal

### Requirement: A resident may propose a change to what they supplied (REQ-PORTAL-015)
The contribution MUST declare a `propose-change` action on `case`, scoped by
`portalSubject`, whose `proposable` list holds only `title` and
`description`, and `mijnZaken` MUST name it in its row actions. The case page
MUST place portaliq's proposal queue for the case in a Voorstellen tab with the
count of open proposals, as board PtReviewProposal draws it.

#### Scenario: A resident proposes a better subject line
- **GIVEN** a resident viewing their case "Lantaarnpaal kapot" in the portal
- **WHEN** they propose the title "Lantaarnpaal kapot bij Dorpsstraat 4"
- **THEN** a proposal MUST be queued for that case with the old and the new title
- **AND** the handler MUST see it on the case page's Voorstellen tab ("Voorstellen 1") and accept it, after which the case carries the new title

#### Scenario: A status cannot be proposed
- **GIVEN** the same resident
- **WHEN** a proposal names the field `status`
- **THEN** portaliq MUST refuse it, because `status` is not in the `proposable` list
- @e2e exclude {the proposal is submitted and refused inside Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testAResidentMayProposeOnlyWhatTheySupplied; gap: asserts proposable is exactly [title, description] and excludes status; the refusal itself is Portaliq's}

### Requirement: The case collection reaches the audiences a portal login carries (REQ-PORTAL-009)
The portal contribution MUST serve the case collection `mijnZaken` to the
`client` audience, which DigiD and eIDAS sessions carry, and to the `supplier`
audience, which eHerkenning sessions carry, as well as to `citizen`. It MUST
stay scoped by `portalSubject` for every audience.

#### Scenario: A resident signed in with DigiD sees their case
- **GIVEN** a resident with a dossiq case whose `portalSubject` is theirs, signed in to the portal with DigiD
- **WHEN** they open "My cases"
- **THEN** the dossiq case MUST be listed
- @e2e exclude {a DigiD session exists only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testAResidentSignedInWithDigidReadsTheirCases; gap: asserts audience client gets the same manifest as citizen; the case being listed under 'My cases' is Portaliq's}

#### Scenario: A company sees only its own cases
- **GIVEN** a company signed in with eHerkenning and another company's case
- **WHEN** the company's session reads the case collection
- **THEN** only the cases filed under its own subject MUST be returned
- @e2e exclude {an eHerkenning session exists only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testACompanyOnEherkenningReadsItsCasesBesideProcurement; gap: asserts the supplier audience's mijnZaken is scoped by portalSubject; returning only the company's cases is Portaliq's reader}

### Requirement: The case list says what is a case and when it is closed (REQ-PORTAL-010)
`mijnZaken` MUST declare `kind: 'cases'` and `closedField: 'isFinalStatus'`,
and MUST project `isFinalStatus`. A case is closed once its status is final,
whether staff ended it or the resident withdrew it; a withdrawal sets no end
date, so `endDate` cannot be the marker.

#### Scenario: An ended case is listed as closed
- **GIVEN** a resident with one running case and one case on a final status
- **WHEN** they open "My cases" in the portal
- **THEN** the running case MUST be under Open and the ended case under Closed
- @e2e exclude {'My cases' is Portaliq's list; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testTheCaseCollectionIsACasesCollection; gap: asserts kind cases, closedField isFinalStatus (projected, boolean on the schema); the Open/Closed split is Portaliq's}

#### Scenario: A withdrawn case is listed as closed
- **GIVEN** a resident who withdrew a Woo request in the portal, so it sits on the case type's withdrawal status without an end date
- **WHEN** they open "My cases" in the portal
- **THEN** the withdrawn request MUST be under Closed
- @e2e exclude {'My cases' is Portaliq's list; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testAWithdrawnWooRequestIsListedAsClosed}

### Requirement: A company's case carries the branch it was filed for (REQ-PORTAL-011)
A case opened from a portal write MUST carry the branch number the portal
stamped, in `portalBranch`, and `mijnZaken` MUST declare
`branchField: 'portalBranch'`.

#### Scenario: A branch login sees only that branch's cases
- **GIVEN** a company with a case filed for branch 000012345678 and one for another branch
- **WHEN** an employee signs in with eHerkenning restricted to branch 000012345678 and opens "My cases"
- **THEN** only the first case MUST be listed
- @e2e exclude {a branch-restricted eHerkenning session exists only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testTheCaseListNamesItsBranchAndCaseNumberFields; gap: asserts branchField portalBranch, projected; branch filtering is Portaliq's (stamping from the assertion: Controller/PortalWooRequestControllerTest::testTheAssertedBranchReachesTheIntakeAndTheBodysIsIgnored)}

### Requirement: The case number is declared, and no case type admits it without an address check (REQ-PORTAL-012)
`mijnZaken` MUST declare `referenceField: 'identifier'`. A case type MAY carry
`portalIdentityKind`; dossiq MUST NOT offer `reference` in the case type
editor while the portal issues a reference link without checking the address
against the case.

#### Scenario: The option is visibly unavailable
- **GIVEN** a functional administrator editing a case type
- **WHEN** they look at who may reach its cases from the portal
- **THEN** "With a case number and an e-mail address" MUST be shown disabled with the sentence "Available once the portal checks the address against the case."

### Requirement: The case list says where its case types live (REQ-PORTAL-017)
`mijnZaken` MUST declare `caseTypeField: 'caseType'` and
`caseTypeSource: {register: 'dossiq', schema: 'caseType', labelField: 'title'}`,
so a portal administrator can hide a dossiq case type the portal has no
request form for (portaliq `operate-show-per-case-type`, portaliq#907).

#### Scenario: An administrator hides a case type without a form
- **GIVEN** a dossiq case type "Melding openbare ruimte" that no portal request form names
- **WHEN** a portal administrator opens the case types of their portal
- **THEN** "Melding openbare ruimte" MUST be listed under its title, and hiding it MUST keep its cases off "My cases" in that portal
- @e2e exclude {the portal administrator's case type list is Portaliq's admin; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testTheCaseCollectionIsACasesCollection; gap: asserts caseTypeField caseType and caseTypeSource (dossiq, caseType, title); listing/hiding in the portal admin is Portaliq's}

### Requirement: A repeated portal submission returns the first one's answer (REQ-PSM-001)

A portal action endpoint that creates a record SHALL read the `Idempotency-Key` header portaliq relays, and SHALL treat a value that is not 16 to 128 characters of `A-Z`, `a-z`, `0-9`, `_` and `-` as no key. With a key, the endpoint SHALL keep it per action and per resident (the verified `sub`, never the body). A send whose key belongs to a send that made a record SHALL answer that send's status and body and SHALL make nothing; a send whose key belongs to a send that is still being made SHALL answer 409 `{error: submission_processing}` and SHALL make nothing; a send that was refused SHALL let its key go. The same key from another resident or for another action SHALL be a key of its own. Without a key every send SHALL be a first send.

#### Scenario: The resident sends again after a slow answer
<!-- @e2e exclude The resend needs a forward that times out; pinned by PortalWooRequestSubmissionKeyTest::testASecondSendWithTheSameKeyGetsTheFirstCase. Live check: task 3.1. -->

- **GIVEN** a Woo request sent with key K that made case 2026-0115
- **WHEN** the resident sends the same answers again with key K
- **THEN** the answer is 201 with case 2026-0115, and no second case exists

#### Scenario: A resend while the first is still being made
<!-- @e2e exclude A race; pinned by PortalWooRequestSubmissionKeyTest::testASendWhileTheFirstIsBusyIs409. -->

- **GIVEN** a send with key K that is still writing its case
- **WHEN** a second send with key K arrives
- **THEN** it answers 409 `submission_processing` and makes nothing

#### Scenario: A refused send can be corrected
<!-- @e2e exclude Pinned by PortalWooRequestSubmissionKeyTest::testARefusedSendLetsTheKeyGo. -->

- **GIVEN** a send with key K refused for an empty subject
- **WHEN** the resident fills in the subject and sends again with key K
- **THEN** the case is made

### Requirement: The case collection MUST name its outcome fields

The `mijnZaken` collection SHALL declare `outcome` with `labelField` `resultPublicLabel` and `descriptionField` `resultPublicDescription`, and both fields SHALL be among the fields the collection projects, so the portal's case page shows what was decided and why on an ended case.

#### Scenario: An ended case shows its outcome

- **GIVEN** a resident's case on a final status with `resultPublicLabel` "Vergunning verleend" and an explanation in `resultPublicDescription`
- **WHEN** the resident opens the case page
- **THEN** the page shows "Uitkomst" with "Vergunning verleend" and the explanation above the status steps
- @e2e exclude {the case page is Portaliq's; asserted in tests/Unit/Portal/PortalCasePageTest.php::testTheCaseNamesItsOutcomeFields; gap: asserts outcome (resultPublicLabel, resultPublicDescription), both projected; 'Uitkomst' above the steps is Portaliq's render}

### Requirement: The case page MUST place the outcome above its steps

The resident's case page SHALL mount portaliq's case screen with `display: outcome` directly above its `steps` block, because the steps, facts and documents are the page's own blocks and the case screen at the bottom keeps `display: actions`, which shows no outcome (portaliq `case-outcome-block`, REQ-COC-003; board CaseCompleted).

#### Scenario: The closed Woo request of the Zuiddrecht set

- **GIVEN** Sanne de Vries's Woo request "Verlichting fietspad Lindelaan" on its final status with `resultPublicLabel` "Deels openbaar gemaakt"
- **WHEN** she opens it from Mijn zaken, Afgerond
- **THEN** "Uitkomst", "Deels openbaar gemaakt" and the explanation show above "Waar staat uw aanvraag?"
- @e2e exclude {the case page is Portaliq's; asserted in tests/Unit/Portal/PortalCasePageTest.php::testTheOutcomeSitsAboveTheSteps; gap: asserts the citizenCase display:outcome block directly above steps; the Zuiddrecht seed's resultPublicLabel 'Deels openbaar gemaakt' is not asserted}

### Requirement: A case read under a mandate shows its steps and documents (REQ-PORTAL-023)

The `caseSteps` and `caseDocuments` provider methods SHALL read the case and its documents as the system and without RBAC or multitenancy, so the answer does not depend on who is signed in. Portaliq proves the case is the reader's, or one they hold a mandate for, before it asks.

#### Scenario: A mandated reader sees where the case stands
@e2e exclude a mandate needs two portal accounts on a shared instance; covered by PortalCaseStepsTest
- **GIVEN** Linda, signed in as herself, holds a mandate from Henk
- **WHEN** she opens Henk's case on the portal
- **THEN** "Waar staat uw aanvraag?" lists the case type's public steps, with the current one marked

#### Scenario: A mandated reader sees the published documents
@e2e exclude covered by PortalCaseDocumentsTest
- **GIVEN** the same mandate and a final outgoing letter on the case
- **WHEN** Linda opens the case
- **THEN** the letter is listed under Documenten

### Requirement: Every start point has a page and a tile on the overview (REQ-RSP-001)

An action of the resident contribution that carries a non-empty `label`, a non-empty `summary` and
a non-empty `audiences` list, and declares no `recordField`, `rowField` or `attachTo`, is a start
point. For every start point that no resident page offers through an `action` block, the
contribution SHALL declare a page whose `id` is the action id, whose `label` is the action label,
with the resident group, `menu: false` and exactly one block, `{type: action, action: <id>}`. The
overview SHALL carry, right after its `tasks` block, one `{type: cta, page: <id>, label: <action
label>}` per such page; the first of those tiles SHALL carry `groupHeading: Wat kan ik regelen` and
`groupLead: Dit kunt u meteen online regelen.`, so portaliq draws the run under the board's heading.
The rule SHALL read the declaration only; no code names a procedure.

#### Scenario: A resident without a dossier finds the Woo request
@e2e exclude dossiq declares the contribution only; the page renders in portaliq, whose tests/e2e/woo-journey.spec.ts walks it. Asserted in tests/Unit/Portal/ResidentStartPointsTest.php.
- **GIVEN** the citizen or client contribution
- **WHEN** portaliq gathers its start tiles (the first page with an `action` block on the action)
- **THEN** `startWooVerzoekAlgemeen` SHALL have the page `startWooVerzoekAlgemeen`, holding only that action
- **AND** the overview SHALL show a tile "Woo-verzoek indienen" to that page under "Wat kan ik regelen", after "Wat u nog moet doen", as board MyOverview draws it

#### Scenario: What is about one case stays on the case page
@e2e exclude A declaration rule over the manifest, asserted in tests/Unit/Portal/ResidentStartPointsTest.php.
- **GIVEN** `createBezwaar`, `createKlacht` (each with `recordField`), `startWooVerzoek` (`attachTo`) and `changePermitPlate` (`rowField`)
- **WHEN** the resident pages are declared
- **THEN** none of them SHALL get a page of its own

#### Scenario: An action a page already offers gets no second page
@e2e exclude A declaration rule over the manifest, asserted in tests/Unit/Portal/ResidentStartPointsTest.php.
- **GIVEN** a start point that already starts the `verzoeken` page
- **WHEN** the resident pages are declared
- **THEN** it SHALL get no page of its own and no tile on the overview

#### Scenario: A start tile draws its icon
@e2e exclude A declaration rule over the manifest, asserted in tests/Unit/Portal/ResidentStartPointsTest.php and PortalStartsTest.php; drawn by portaliq (tests/tiles-heading.spec.mjs).
- **GIVEN** a start action that carries `icon` or `iconPath`, from the case type's `portalStart` or, for the general Woo request, the board's page-with-a-pen
- **WHEN** the overview's tiles are declared
- **THEN** its tile under "Wat kan ik regelen" SHALL carry that `icon` or `iconPath`, as board zuiddrecht/MyOverview draws an icon before each label
- **AND** its start page SHALL carry neither key

### Requirement: A resident's contact channel from the portal reaches their running cases (REQ-PORTAL-016)
When portaliq raises `PortalContactDetailsChangedEvent`, dossiq MUST set
`communicationChannel` on every case of that portal subject that has not
ended to the matching dossiq channel (`portal`, `email` or `post`), and MUST
record the change on each case's timeline. For `phone` it MUST leave the
channel unchanged and record the preference on the timeline. It MUST NOT
fail portaliq's request.

#### Scenario: A resident asks for letters by post
- **GIVEN** a resident with one running and one ended dossiq case
- **WHEN** they choose "By post" as their contact channel in the portal
- **THEN** the running case MUST carry `communicationChannel: post` and a timeline entry saying so
- **AND** the ended case MUST be unchanged

#### Scenario: A resident asks to be phoned
- **GIVEN** the same resident
- **WHEN** they choose "By phone"
- **THEN** the running case's channel MUST stay as it was and the handler MUST see "The applicant prefers to be phoned." on its timeline

### Requirement: A case's communication channel is a slug, mapped at every boundary (REQ-PORTAL-024)

`case.communicationChannel` MUST hold one of the slugs `email`, `portal`, `post`, `website`, `zgw-api`, or nothing. Every writer that receives another value MUST map it before the write: the ZGW Zaken API maps a `communicatiekanaal` URL to the slug an administrator configured for that URL, else `zgw-api`, so no zaak is refused for its channel; channel intake maps known words to their slug and writes no channel for a word that names none. The value the case arrived as MUST be kept in `communicationChannelSource`, and a zaak read MUST answer with that URL. A repair step MUST convert every stored value outside the slugs the same way, once, and name each converted case in the log.

#### Scenario: A zaak with a channel URL is accepted

- **GIVEN** a ZGW client creating a zaak with `communicatiekanaal` `https://referentielijsten.example/api/v1/communicatiekanalen/1`, a URL no administrator mapped
- **WHEN** dossiq writes the case
- **THEN** the case holds `communicationChannel: zgw-api` and `communicationChannelSource` holds the URL
- **AND** reading the zaak back answers with that same URL
- @e2e exclude ZGW API boundary, covered by PHPUnit `ZgwCommunicationChannelBoundaryTest` and `CommunicationChannelTest`

#### Scenario: Stored values are converted once

- **GIVEN** a case holding `Brief` and a case holding a ZGW URL from before the enum
- **WHEN** the upgrade runs
- **THEN** the first holds `post` and the second `zgw-api`, each with its old value in `communicationChannelSource`, and the step does not run again
- @e2e exclude repair step, covered by PHPUnit `NormaliseCommunicationChannelValuesTest`

### Requirement: A notice to a requester who asked for post becomes a print-and-post task (REQ-PORTAL-025)

When a requester notice is sent for a case whose `communicationChannel` is `post`, dossiq MUST try paper before every other channel: it MUST render the notice as a letter PDF through Filinq, file that letter in the case dossier as an outgoing document, and write a print-and-post task on the case for its handler (the case's assignee and team), naming the letter in the task. The notice's record on the case MUST name the channel `post` and the task (`print-task:<task id>`). Dossiq MUST NOT call an external system to post the letter (decision 28 Nov 2026, 'By post' contact channel, option a). A letter that cannot be made, or a task that cannot be written, MUST be recorded as that channel's refusal and the notice MUST fall through to the next channel. A notice sent twice with the same dedupe key MUST NOT write a second task.

#### Scenario: The acknowledgement of a resident who chose post

- **GIVEN** a running case with `communicationChannel: post`
- **WHEN** its acknowledgement of receipt is sent
- **THEN** a letter PDF of the acknowledgement is filed on the case and the handler has an open task "Print and post: <subject>" on the case
- **AND** the case's outbound communications record the acknowledgement as sent through `post` with that task's id
- @e2e exclude transport wiring, covered by PHPUnit `PaperPostChannelTest` and `RequesterNoticeSenderPaperPostTest`

#### Scenario: Without Filinq the notice still reaches the requester

- **GIVEN** the same case on an instance without Filinq
- **WHEN** the acknowledgement is sent
- **THEN** the `post` channel is recorded as tried with reason code `paper-post-no-letter`
- **AND** the acknowledgement goes out through the next channel that takes it
- @e2e exclude transport wiring, covered by PHPUnit `RequesterNoticeSenderPaperPostTest`

### Requirement: A resident pays the fee of the case they filed through dossiq's pay action (REQ-PFP-001)

Dossiq MUST declare the endpoint action `payFee` for the `citizen` and `client` audiences at `substantial` trust. The action MUST take portaliq's server-built body `{reference, amount, currency, description, returnUrl}` under a verified `X-Portal-Subject` assertion, find the case by its case number, earlier reference or uuid only when its `portalSubject` is the asserted subject, raise a `leges` payment request on that case through shillinq's payment leaf as `app:dossiq`, and answer `{checkoutUrl, paymentIntentId}`. Dossiq MUST NOT compute or store the amount itself.

#### Scenario: the resident's own case gets a checkout

- GIVEN case 2026-0042 with `portalSubject` `subject-ref-anna` and payment state `outstanding`
- WHEN portaliq forwards `payFee` for `subject-ref-anna` with reference `2026-0042` and amount `25.00` EUR
- THEN shillinq is asked to raise a `leges` request of 25.00 EUR on that case
- AND the answer carries shillinq's checkout address and payment intent id
- @e2e exclude {payFee is a Portaliq-forwarded endpoint action under a signed assertion; checkout is Shillinq's; asserted in tests/Unit/Service/Money/PortalFeePaymentTest.php::testTheResidentsOwnCaseGetsALegesRequestAndItsCheckout}

#### Scenario: the resident comes back to the portal page after paying

- GIVEN portaliq forwards `payFee` with the `returnUrl` of the portal request page on this instance
- WHEN shillinq is asked to raise the request
- THEN the request carries that `returnUrl`, so the payment provider sends the resident back to that page (shillinq REQ-RPL-008)
- @e2e exclude {server-to-server forward; the return page is Portaliq's; asserted in tests/Unit/Service/Money/PortalFeePaymentTest.php::testThePortalsReturnAddressIsPassedOn}

#### Scenario: someone else's case is not found

- GIVEN case 2026-0042 belongs to another subject
- WHEN `subject-ref-anna` asks to pay reference `2026-0042`
- THEN the answer is 404 and nothing is raised
- @e2e exclude {Portaliq-forwarded endpoint; no dossiq page; asserted in tests/Unit/Service/Money/PortalFeePaymentTest.php::testSomeoneElsesCaseIsNotFoundAndNothingIsRaised; gap: asserts 404 not_found and no paymentLeaf when the case finder answers null; the subject match itself is in Service/Money/PortalFeeCasesTest::testSomeoneElsesCaseNumberFindsNothing}

#### Scenario: a paid case has nothing to pay

- GIVEN the case's payment state is `paid`
- WHEN the resident asks to pay
- THEN the answer is 409 `nothing_to_pay` and nothing is raised
- @e2e exclude {Portaliq-forwarded endpoint; asserted in tests/Unit/Service/Money/PortalFeePaymentTest.php::testAPaidCaseHasNothingToPay; gap: asserts 409 and nothing raised; the body (error: nothing_to_pay) is asserted in PortalFeePaymentTest::testAWaivedCaseHasNothingToPay}

#### Scenario: without the finance app nobody is sent to pay

- GIVEN shillinq is not installed, refuses dossiq the `payment.request` action, or returns no checkout link
- WHEN the resident asks to pay
- THEN the answer is 503 `payment_unavailable`
- @e2e exclude {Portaliq-forwarded endpoint; asserted in tests/Unit/Service/Money/PortalFeePaymentTest.php::testWithoutTheFinanceAppTheFeeIsUnavailable; gap: asserts 503 payment_unavailable without the leaf; the grant refusal and missing checkout link are testAnAppWithoutTheGrantIsUnavailable / testARequestWithoutACheckoutLinkIsUnavailable (status only)}

#### Scenario: a session below substantial is refused

- GIVEN a portal session at trust `low`
- WHEN it forwards `payFee`
- THEN the answer is 403 and nothing is read or raised
- @e2e exclude {the trust level comes from Portaliq's signed assertion; asserted in tests/Unit/Service/Money/PortalFeePaymentTest.php::testASessionBelowSubstantialIsRefusedBeforeAnythingIsRead}

### Requirement: The portal reads the live payment state of the resident's own case (REQ-PFP-002)

Dossiq MUST declare the endpoint action `feeStatus` for the `citizen` and `client` audiences at `substantial` trust. The action MUST take `{reference}` under a verified `X-Portal-Subject` assertion, find the case by its case number, earlier reference or uuid only when its `portalSubject` is the asserted subject, and answer `{reference, paymentState, paymentStateCheckedAt}` read live from shillinq through `CasePaymentReader::stateOf()` (coordinator decision 29 Nov 2026, option c). The stored, hourly projected `paymentState` stays for lists only. Dossiq MUST NOT store anything for this read, and MUST answer `stale`, never a settled state, when shillinq cannot be read.

#### Scenario: the payer comes back and sees "paid" at once

- GIVEN case 2026-0042 of `subject-ref-anna` whose stored projection still says `outstanding`
- AND shillinq has captured the payment
- WHEN portaliq asks `feeStatus` for `subject-ref-anna` with reference `2026-0042`
- THEN the answer is 200 with `paymentState` `paid`
- @e2e exclude {Portaliq-forwarded endpoint; live state is Shillinq's; asserted in tests/Unit/Service/Money/PortalFeePaymentStatusTest.php::testTheOwnCaseAnswersTheLiveStateFromShillinq}

#### Scenario: an unreadable ledger is not "nothing owed"

- GIVEN shillinq is not installed or its leaf fails
- WHEN portaliq asks `feeStatus`
- THEN the answer is 200 with `paymentState` `stale`
- @e2e exclude {Portaliq-forwarded endpoint; asserted in tests/Unit/Service/Money/PortalFeePaymentStatusTest.php::testAnUnreadableLedgerIsAnsweredAsStaleNotAsNothingOwed; gap: stateOf() is mocked to answer stale; that CasePaymentReader answers stale without Shillinq or on a failing leaf is in Service/Money/CasePaymentReaderTest::testWithoutShillinqTheStateIsStaleAndNotNotRequired and CasePaymentReaderLeafTest::testALeafThatThrowsIsLoggedWithTheCaseAndReadsAsStale}

#### Scenario: someone else's case is not found

- GIVEN case 2026-0042 belongs to another subject
- WHEN `subject-ref-anna` asks `feeStatus` for reference `2026-0042`
- THEN the answer is 404 and shillinq is not asked
- @e2e exclude {Portaliq-forwarded endpoint; asserted in tests/Unit/Service/Money/PortalFeePaymentStatusTest.php::testSomeoneElsesCaseIsNotFoundAndNothingIsRead}

#### Scenario: a session below substantial is refused

- GIVEN a portal session at trust `low`
- WHEN it asks `feeStatus`
- THEN the answer is 403 and nothing is read
- @e2e exclude {the trust level comes from Portaliq's signed assertion; asserted in tests/Unit/Service/Money/PortalFeePaymentStatusTest.php::testASessionBelowSubstantialIsRefusedBeforeAnyRead}

### Requirement: The case page lists the open requests of that case (REQ-PCN-001)

The questions collection `vragenAanU` MUST declare `caseField: case`, the field
that holds the case a request for completion belongs to, so the portal's case
page can list that case's open requests above its status steps.

#### Scenario: A request for completion shows on its case
- GIVEN a case with an open request for completion for the resident
- WHEN the resident opens that case in the portal
- THEN the portal reads `vragenAanU` and lists the request, because its `case` holds the case's id
- @e2e exclude {the case page is Portaliq's; asserted in tests/Unit/Portal/CitizenManifestGoldenTest.php::testTheDeclarationsAreUnchanged; gap: vragenAanU caseField: case is pinned only by the golden snapshot tests/Unit/golden/citizen-manifest.json, no named assertion; listing the request on the case page is Portaliq's}

### Requirement: The case carries the planned decision date (REQ-PCN-002)

The case MUST carry `plannedDecisionDate`, the date part of the handler's
`plannedEndDate`, written on every save of the case, and empty when the
handler planned no end date. `mijnZaken` MUST project it.

#### Scenario: The handler plans an end date
- GIVEN a case whose `plannedEndDate` is `2026-12-15T00:00:00+01:00`
- WHEN the case is saved
- THEN `plannedDecisionDate` is `2026-12-15`
- @e2e exclude {plannedDecisionDate is a save-time field read only by Portaliq; dossiq's UI does not show it; asserted in tests/Unit/Listener/ApplicantTermNoteListenerTest.php::testThePlannedEndDateBecomesThePlannedDecisionDate}

#### Scenario: No end date is planned
- GIVEN a case without a `plannedEndDate` that carries a `plannedDecisionDate`
- WHEN the case is saved
- THEN `plannedDecisionDate` is cleared
- @e2e exclude {save-time field read only by Portaliq; asserted in tests/Unit/Listener/ApplicantTermNoteListenerTest.php::testNoPlannedEndDateClearsThePlannedDecisionDate; gap: clears it for an unreadable plannedEndDate ('binnenkort'); the THEN's case with NO plannedEndDate at all is not run}

### Requirement: A case type may name the action at each status (REQ-PCN-003)

The case type MAY declare `portalStatusActions`, an object keyed by status
whose entries are `{label, kind, target}` with `kind` one of `task`, `page`
or `action`. A case type that declares none offers no button at any step.

#### Scenario: A case type names the action at "In behandeling"
- GIVEN a case type with `portalStatusActions` naming a `task` at its current status
- WHEN the resident opens a case of that type in the portal
- THEN the portal shows a button with that label at the current step
- @e2e exclude {the button is on Portaliq's case page; dossiq's editor has no portalStatusActions field; asserted in tests/Unit/Settings/ZuiddrechtOmgevingsvergunningStatusActionsTest.php::testTheCaseTypeDeclaresTheButtonInThePortalsShape; gap: asserts a shipped case type declares portalStatusActions (label, kind task, target); keying at 'In behandeling' is testTheRoleKeysTheButtonAtInBehandeling; the button itself is Portaliq's}

### Requirement: A co-applicant reads the cases shared with them (REQ-PORTAL-031)

Dossiq MUST declare, for the `citizen` and `client` audiences, a collection `sharedCases` (label "Gedeelde zaken") on the `case` schema that is scoped by a one-hop `via` over the `role` schema: role rows whose `portalSubject` is the signed-in resident's subject and whose `genericRole` is `co_initiator`, joined to the case their `case` field names. The collection MUST NOT carry a `scopeField`, MUST NOT be of kind `cases`, and MUST project exactly the fields "Mijn zaken" projects to a resident. "Mijn zaken" MUST keep its `portalSubject` scope and MUST NOT read role rows (decision 2026-11-30T10:50Z, option c). The resident pages MUST include a page `sharedCases` with the collection and its detail and no action.

A role row's `genericRole` MUST be copied from its role type's `genericRole` in the same save, on every create and update of the row; a value the save carries MUST be replaced, and a row whose role type names no generic role, or cannot be read, MUST be saved without one. A role row's `portalSubject` is the pseudonymous portal subject reference of the resident the row seats, never a BSN.

#### Scenario: the co-applicant sees the shared case

- GIVEN case 2026-0042 of `subject-ref-anna`
- AND a role row on that case with role type "Mede-aanvrager" (generic role `co_initiator`) and `portalSubject` `subject-ref-bram`
- WHEN `subject-ref-bram` opens "Gedeelde zaken"
- THEN case 2026-0042 is listed with the fields "Mijn zaken" shows
- AND "Mijn zaken" of `subject-ref-bram` does not list it
- @e2e exclude needs two DigiD dev sessions; declaration pinned by PHPUnit `SharedCaseCollectionTest`, the join by portaliq's via reader tests

#### Scenario: another role on the case grants nothing

- GIVEN a role row on case 2026-0042 with role type "Belanghebbende" (generic role `stakeholder`) and `portalSubject` `subject-ref-carla`
- WHEN `subject-ref-carla` opens "Gedeelde zaken"
- THEN case 2026-0042 is not listed
- @e2e exclude covered by PHPUnit `SharedCaseCollectionTest` (the `when` condition) and `RoleGenericRoleStampListenerTest`

#### Scenario: a typed generic role is replaced

- GIVEN a role row saved with role type "Belanghebbende" and `genericRole` `co_initiator` in its payload
- WHEN the row is stored
- THEN it carries `genericRole` `stakeholder`
- @e2e exclude pre-persist hook, covered by PHPUnit `RoleGenericRoleStampListenerTest`

#### Scenario: an unreadable role type fails closed

- GIVEN the role type of a role row cannot be read
- WHEN the row is stored
- THEN it carries no `genericRole` and a warning is logged
- @e2e exclude pre-persist hook, covered by PHPUnit `RoleGenericRoleStampListenerTest`

### Requirement: A co-applicant named on the portal is seated on the case (REQ-PORTAL-032)

When a case is received (created outside draft, or a draft sent) carrying `coApplicantSubject`, Dossiq MUST seat that subject on the case as a role row of the case type's role type whose `genericRole` is `co_initiator` (an instance-wide `co_initiator` role type without a case type when the case type has none of its own), with `portalSubject` the subject, `participant` `subject:<subject>`, and `name` the case's `coApplicantName` or "Mede-aanvrager". The value is written by portaliq's `namedResident` step (portaliq REQ-RSP-017), which provisions the co-applicant's own DigiD account from the number the applicant typed and never hands that number on, so Dossiq MUST NOT receive or store the co-applicant's BSN (decision 2026-11-30T13:05Z, option a). The row MUST be written as the system, MUST be written once however often the receipt is heard, and MUST NOT be written when the case type has no `co_initiator` role type. A failure MUST NOT stop the receipt. The co-applicant reaches the case through "Gedeelde zaken" (REQ-PORTAL-031) only after signing in with their own DigiD, because the provisioned account stays pending until then.

#### Scenario: the named partner is seated

- GIVEN a joint case received with `coApplicantSubject` `subject-ref-bram` and `coApplicantName` "Bram de Vries", whose case type declares role type "Mede-aanvrager" (generic role `co_initiator`)
- WHEN the receipt is heard
- THEN the case has one role row of "Mede-aanvrager" with `portalSubject` `subject-ref-bram`, `participant` `subject:subject-ref-bram` and name "Bram de Vries"
- @e2e exclude needs two DigiD dev sessions; covered by PHPUnit `CoApplicantSeatTest::testTheNamedPartnerIsSeatedOnTheCaseTypesRoleType`

#### Scenario: hearing the receipt twice seats once

- GIVEN the case already carries that role row
- WHEN the receipt is heard again
- THEN no second row is written
- @e2e exclude covered by PHPUnit `CoApplicantSeatTest::testASeatThatExistsIsNotWrittenAgain`

#### Scenario: a case type without a co-applicant role seats nobody

- GIVEN no role type of generic role `co_initiator` for the case type or the instance
- WHEN a case naming a co-applicant is received
- THEN no role row is written and the case is stored as received
- @e2e exclude covered by PHPUnit `CoApplicantSeatTest::testWithoutACoApplicantRoleTypeNobodyIsSeated`

### Requirement: A message goes round trip between the handler and the resident (REQ-PORTAL-RT-01)

A message a handler sends from the case SHALL appear in the resident's portal inbox with its body, date and attachments, the resident's reply SHALL appear on the case's contact tab as a contact moment, and the handler's message SHALL show as read once the resident opened it.

#### Scenario: Send, read, reply

- **GIVEN** a case with a portal subject
- **WHEN** the handler sends "Wilt u de tekening aanvullen?" with one attachment, the resident opens it and replies
- **THEN** the handler's message SHALL show as read
- **AND** the reply SHALL be listed on the case's contact tab
- @e2e tests/e2e/portal-conversation-on-the-case.spec.ts

### Requirement: A status action may name its status by role or name (REQ-PCSB-001)

A case type's `portalStatusActions` MAY be keyed by a status's `role` or by its
`name` in any language, besides its uuid. On every create and update of a case
type, dossiq MUST add, for each key that is not the uuid of one of the case
type's statuses (inherited ones included) and that names one, the same entry
under that status's uuid. A role MUST win over a name; of two statuses with the
role, the one with the lowest `order` is meant. The key as written MUST stay. A
key that names no status adds nothing. When the statuses cannot be read the
save MUST go on as written.

#### Scenario: An example set names the step by its role
- GIVEN the omgevingsvergunning case type, whose status "In behandeling" has role `in-progress`
- WHEN it is saved with `portalStatusActions: {"in-progress": {"label": "Stuur de ontbrekende stukken", "kind": "task", "target": "aanvulling"}}`
- THEN it is stored with that entry under `in-progress` and under the uuid of "In behandeling"
- @e2e exclude pre-persist hook, covered by PHPUnit `CaseTypeStatusActionKeysListenerTest` and `ZuiddrechtOmgevingsvergunningStatusActionsTest`

#### Scenario: A key that names no status adds nothing
- GIVEN a case type without a status named or with role `ingetrokken`
- WHEN it is saved with `portalStatusActions: {"ingetrokken": {...}}`
- THEN it is stored as written
- @e2e exclude covered by PHPUnit `StatusActionKeysTest`

### Requirement: A request names its task type and its day (REQ-PCSB-002)

`vragenAanU` MUST project `kind`, the task type a `task` button names as its
`target`, and MUST declare `dueField: hersteltermijn`, so the portal's banner
names the day the answer is asked by.

#### Scenario: The button opens the open request
- GIVEN a case in progress with an open request for completion of kind `aanvulling`
- WHEN the portal draws the step's `task` button with target `aanvulling`
- THEN the button opens that request
- @e2e exclude a declaration; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheQuestionsToTheResidentAreScopedAndMinimal

### Requirement: A case type declares a joint filing only with a co-applicant role type (REQ-PORTAL-033)

A case type MAY declare `portalJointFiling` with `label` (required for the start point to be offered), `summary` and `nameLabel`. An update of a case type that declares it MUST be refused with a 422 carrying code `caseType.portalJointFilingWithoutCoApplicantRole` when no role type of generic role `co_initiator` would seat the co-applicant: neither the case type's own nor the instance-wide one, the same choice the seat makes (REQ-PORTAL-032). A new case type MUST NOT be judged on its create, because in an import its role types are stored after it; its next update is judged.

#### Scenario: a joint filing without a co-applicant role type is refused

- GIVEN case type "Omgevingsvergunning regulier" whose only role type is "Belanghebbende" (generic role `stakeholder`) and no instance-wide `co_initiator` role type
- WHEN an editor saves it with `portalJointFiling` label "Samen een vergunning aanvragen"
- THEN the save is refused with code `caseType.portalJointFilingWithoutCoApplicantRole` and a sentence that names the `co_initiator` role type
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testAJointFilingWithoutACoApplicantRoleTypeIsRefused`

#### Scenario: the case type's own or the instance-wide co-applicant role type lets it through

- GIVEN the same case type with role type "Mede-aanvrager" (generic role `co_initiator`), or an instance-wide one without a case type
- WHEN the editor saves it with that `portalJointFiling`
- THEN the save is stored
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testTheCaseTypesOwnCoApplicantRoleTypeLetsItThrough` and `::testTheInstanceWideCoApplicantRoleTypeLetsItThrough`

#### Scenario: another case type's co-applicant role type does not count

- GIVEN a `co_initiator` role type that belongs to another case type
- WHEN the regulier case type is saved with `portalJointFiling`
- THEN the save is refused
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testAnotherCaseTypesCoApplicantRoleTypeDoesNotCount`

#### Scenario: a new case type in an import is not judged

- GIVEN an example set that creates a case type declaring `portalJointFiling` before its role types
- WHEN the case type is created
- THEN the create is stored, and the set declares the joint filing on a change after the role type
- @e2e exclude covered by PHPUnit `CaseTypePortalJointFilingListenerTest::testANewCaseTypeIsNotJudged`

### Requirement: A resident starts a joint case naming the co-applicant (REQ-PORTAL-034)

The citizen contribution MUST offer one create action per current case type that declares `portalJointFiling` with a label (not a draft, not superseded; one per identifier), and none when no case type declares it. The action MUST be built like the resident's other filings that open a case (audiences `citizen` and `client`, register `dossiq`, schema `case`, `scopeField` `portalSubject`), at `minTrust` `substantial`, with the case type stamped in `defaults` and the declared `label` and `summary`. It MUST declare portaliq's `namedResident` step (portaliq REQ-RSP-017) with `bsnField` `coApplicantBsn`, `subjectField` `coApplicantSubject` and `nameField` `coApplicantName`, list `coApplicantBsn` and `coApplicantName` as client fields with `coApplicantBsn` required, and label the name field with `nameLabel` ("Naam van de mede-aanvrager" when empty). `coApplicantSubject` MUST NOT be a client field: only portaliq's server writes it. `coApplicantBsn` is a form field only; portaliq removes it from the body before the write and the case schema has no property for it, so Dossiq never receives the number. The action id is `startJointCase` followed by the case type's identifier in camel case, or its id when it has no identifier.

#### Scenario: no case type declares it

- GIVEN no case type declares `portalJointFiling`
- WHEN portaliq reads Dossiq's citizen contribution
- THEN no action declares `namedResident` and no action id starts with `startJointCase`
- @e2e exclude covered by PHPUnit `JointFilingActionTest::testNoActionIsOfferedWhenNoCaseTypeDeclaresIt`

#### Scenario: the regulier case type offers "Samen een vergunning aanvragen"

- GIVEN the current regulier case type (identifier `omgevingsvergunning-regulier`) declares `portalJointFiling` label "Samen een vergunning aanvragen", and its superseded and draft versions declare it too
- WHEN portaliq reads Dossiq's citizen contribution
- THEN it carries one create action `startJointCaseOmgevingsvergunningRegulier` at trust `substantial`, with `defaults.caseType` the current version, and `namedResident` over `coApplicantBsn`, `coApplicantSubject` and `coApplicantName`
- @e2e exclude covered by PHPUnit `JointFilingActionTest::testADeclaringCaseTypeOffersOneJointCreate` and `JointFilingDeclarationsTest::testTheCurrentDeclaringCaseTypeIsOfferedOnce`; the live filing is task T05

#### Scenario: the co-applicant's subject is never a client field

- GIVEN that action
- WHEN its fields are read
- THEN `fields` is `title`, `description`, `attachments`, `coApplicantBsn`, `coApplicantName` and neither `fields`, `requiredFields` nor `fieldConfigs` names `coApplicantSubject`
- @e2e exclude covered by PHPUnit `JointFilingActionTest::testTheCoApplicantSubjectIsNeverAClientField`

#### Scenario: the partner finds the joint case under Gedeelde zaken

- GIVEN Anna files "Samen een vergunning aanvragen" naming Bram's citizen service number and name "Bram de Vries"
- WHEN Bram signs in with his own DigiD
- THEN the case is listed under "Gedeelde zaken" for Bram and under "Mijn zaken" for Anna
- @e2e exclude needs two DigiD dev sessions; the live check is task T05 (portaliq `capability-rows-said-and-planned` T05)

#### Scenario: the Zuiddrecht example set declares it on the regulier case type

- GIVEN the Zuiddrecht example set
- WHEN it is imported
- THEN the current regulier case type has role type "Mede-aanvrager" (generic role `co_initiator`) and declares `portalJointFiling` label "Samen een vergunning aanvragen"
- @e2e exclude covered by PHPUnit `ZuiddrechtJointFilingTest`

### Requirement: A case and its requests carry the portal theme of their case type (REQ-PPT-001)

A case type MAY declare `portalTheme`, the slug of a portal theme. A case type
that issues a permit names its theme in `issuesPermit.theme`, which MUST count
when `portalTheme` is empty. On every create and update of a case, dossiq MUST
write the case type's theme into the case's `portalTheme`, and clear it when the
type names none. A request for completion MUST carry its case's `portalTheme`
when it is written. A case type that cannot be read MUST leave the save as it was.

#### Scenario: A parking permit request belongs to Parkeren
- GIVEN the case type `parkeervergunning-bewoners`, whose `issuesPermit.theme` is `parkeren`
- WHEN a case of that type is created
- THEN the case carries `portalTheme` `parkeren`
- @e2e exclude pre-persist hook, covered by PHPUnit `CasePortalThemeListenerTest`

### Requirement: Each theme page lists the resident's cases and requests of that domain (REQ-PPT-002)

For each theme dossiq contributes, the citizen manifest MUST declare a cases
collection `<theme>Zaken` and a requests collection `<theme>Taken`, each the
resident's matching collection narrowed by `filter: {portalTheme: <theme>}` and
tagged `theme: <theme>`.

#### Scenario: Sanne's parking request shows under Parkeren
- GIVEN Sanne's running case of type `parkeervergunning-bewoners`
- WHEN portaliq reads `parkerenZaken` for her
- THEN that case is listed, and none of her other cases
- @e2e exclude a declaration with a server-side filter; asserted in PHPUnit `PortalThemesTest`

### Requirement: A case type says whether a resident may start it from the portal (REQ-PPT-003)

A case type MAY declare `portalStart` with a `label`, a `summary`, and the
questions for the title and the description. For the current version of every
case type whose `portalStart` has a label and a summary, the citizen manifest
MUST declare a create action `start<Identifier>` that opens a case of that type
and carries the type's portal theme as `theme` when it has one. A superseded
version MUST NOT be offered. The shipped `parkeervergunning-bewoners` and
`bezoekersuren-kopen` declare "Parkeervergunning aanvragen" and
"Bezoekersuren kopen"; the shipped `melding-openbare-ruimte` declares
"Melding doen" with the board's pin.

#### Scenario: The filings are offered on the parking page
- GIVEN an instance with the shipped parking case types
- WHEN portaliq reads the citizen manifest
- THEN "Parkeervergunning aanvragen" and "Bezoekersuren kopen" are actions tagged `theme: parkeren`
- @e2e exclude a declaration; asserted in PHPUnit `PortalStartsTest` and `IntakeCaseTypesStartableTest`

#### Scenario: "Melding doen" under "Wat kan ik regelen"
- GIVEN an instance with the shipped case type `melding-openbare-ruimte`
- WHEN Sanne opens Mijn overzicht
- THEN "Melding doen" stands among the start tiles with the pin before its label, as board MyOverview draws it, and opens a form that files a melding openbare ruimte as her case
- @e2e exclude a declaration; asserted in PHPUnit `PortalStartsTest::testTheShippedReportTypeOffersMeldingDoen`

### Requirement: A case type may start with a form of its own (REQ-PPT-004)

A case type's `portalStart` MAY declare a `form` with its own `fields` and,
optionally, `requiredFields`, `fieldConfigs`, `optionsProviders`, `fieldMap`,
`steps`, `draft`, `confirmation`, `defaults`, `submitLabel` and
`successMessage`. Its start action MUST then ask those questions instead of the
title, description and attachments, in those steps, keep a draft as `draft`
says, and stamp `form.defaults` under the case type and channel, which always
win. A `form` without fields MUST change nothing. So a procedure asks its own
questions as configuration (decision 182). The shipped burgerzaken package's
`uittreksel-bevolkingsregister` asks for whom, which extract, what for and how
it is received, in four parts and a review, and keeps a draft 30 days.

#### Scenario: Noor saves her Uittreksel halfway
- GIVEN the burgerzaken package installed and Noor Lindqvist signed in on Mijn Lindenmark
- WHEN she answers for whom and which extract, and saves
- THEN her answers are a draft of an Uittreksel bevolkingsregister case she owns, two of its four parts answered, and her overview lists it under Vraagt uw actie (board frankendesk/PtOverview)
- @e2e exclude a declaration; asserted in PHPUnit `PortalStartsTest::testACaseTypeStartsWithAFormOfItsOwn` and `LindenmarkResidentCasesTest::testTheUnsentUittrekselIsNoorsDraft`

### Requirement: A case shows the resident the properties its case type names (REQ-PORTAL-036)

A property definition MAY say `portalVisible: true`. A case MUST then carry `portalFacts`: for each of its properties whose definition says so and whose value is a plain, non-empty value, one fact `{label, labels?, value, render}`, in the definitions' `order`. `label` MUST be the definition's Dutch title (`title.nl`), else its first title, else its `definition`, else its name; `labels` the other languages' titles; `value` the value as the case holds it, an enum value in its `enumLabels` word; `render` `date` for a date property, `number` for a number, else `text`. Dossiq MUST write the field on every save of a case from its properties, MUST leave a save whose facts did not change alone, and MUST leave the field as it was when the definitions cannot be read. The citizen case collections MUST project `portalFacts`, list it on the detail after the case number and declare `fieldConfigs.portalFacts: {format: facts}`, so portaliq draws one fact each. Version 2 of woo-verzoek shows `onderwerp`, `periodeVan`, `periodeTot`, `soortDocumenten`, `ontvangenVia` and `contactpersoon` (titled Contact); the last two are the handler's to fill and are not asked when a case is created (`hideOnCreate`). Version 1 carries the same three definitions, so the two versions keep one list of property names.

#### Scenario: Esther reads what her Woo request is about
- GIVEN Esther van Dam's Woo request MVZ-2026-1187 (woo-verzoek version 2) holds onderwerp 'Adviezen en nota's over het wetsvoorstel digitale toegang (Wdto)', periodeVan 2025-01-01, periodeTot 2026-11-01 and her e-mail address
- WHEN the case is saved
- THEN it carries portalFacts Onderwerp, Periode van (date) and Periode tot (date), with the English titles in labels
- AND not her e-mail address, whose definition does not say portalVisible
- AND MijnOverheid (voorbeeld) shows them under 'Uw verzoek' on her case page, as board rijkshuisstijl/PtCase draws it
- @e2e exclude PHPUnit tests/Unit/Portal/CasePortalFactsTest.php and tests/Unit/Listener/CasePortalFactsListenerTest.php; checked live on Nextcloud 34 + PostgreSQL 16 on MijnOverheid (voorbeeld)

#### Scenario: Esther reads what she asked for, how it came in and whom to ask
- GIVEN the voorbeeldzaken set's MVZ-2026-1187 also holds soortDocumenten 'Nota's, adviezen, verslagen van overleg met koepels', ontvangenVia 'MijnOverheid (voorbeeld), met DigiD (demo)' and contactpersoon 'Femke de Wit, Woo-coördinator'
- WHEN the case is saved
- THEN its portalFacts read Onderwerp, Periode van, Periode tot, Soort documenten, Ontvangen via and Contact, in that order, with English titles Subject, Period from, Period to, Type of documents, Received through and Contact
- AND the staff create form for a Woo request does not ask for Ontvangen via or Contact
- @e2e exclude PHPUnit tests/Unit/Settings/WooRequestPortalFactsTest.php and vitest tests/vitest/wooReceiptDateOffCreateForm.spec.js (configuration read from the shipped register and set)

### Requirement: A message names its sender, its case number and its case (REQ-PORTAL-035)

The citizen inbox collection `berichten` MUST name the field that holds who wrote a message (`senderRoleField: senderName`), the field that holds the case number it is about (`aboutField: caseReference`), the field that holds that case's own title (`aboutTitleField: caseTitle`, written with the number by every message dossiq sends), and the case it is about (`recordField: caseId`, `recordCollection: mijnZaken`). Each named field MUST be one the collection projects.

#### Scenario: Sanne opens the Woo decision message
- GIVEN a message from Gemeente Zuiddrecht about case 2026-0082 in Sanne's inbox
- WHEN portaliq draws the message page
- THEN it reads the sender from `senderName` and the case number from `caseReference`, and the case card opens that case in Mijn zaken
- @e2e exclude a declaration; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheInboxNamesItsSenderCaseNumberAndCase

#### Scenario: Noor's message names her case by number and title
- GIVEN a message from Team Bevolkingsregister about case LM-2026-00871, titled Verhuizing doorgeven, Lindelaan 12
- WHEN portaliq draws the open message
- THEN it reads "hoort bij LM-2026-00871, Verhuizing doorgeven, Lindelaan 12" from `caseReference` and `caseTitle`
- @e2e exclude a declaration; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testTheInboxNamesItsSenderCaseNumberAndCase and PortalInboxChannelTest

### Requirement: A case type declares that it takes reports filed without an account (REQ-RWA-CT-001)

A case type SHALL declare, in `portalReportDeclaration`, the group whose members may reveal a reporter (`custodianGroup`), the group that reads and answers the reports (`handlerGroup`), and the acknowledgement and feedback terms in days the reporter is shown (`acknowledgementDays`, `feedbackDays`). The key SHALL be the one portaliq reads, so the declaration is one thing across both apps. A case type that declares no custodian group SHALL take no reports.

#### Scenario: The example case type declares the report
- GIVEN the package `melding-misstand` is installed
- WHEN portaliq reads the case type "Melding van een vermoeden van een misstand"
- THEN its declaration names the custodian group `vertrouwenspersonen`, the handler group `integriteit`, an acknowledgement term of 7 days and a feedback term of 91 days
- @e2e exclude a declaration read across two apps; covered by PHPUnit `PortalReportPackageTest::testTheExampleCaseTypeDeclaresTheReport`

#### Scenario: A declaration without a custodian takes no reports
- GIVEN a case type whose declaration names a handler group and no custodian group
- WHEN dossiq checks whether it takes reports
- THEN it does not
- @e2e exclude a configuration check; covered by PHPUnit `PortalReportCaseTest::testOnlyADeclarationNamingACustodianCounts`

### Requirement: A report filed without an account opens a case that holds the report reference only (REQ-RWA-CT-002)

When portaliq stores a report naming a case type that declares it takes reports, dossiq SHALL open one case of that case type holding the report reference (`portalReportRef`), the case type's title and the day the report was received, assigned to the declared handler group. The case SHALL carry no requester, no portal subject, no party and nothing the reporter wrote or gave about themselves. A report naming a case type without the declaration SHALL open no case, and that refusal SHALL be logged. A report heard twice SHALL open one case.

#### Scenario: A report opens its case
- GIVEN the case type "Melding van een vermoeden van een misstand" declares it takes reports, with handler group `integriteit`
- WHEN a report is filed without an account on 2 December 2026 naming that case type
- THEN one case of that type is opened with the report reference, start date 2026-12-02 and assigned group `integriteit`
- AND the case has no requester, portal subject, party, contact reference, subject, body or answers
- @e2e exclude needs a portal report filed through portaliq on the same instance (task T07, live); covered by PHPUnit `PortalReportCaseTest::testAReportOpensACaseHoldingTheReferenceOnly` and `PortalReportReceivedListenerTest::testACreatedReportOpensItsCase`

#### Scenario: A case type without the declaration is refused
- GIVEN the case type "Omgevingsvergunning" declares nothing about reports
- WHEN a report names it
- THEN no case is opened and the refusal is logged
- @e2e exclude a refusal no screen shows; covered by PHPUnit `PortalReportCaseTest::testACaseTypeWithoutTheDeclarationIsRefused`

#### Scenario: A report heard twice opens one case
- GIVEN a report whose case was already opened
- WHEN the report is heard again
- THEN no second case is opened
- @e2e exclude an event delivered twice cannot be staged from a browser; covered by PHPUnit `PortalReportCaseTest::testAReportHeardTwiceOpensOneCase`

### Requirement: The example report case type ships who may read and handle its cases (REQ-RWA-CT-005)

The package `melding-misstand` SHALL ship the organisation roles `Integriteit` (Nextcloud group `integriteit`) and `Vertrouwenspersonen` (group `vertrouwenspersonen`), and its case type SHALL carry rights rows for them up to confidentiality `zeer_geheim` in every status: `Integriteit` reads, lists, updates and handles the cases and reads and adds their documents; `Vertrouwenspersonen` reads and lists the cases and reads their documents, and changes nothing. Neither needs to be on the case's team, so the `melder-onthuld` entry meant for a custodian reaches them on the case. Deleting a case stays with administrators (REQ-ACC-10). Decided by Ruben, 3 December 2026 (option a).

#### Scenario: The handler group handles and the custodian group reads
- GIVEN the package `melding-misstand` is installed, `inge` is in `integriteit`, `vera` is in `vertrouwenspersonen` and `otto` is in neither
- AND a case of that type with confidentiality `zeer_geheim` is assigned to `integriteit`, with none of them on its team
- WHEN each opens the case, lists the cases and changes the case's title
- THEN `inge` reads, lists and changes it; `vera` reads and lists it and her change is refused; `otto` neither finds nor changes it
- @e2e exclude a rights grant checked against the API on a live instance (NC34, PostgreSQL 16, 3 December 2026: inge 200/listed/200, vera 200/listed/403, otto 404/absent/404); covered by PHPUnit `PortalReportPackageTest::testThePackageGrantsTheHandlerAndTheCustodian`

### Requirement: The report case types are offered to portaliq's report block (REQ-RWA-CT-003)

The citizen contribution SHALL declare, in `reportCaseTypes` (portaliq REQ-RWA-008), every current case type whose `portalReportDeclaration` names a custodian group, each as `{id, label, register, schema}`: the uuid of the version nothing supersedes, its title, and the register and schema the case type lives in. A case type without the declaration, and a superseded version, SHALL NOT be offered. The case type catalogue SHALL be read once per manifest, shared with the startable case types and the joint filings.

#### Scenario: An author places a report block
- GIVEN the case type "Melding van een vermoeden van een misstand" declares it takes reports, in versions 1 and 2 of which 2 is current
- AND "Omgevingsvergunning" declares nothing about reports
- WHEN portaliq reads dossiq's contribution
- THEN `reportCaseTypes` holds one entry, version 2 of "Melding van een vermoeden van een misstand" with dossiq's register and case type schema
- @e2e exclude a declaration read by portaliq's page designer; covered by PHPUnit `IntakeCaseTypesReportableTest::testOnlyTheCurrentDeclaringVersionIsOffered` and `PortalContributionProviderTest::testTheCitizenContributionOffersTheReportCaseTypes`

### Requirement: The reporter sees the case fields the case type declares (REQ-RWA-CT-004)

A case type that takes reports SHALL declare, in `portalReportDeclaration.reporterFields`, which case fields the reporter sees on the portal thread: `status`, the public step the case sits in, and `deadline`, the day the case is due. The citizen contribution SHALL name `reportThreadFacts` (portaliq REQ-RWA-003), the provider method portaliq calls with a report id, and that method SHALL answer only the declared fields of the case that report opened: nothing for a case type that declares none, and nothing for a report that opened no case.

#### Scenario: The reporter sees where the case stands
- GIVEN "Melding van een vermoeden van een misstand" declares `reporterFields: ["status"]`
- AND a report opened a case that sits in the step "In behandeling"
- WHEN the reporter opens the thread with the code
- THEN portaliq shows "In behandeling" as the pill beside the subject, and no other case field
- @e2e exclude a declaration read across two apps; covered by PHPUnit `PortalReportFactsTest` and portaliq `ReportThreadFactsTest`

### Requirement: Dossiq's page labels and menu groups read in the portal's language (REQ-PLL-001)

The labels and menu groups dossiq gives its portal pages are written in Dutch ("Lopende zaken van uw
bedrijf", "Uw zaak", "Uw bedrijf", "Mijn zaken en verzoeken"). Dossiq SHALL serve each in the language
of the contribution call, asked of its own translations by its English key, and SHALL serve a label
it has no word for as written. Without translations (a unit test) the labels SHALL read Dutch.

#### Scenario: A company reads its overview in English
- **GIVEN** Mijn KVK, audience `business`
- **WHEN** Fenna reads her overview in English
- **THEN** the cases block is headed "Open cases of your company" and the company's pages sit in the group "Your company"
- **AND** in Dutch they read "Lopende zaken van uw bedrijf" and "Uw bedrijf"
- @e2e exclude {the overview is Portaliq's page in the portal's language; asserted in tests/Unit/Portal/PortalPagesTest.php::testTheCompanysLabelsReadInTheLanguageOfTheCall; gap: uses a stub translator ('EN ' + key), so it asserts the English keys 'Open cases of your company' / 'Your company' and the Dutch fallback, not the shipped en catalogue}

### Requirement: Dossiq serves a business audience (REQ-SBA-001)
The provider MUST list `business` among its audiences and MUST answer it with the resident
manifest: the case, message, question and request collections, the create and endpoint
actions, and the pages of `site-resident-portal-design` with the case heading "Lopende zaken
van uw bedrijf". The Woo request route MUST accept the `business` audience. The `supplier`
audience MUST keep its procurement collections. This is a new requirement.

#### Scenario: A company signs in with eHerkenning on a municipal portal
- **GIVEN** a portal whose eHerkenning provider maps the audience to `business`
- **WHEN** Jan-Willem van der Berg signs in for KVK 12345678
- **THEN** the site MUST show dossiq's case and message pages and no procurement page
- @e2e exclude {eHerkenning sign-in exists only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testACompanyOnAMunicipalPortalReadsTheResidentPagesWordedForACompany; gap: asserts business gets the client collections/actions and no tenders; mapping eHerkenning to audience business is Portaliq's}

#### Scenario: The procurement portal is unchanged
- **GIVEN** a portal that keeps the eHerkenning preset audience `supplier`
- **WHEN** a supplier signs in
- **THEN** the tenders, contracts, invoices, performance and messages collections MUST still be served
- @e2e exclude {supplier audience manifest read by Portaliq; asserted in tests/Unit/Portal/PortalContributionProviderTest.php::testSupplierContributionShape}

### Requirement: A case names the party it belongs to (REQ-SBA-002)
A case opened from a portal write MUST carry `portalParty` in portaliq's typed form: the
mandate's `onBehalfOf` when the write ran under a mandate, `kvk:<8 digits>` from the session's
`kvk` when a `business` or `supplier` session carries one, and `subject:<subjectRef>`
otherwise. It MUST NOT be derived from `identityRef` and MUST NOT hold a BSN. `mijnZaken` MUST project
it and MUST declare `mandateField: 'portalParty'`. This is a new requirement.

#### Scenario: A company's case is found through a company mandate
- **GIVEN** a case filed by an employee of KVK 12345678 with `portalParty` `kvk:12345678`
- **AND** Administratiekantoor Kramer, KVK 87654321, holding an active mandate with `holder` `kvk:87654321` and `onBehalfOf` `kvk:12345678`
- **WHEN** an employee of Kramer signs in with eHerkenning, acts for the slagerij and opens "Zaken"
- **THEN** the case MUST be listed with the mandate's label
- @e2e exclude {mandates and eHerkenning sessions exist only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testTheCaseListNamesThePartyAMandateReaches; gap: asserts mandateField portalParty, projected, pattern subject:/kvk:; the mandate filter and its label are Portaliq's}

#### Scenario: A business session without a KVK number
- **GIVEN** an eHerkenning session that carries no `kvk` (before portaliq task T0)
- **WHEN** it files a case
- **THEN** the case MUST carry `portalParty` `subject:<that session's subjectRef>`
- **AND** no company mandate MUST reach the case
- @e2e exclude {the session and the mandate filter are Portaliq's; asserted in tests/Unit/Service/Intake/CaseTypeIntakeTest.php::testAReceivedRequestIsCompleted; gap: asserts a case without a party gets portalParty 'subject:<portalSubject>' (Woo intake); not run for a business session, and 'no company mandate reaches the case' is Portaliq's}

#### Scenario: A mandate limited to case types
- **GIVEN** Administratiekantoor Kramer holding a mandate for KVK 12345678 with `caseTypes` the bezwaar types
- **WHEN** they list the company's cases
- **THEN** only the company's bezwaar cases MUST be listed

#### Scenario: Acting for a parent
- **GIVEN** H. Bakker's case with `portalParty` `subject:<his subjectRef>` and Linda Bakker holding a mandate with that `onBehalfOf`
- **WHEN** Linda acts for her father
- **THEN** his case MUST be listed and hers MUST NOT
- @e2e exclude {acting under a mandate happens only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testTheCaseListNamesThePartyAMandateReaches; gap: asserts mandateField portalParty; listing the father's case and not Linda's is Portaliq's mandate filter}

### Requirement: A company case carries its branch (REQ-SBA-003)
The branch requirement of `portal-case-list-declarations` (REQ-PORTAL-011) MUST hold for the
`business` audience as well as `supplier`: a case opened from a branch-restricted session
carries `portalBranch`, and `mijnZaken` declares `branchField: 'portalBranch'`.

#### Scenario: A branch session sees its branch only
- **GIVEN** two cases of KVK 12345678, one filed for branch 000012345678 and one for another branch
- **WHEN** a session restricted to branch 000012345678 lists its cases
- **THEN** only the first case MUST be listed
- @e2e exclude {a branch-restricted session exists only in Portaliq; asserted in tests/Unit/Portal/PortalCaseDeclarationsTest.php::testTheCaseListNamesItsBranchAndCaseNumberFields; gap: asserts branchField portalBranch (the business audience reads the same declaration per testACompanyOnAMunicipalPortalReadsTheResidentPagesWordedForACompany); branch filtering is Portaliq's}

### Requirement: The case history says who acted for whom (REQ-SBA-004)
An entry of `caseTimeline` for a portal write that ran under a mandate MUST name the acting
person and the party, as "{name}, namens {party}", reading the write record portaliq keeps on
the case. The represented party MUST see the same entry. This is a new requirement.

#### Scenario: The father sees what his daughter did
- **GIVEN** Linda Bakker added a document to her father's bezwaar while acting for him
- **WHEN** H. Bakker opens the case
- **THEN** "Wat er is gebeurd" MUST hold an entry naming Linda Bakker, namens H. Bakker
- @e2e exclude {the father reads 'Wat er is gebeurd' on Portaliq's case page; the mandated write originates in Portaliq; asserted in tests/Unit/Portal/ApplicantPortalActsTest.php::testAWriteForSomeoneElseIsToldToThemByTheMandatesLabel; gap: asserts the public entry 'Namens H. Bakker: document toegevoegd in het portaal'; the acting person's name (Linda Bakker) is NOT in the entry, so '(name), namens (party)' is not asserted}

### Requirement: The applicant reads the case in the portal's language

The case keeps the words the applicant reads, `statusPublicLabel` and `termNote`, in Dutch. Dossiq SHALL write the same words in the other languages it has them in, on every save of the case, into the case field `portalTranslations` (`{"<language>": {"<field>": "<text>"}}`), and SHALL name that field among the citizen case fields so the portal receives it. The status label in a language SHALL come from the statusType's `publicLabel` in that language; only when the status declares no public label SHALL its `name` count, so a Dutch-only public label never lets the handler's name reach an English page. The status description in a language SHALL come from the statusType's `publicDescription` in that language only, never from its `description`. The term note SHALL be written in English with the same period and day; a reason the handler typed SHALL stay as typed. Language that has nothing to say SHALL be left out; a case with none carries no translations. The public steps dossiq hands the portal (`caseSteps`) SHALL read each status's public label and description in the language of the contribution call, folded on the Dutch label so a step is the same step in every language; a language the public label lacks SHALL read its Dutch, never the name. The column and detail labels of the resident's case collections (Zaaknummer, Onderwerp, Toelichting op de status, …) SHALL read in the language of the contribution call, as the page labels do; a label a deployment wrote itself SHALL stay as written. So SHALL the case page's own block labels (Uw taken bij deze zaak, Gegevens, Stukken, Bericht sturen) and the case list's name (Mijn zaken). So SHALL the turn words on a case tag (Wacht op u, In behandeling), on the collection's `valueLabels` and on `fieldConfigs.<field>.valueLabels`. So SHALL the resident's message forms dossiq declares as actions: the action's label and its field labels (Antwoorden, Stel een vraag over deze zaak, Onderwerp, Uw bericht, Wat wilt u weten?, Bijlagen, Over welke zaak gaat uw bericht?, Beantwoorden, Uw antwoord); the ids, schema, defaults and guards SHALL stay as declared.

#### Scenario: A Woo requester reads her case in English
- **GIVEN** MVZ-2026-1187 sits in the status whose public label is `{"nl": "In behandeling", "en": "In progress"}` and its term was extended by four weeks
- **WHEN** the case is saved
- **THEN** `statusPublicLabel` reads "In behandeling" and `termNote` "Wij hebben de termijn met vier weken verlengd."
- **AND** `portalTranslations.en` reads `{"statusPublicLabel": "In progress", "termNote": "We extended the term by four weeks."}`
- **AND** portaliq's English case page shows the badge "In progress", the steps Received, In progress, Decision, Decision taken, Completed, and the English term note
- @e2e exclude a save-time field read by another app; covered by PHPUnit `ApplicantTermNoteListenerTest::testTheWordsAreWrittenInEnglishBesideTheDutch`, `testOnlyThePublicLabelsLanguagesCount`, `ApplicantTermNoteTest::testTheNoteReadsInEnglish` and `CaseStepsTest::testTheStepsReadInTheReadersLanguage`

#### Scenario: The case's labels read in English
- **GIVEN** MijnOverheid (voorbeeld) read in English
- **WHEN** Esther opens MVZ-2026-1187
- **THEN** the details read Case number, Subject, Status, About the status, Started on, Decision expected on, Ready by, Received on, Term runs from
- **AND** the page reads Your tasks for this case, Write a message and Back to My cases
- **AND** in Dutch they read Zaaknummer, Onderwerp, Status, Toelichting op de status, …
- @e2e exclude labels read by another app; covered by PHPUnit `OverviewWordsCollectionsTest`

#### Scenario: The message form reads in English
- **GIVEN** MijnOverheid (voorbeeld) read in English
- **WHEN** Esther opens the message form on MVZ-2026-1187
- **THEN** its heading reads Ask a question about this case and its fields Subject, What would you like to know?, Attachments
- **AND** the reply form from her inbox reads Send a reply, Subject, Your message, Attachments, Which case is your message about?
- **AND** in Dutch they read Stel een vraag over deze zaak, Onderwerp, Wat wilt u weten?, Bijlagen
- @e2e exclude labels read by another app; covered by PHPUnit `OverviewWordsCollectionsTest::testTheMessageFormsReadInTheCallsLanguage`

### Requirement: The case timeline reads in the portal's language

A public timeline entry MAY carry its message in other languages in its field `portalTranslations` (`{"<language>": {"message": "<text>"}}`). Dossiq SHALL declare that field on every timeline kind it puts on an instance, so OpenRegister keeps it. The case timeline dossiq hands the portal (`caseTimeline`) SHALL read each entry's message in the language of the contribution call, by the full language code first and then its primary subtag; an entry without a message in that language SHALL keep the message as written. The translations map SHALL NOT be handed to the portal.

#### Scenario: Esther reads what happened on her case in English
- **GIVEN** MVZ-2026-1187's four public entries carry an English message in `portalTranslations.en`
- **WHEN** MijnOverheid (voorbeeld) asks for the case's timeline in English
- **THEN** the entries read "Request received. …", "Case assigned to Femke de Wit, Team Woo. …", "Documents gathered at directie Beleid: 14 documents found." and "The ministry extends the decision period by two weeks: …"
- **AND** in Dutch they read as written, and no entry's fields carry `portalTranslations`
- @e2e exclude a provider answer read by another app; covered by PHPUnit `CaseTimelineLanguageTest` and `DeclareTimelineKindsTest::testEveryKindKeepsItsTranslations`

### Requirement: The resident may read the documents of all their cases on one page

Dossiq's resident contribution MUST offer a page `mijnDocumenten` ("Documenten") with one `documents` block over `mijnZaken` that declares `eachRecord: true`, titled by each case's `title` and numbered by its `identifier`, so the documents the case page lists (REQ: the documents a resident may see on their own case) stand case by case on one page. The page MUST declare `menu: false`: it keeps its route, and only a portal that names `dossiq:mijnDocumenten` in its own menu groups shows it. A deployment MAY name the page its own way through the page labels.

#### Scenario: Noor reads her documents on Mijn Lindenmark
- GIVEN Noor Lindqvist's four cases in the frankendesk example set, and Mijn Lindenmark's menu naming `dossiq:mijnDocumenten` as "Documenten"
- WHEN she opens Documenten
- THEN the page lists, per case with its title and number, the documents the ministry sent her, as board frankendesk/PtDocuments draws its "Van het ministerie" list
- AND on a portal whose menu does not name the page, the menu has no "Documenten"
- @e2e exclude PHPUnit `ResidentDocumentsPageTest` and the manifest golden; checked live on Nextcloud 34 + PostgreSQL 16

### Requirement: A team may let a resident read who handles the case

A case MUST carry `assigneePublicName`. It SHALL hold the display name of the case's assignee when the team the case is assigned to (`organisatieRol` bound by `ncGroupId`) has `publishesHandlerName` true, and SHALL be empty otherwise. `publishesHandlerName` MUST default to false. `assigneePublicName` MUST be on the citizen case fields and MUST NOT be on the citizen detail fields.

#### Scenario: A team that opts in
- **GIVEN** team Registratie with `publishesHandlerName` true
- **AND** a case of that team assigned to Sanne Verhoeven
- **WHEN** the case is saved
- **THEN** `assigneePublicName` is "Sanne Verhoeven"
- @e2e exclude {assigneePublicName is a save-time field read only by Portaliq; dossiq's UI does not show it; asserted in tests/Unit/Listener/HandlerPublicNameListenerTest.php::testATeamThatOptsInNamesItsHandler}

#### Scenario: The default keeps the handler internal
- **GIVEN** a team that does not set `publishesHandlerName`
- **WHEN** a case of that team assigned to a colleague is saved
- **THEN** `assigneePublicName` is empty
- **AND** the resident's facts list shows no new row
- @e2e exclude {save-time field read only by Portaliq; asserted in tests/Unit/Listener/HandlerPublicNameListenerTest.php::testTheDefaultKeepsTheHandlerInternal; gap: asserts empty without/with false publishesHandlerName; 'the facts list shows no new row' is Portaliq's}

### Requirement: A case hands the portal the appointments marked for the resident

The case collection MUST declare `appointments` with provider `caseAppointments`. The provider MUST
answer, for a case the portal proved is the resident's, the calendar events linked to that case that
carry public words, as `{title, location, start, end}` earliest first, in those public words. An event
without public words MUST NOT be answered. Without OpenRegister's reader, or when the read fails, the
answer MUST be empty.

#### Scenario: a public appointment

- **GIVEN** a case with a linked event whose public summary is "Identiteitscontrole"
- **WHEN** the portal asks `caseAppointments` for that case
- **THEN** it gets one appointment titled "Identiteitscontrole" with its start, end and public location
- @e2e exclude {caseAppointments() is a provider answer drawn by Portaliq; asserted in tests/Unit/Portal/PortalCaseAppointmentsTest.php::testTheCasesPublicAppointmentsComeBack; gap: OpenRegister's reader is mocked to hand public words; asserts the (title, location, start, end) shape and drops rows without title/start; choosing the public summary/location is the reader's}

#### Scenario: an internal appointment

- **GIVEN** a case with a linked event without public words
- **WHEN** the portal asks `caseAppointments`
- **THEN** the answer is empty
- @e2e exclude {provider answer drawn by Portaliq; asserted in tests/Unit/Portal/PortalCaseAppointmentsTest.php::testTheCasesPublicAppointmentsComeBack; gap: an event without public words is modelled as a row with an empty title, which is dropped; that the reader hands an internal event that way is not asserted}
