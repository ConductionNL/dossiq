# woo-request-intake Specification

## Purpose
How a Woo request enters dossiq: one intake service (`WooRequestIntake`) opens every Woo request case, whether a resident starts it from a portal dossier or from the request form in steps, on the seeded Woo request case type, and answers with the case number and the deadline.

## Requirements

### Requirement: The Woo request keeps what kind of documents and which requester (REQ-SWS-010)
`DisclosureRequestForm` MUST accept the optional fields `documentSoorten` (a list of `besluiten`,
`rapporten`, `correspondentie`, `alles`), `toelichting`, `verzoekerNaam`, `verzoekerEmail` and
`verzoekerType` (`burger`, `journalist`, `organisatie`), and MUST keep them on `case.wooRequest`.
The requester fields MUST also fill the Woo case type's intake properties of the same name. A
value outside its list, or an address that is not an e-mail address, MUST be refused with
`invalid`. `PortalWooRequestController` MUST forward the new fields. The required fields of
REQ-WRI-002 MUST stay as they are, so pipelinq's conversion is unaffected.

#### Scenario: A request with document kinds
- **GIVEN** a portal request with `documentSoorten` `["besluiten", "correspondentie"]`
- **WHEN** `start()` runs
- **THEN** `case.wooRequest.documentSoorten` MUST hold both values

#### Scenario: An unknown document kind
- **GIVEN** a request with `documentSoorten` `["geheim"]`
- **WHEN** `start()` runs
- **THEN** it MUST refuse with `invalid` and write no case

#### Scenario: Pipelinq without the new fields
- **GIVEN** a pipelinq conversion with only `onderwerp`
- **WHEN** `start()` runs
- **THEN** the case MUST be opened as today

### Requirement: The intake answers with the case number and deadline (REQ-SWS-011)
`start()` MUST answer `{caseId, caseUrl, identifier, deadline}`, reading `identifier` and
`deadline` back from the written case. When the case carries no deadline yet, the answer MUST
leave `deadline` out rather than send an empty value.

#### Scenario: The deadline is computed
- **GIVEN** a request written on 2 October 2026 for the seeded Woo type
- **WHEN** the route answers
- **THEN** the body MUST carry the case's `identifier` and a `deadline` 28 days after its start

### Requirement: The Woo request case type is seeded (REQ-WRI-001)
dossiq MUST seed a case type with identifier `woo-verzoek`, a processing
deadline of 4 weeks (`P28D`) extendable by 2 weeks (`P14D`), the eight Woo
statuses from `Ontvangst` to `Afgehandeld`, the result types openbaar gemaakt,
deels openbaar gemaakt, niet openbaar gemaakt and ingetrokken, and portal
windows open in its first two statuses. Implements hydra `openspec/changes/woo-citizen-journey/specs/woo-citizen-journey/spec.md`,
"A Woo request MUST be created by one dossiq path, from the portal and from
pipelinq alike" (the case "shows under Mijn zaken with its legal deadline").

#### Scenario: A fresh install has a Woo request case type
- **GIVEN** dossiq installed with its register imported
- **WHEN** an admin opens the case types
- **THEN** "Woo-verzoek" MUST be listed with eight statuses and four result types
- **AND** a new case of this type MUST get a deadline 28 days after its start

### Requirement: One service creates every Woo request (REQ-WRI-002)
`OCA\Dossiq\Woo\WooRequestIntake::start(array $request): array` MUST be the
only code that opens a Woo request for a resident. It MUST take
`{subjectRef, collectionId?, onderwerp, omschrijving, periodeVan, periodeTot,
origin, originReference}`, with `origin` `portal` or `pipelinq`, and return
`{caseId, caseUrl}`. It MUST open a case of the seeded Woo type with
`portalSubject` equal to `subjectRef` and `wooRequest` holding the request,
and add one `caseObject` per dossier item with `objectType`
`opencatalogi.publication`, `objectUrl` the public publication URL and
`objectIdentification` naming the publication and the attachment. Implements
hydra `openspec/changes/woo-citizen-journey/specs/woo-citizen-journey/spec.md`, "A Woo request MUST be created by one dossiq path, from the portal and
from pipelinq alike".

#### Scenario: A resident starts a request from a dossier
- **GIVEN** a resident's dossier with two publications
- **WHEN** `start()` runs with that dossier, an onderwerp and `origin: portal`
- **THEN** a Woo request case MUST exist with `portalSubject` the resident's subjectRef
- **AND** it MUST have two case objects of type `opencatalogi.publication` pointing at those publications

#### Scenario: An employee converts a question
- **GIVEN** a ticket asked from a dossier
- **WHEN** pipelinq calls `start()` with `origin: pipelinq` and the ticket as `originReference`
- **THEN** the case MUST be the same kind of case, for the same resident, with the dossier's items as case objects

#### Scenario: A request without a dossier
- **GIVEN** no `collectionId`
- **WHEN** `start()` runs
- **THEN** the case MUST be opened without case objects

### Requirement: Only the owner's dossier starts a request (REQ-WRI-003)
When `collectionId` is given, `start()` MUST read the opencatalogi
`collection` and refuse with `not_found` when it does not exist or its
`owner` is not `subjectRef`, before anything is written. Implements hydra `openspec/changes/woo-citizen-journey/specs/woo-citizen-journey/spec.md`,
"A resident's dossier MUST be owned by the resident and readable by nobody
else unless shared".

#### Scenario: Someone else's dossier
- **GIVEN** a dossier owned by another subject
- **WHEN** `start()` runs with its id
- **THEN** it MUST refuse with `not_found`, the same as for an id that does not exist
- **AND** no case MUST be written

### Requirement: The dossier records the request it started (REQ-WRI-004)
After the case is written, `start()` MUST append `dossiq:case:{caseUuid}` to
the collection's `sourceOf`, once, and MUST NOT change or remove any item.
Implements hydra `openspec/changes/woo-citizen-journey/specs/woo-citizen-journey/spec.md`, "A decision on a request started from a dossier MUST come
back to that dossier" (the link it comes back by).

#### Scenario: The dossier knows the request
- **GIVEN** a request started from a dossier
- **WHEN** the dossier is read
- **THEN** its `sourceOf` MUST hold the case reference
- **AND** its items MUST be unchanged

### Requirement: The Woo request reads the answers a resident gives (REQ-WDI-001)

The Woo request intake SHALL read a period date written as `jjjj-mm-dd` or day first (`dd-mm-jjjj`, also with `/` or `.` and without leading zeros) and SHALL keep it as `jjjj-mm-dd`. It SHALL read the requester kind from its stored value or from the Dutch word the form shows for it (Inwoner, Journalist, Organisatie), in any case.

#### Scenario: A resident writes the period day first
- GIVEN Sanne asks for documents from 01-01-2026 to 13/10/2026
- WHEN the portal forwards her request
- THEN the case is opened and keeps the period as 2026-01-01 to 2026-10-13
- @e2e exclude pinned through the portal route by `PortalWooRequestDutchAnswersTest::testADayWrittenDayFirstIsKeptAsADate`

#### Scenario: A resident's requester kind arrives as the word she read
- GIVEN the request says she asks as "Inwoner"
- WHEN it is opened
- THEN the case keeps `burger`
- @e2e exclude pinned by `PortalWooRequestDutchAnswersTest::testTheRequestersDutchWordIsKeptAsItsValue`

### Requirement: A refused Woo request names the field in the resident's language (REQ-WDI-002)

When the portal route refuses a Woo request because of one answer, it SHALL answer 400 with `errors` holding that field's name and one sentence, and SHALL word that sentence in Dutch unless the forward asks for English. Nothing SHALL be written.

#### Scenario: A day that does not exist
- GIVEN Sanne writes 31-02-2026 as the start of the period
- WHEN the portal forwards her request
- THEN the route answers 400 with `errors.periodeVan` "Schrijf de datum als dag-maand-jaar, bijvoorbeeld 1-3-2026." and opens no case
- @e2e exclude pinned by `PortalWooRequestDutchAnswersTest::testAnImpossibleDayIsRefusedOnItsFieldInDutch` and `testEveryRefusalNamesItsFieldInDutch`

### Requirement: The confirmation names its dates as days (REQ-WDI-003)

The answer to a Woo request that was opened SHALL carry each of its dates (term start, deadline, receipt) also as the day a person reads ("14 oktober 2026"), written by the formatter the letters use, beside the stored value. The portal confirmation SHALL name the readable days.

#### Scenario: Sanne reads her confirmation
- GIVEN her request was received on 14 October 2026 at 12:34 and must be answered by 11 November 2026
- WHEN the confirmation shows
- THEN it reads "Wij tellen de termijn vanaf 14 oktober 2026. U krijgt uiterlijk op 11 november 2026 antwoord."
- @e2e exclude pinned by `PortalWooRequestDutchAnswersTest::testTheConfirmationNamesItsDatesAsDays` and `PortalContributionProviderTest::testTheWooRequestSavesHalfwayAndNamesTheCaseWhenItIsIn`

### Requirement: A request is filed on the current version of the case type

The Woo request intake SHALL file a new request on the version of the Woo request case type that nothing has superseded, found from the seeded first version along `supersededBy`. A link that cannot be read SHALL end the walk on the last readable version, and a loop SHALL end where it would repeat.

#### Scenario: version 2 is current
- **GIVEN** version 1 is superseded by version 2
- **WHEN** a resident sends a request
- **THEN** the case is filed on version 2

### Requirement: Every version of the Woo case type is a Woo request

A rule that holds for Woo requests only SHALL hold for a case on any version of the Woo request case type: the first version by its fixed id, a later one by the shared identifier.

#### Scenario: a clarification on version 2
- **WHEN** a handler asks a clarification on a case of version 2
- **THEN** it is asked, as on version 1, and refused on a case of another type

### Requirement: A case filed for a resident names who asked (REQ-WRI-006)

A Woo request that carries a requester name SHALL write that name as the case's `initiatorDisplayName`, unless the writer set one, whichever path wrote it: the intake writes it, and a case written straight into the case schema (portaliq's create, decision 179) gets it from the answer its case type's `portalIntake.requesterName` names. The case page's Requester SHALL show `initiatorDisplayName`, so a request filed by a resident without a register row reads with their name, and a case naming nobody reads as empty.

#### Scenario: A portal request shows its requester
@e2e exclude filing a request mutates a shared instance; covered by WooRequestIntakeTest and formatters.spec.js
- **GIVEN** a resident who files a Woo request on the portal as "Sanne de Vries"
- **WHEN** a handler opens the case
- **THEN** Requester reads "Sanne de Vries"

#### Scenario: A request portaliq writes straight into the case names its requester
@e2e exclude filing a request mutates a shared instance; covered by CaseTypeIntakeTest
- **GIVEN** the Woo case type's `portalIntake.requesterName` is `verzoekerNaam`
- **WHEN** portaliq creates a case whose answers carry `verzoekerNaam` "Sanne de Vries" and no `initiatorDisplayName`
- **THEN** the case carries `initiatorDisplayName` "Sanne de Vries"

#### Scenario: A request without a name names nobody
@e2e exclude covered by WooRequestIntakeTest
- **GIVEN** a request converted from a phone call without a requester name
- **WHEN** the case is written
- **THEN** it carries no `initiatorDisplayName`

### Requirement: The dossier is linked to the case after the case is answered (REQ-PSM-002)

When a Woo request starts from the resident's own dossier, `start()` SHALL check the dossier is the resident's before it writes the case (REQ-WRI-003, unchanged), and SHALL answer the case without waiting for the dossier link: it SHALL queue one `LinkCollectionToCaseJob` with the register, the case, the dossier and the resident. The job SHALL check again that the dossier is the resident's and SHALL then write one case object per dossier item and record the case in the dossier's `sourceOf` once, exactly as REQ-WRI-004 describes. Where no job list is available the link SHALL be written before answering, as before.

#### Scenario: The case is answered before the dossier is linked
<!-- @e2e exclude Timing; pinned by WooRequestIntakeTest::testWithAJobListTheDossierIsLinkedAfterTheCaseIsAnswered. -->

- **GIVEN** a resident's dossier with two publications
- **WHEN** they start a Woo request from it
- **THEN** the answer names the case, no case object exists yet, and one link job is queued
- **AND** after the job runs the case has two case objects and the dossier names the case once

### Requirement: A case the system writes opens as a staff-created case does (REQ-WRI-005)

A case written by the system for a resident SHALL take every empty opening field from its case type (first status, handler, handling group, confidentiality, the moment it entered its first status), and SHALL be announced as created once, so every listener that answers a new case runs for it. A value the writer set SHALL be kept.

#### Scenario: A Woo request filed through the portal is acknowledged

- **GIVEN** the shipped Woo request case type
- **WHEN** a resident files a Woo request through the portal
- **THEN** the case is announced as created exactly once
- **AND** an acknowledgement of receipt is queued for it

#### Scenario: The filed case carries its case type's opening fields

- **GIVEN** a case type with handling group `behandelaars` and confidentiality `intern`
- **WHEN** a resident files a case of that type through the portal
- **THEN** the case's handling group is `behandelaars`, its confidentiality is `intern`, its status is the case type's first status, and it records when it entered that status
- **AND** a case type that names no handler leaves the case without one

### Requirement: Only portaliq may file a case for a resident without a signed-in user (REQ-WRI-006)

The case schema's create rule SHALL name the app principal `app:portaliq`, so a portal submit onto a destination closed to the public can create the case inside OpenRegister's organisation scope for that app, without the system scope. The grant SHALL be for create only: it SHALL NOT appear in the case's read, update or delete rules, and no other app SHALL be named. Staff and the background service SHALL keep their own create entries.

#### Scenario: The shipped case schema lets portaliq create a case and nothing more
@e2e exclude a schema rule is not observable in a browser; asserted in tests/Unit/Settings/CaseCreateByPortaliqRuleTest.php

- **GIVEN** the case schema as the import ships it
- **WHEN** its authorization block is read
- **THEN** its create rule names `app:portaliq` beside `dossiq-medewerkers` and `dossiq-background-service`
- **AND** its read, update and delete rules name no `app:` principal
