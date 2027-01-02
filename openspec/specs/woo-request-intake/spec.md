# woo-request-intake Specification

## Purpose
How a Woo request enters dossiq: one intake service (`RequestCaseIntake`) opens every Woo request case, whether a resident starts it from a portal dossier or from the request form in steps, on the seeded Woo request case type, and answers with the case number and the deadline.

## Requirements

### Requirement: The Woo request keeps what kind of documents and which requester (REQ-SWS-010)
`DisclosureRequestForm` MUST accept the optional fields `documentSoorten` (a list of `besluiten`,
`rapporten`, `correspondentie`, `alles`), `toelichting`, `verzoekerNaam`, `verzoekerEmail` and
`verzoekerType` (`burger`, `journalist`, `organisatie`), and MUST keep them on `case.wooRequest`.
The requester fields MUST also fill the Woo case type's intake properties of the same name. A
value outside its list, or an address that is not an e-mail address, MUST be refused with
`invalid`. `PortalRequestController` MUST forward the new fields. The required fields of
REQ-WRI-002 MUST stay as they are, so pipelinq's conversion is unaffected.

#### Scenario: A request with document kinds
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testTheRequestKeepsTheDocumentKindsAndTheRequester (phpunit)
- **GIVEN** a portal request with `documentSoorten` `["besluiten", "correspondentie"]`
- **WHEN** `start()` runs
- **THEN** `case.wooRequest.documentSoorten` MUST hold both values

#### Scenario: An unknown document kind
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testAnAnswerOutsideItsListIsRefusedAndWritesNothing (phpunit)
- **GIVEN** a request with `documentSoorten` `["geheim"]`
- **WHEN** `start()` runs
- **THEN** it MUST refuse with `invalid` and write no case

#### Scenario: Pipelinq without the new fields
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testAConversionWithoutTheNewAnswersCarriesNone (phpunit)
- **GIVEN** a pipelinq conversion with only `onderwerp`
- **WHEN** `start()` runs
- **THEN** the case MUST be opened as today

### Requirement: The intake answers with the case number and deadline (REQ-SWS-011)
`start()` MUST answer `{caseId, caseUrl, identifier, deadline}`, reading `identifier` and
`deadline` back from the written case. When the case carries no deadline yet, the answer MUST
leave `deadline` out rather than send an empty value.

#### Scenario: The deadline is computed
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testTheAnswerNamesTheCaseNumberAndTheDeadline (phpunit)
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
@e2e exclude covered by tests/Unit/Settings/WooVerzoekSeedTest.php::testTheCaseTypeIsSeededUnderTheIdTheIntakeOpens, tests/Unit/Settings/WooVerzoekSeedTest.php::testEightStatusesFromOntvangstToAfgehandeld and tests/Unit/Settings/WooVerzoekSeedTest.php::testFourResultTypes (phpunit)
- **GIVEN** dossiq installed with its register imported
- **WHEN** an admin opens the case types
- **THEN** "Woo-verzoek" MUST be listed with eight statuses and four result types
- **AND** a new case of this type MUST get a deadline 28 days after its start

### Requirement: One service creates every Woo request (REQ-WRI-002)
`OCA\Dossiq\Service\Intake\RequestCaseIntake::start(array $request): array` MUST be the
only code that opens a Woo request for a resident. Its former name `OCA\Dossiq\Woo\WooRequestIntake`
MUST stay resolvable from the container (an alias), because pipelinq asks for it by that name. It MUST take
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
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testARequestOpensAWooCaseForTheResident + ::testEveryDossierItemBecomesACaseObject (phpunit)
- **GIVEN** a resident's dossier with two publications
- **WHEN** `start()` runs with that dossier, an onderwerp and `origin: portal`
- **THEN** a Woo request case MUST exist with `portalSubject` the resident's subjectRef
- **AND** it MUST have two case objects of type `opencatalogi.publication` pointing at those publications

#### Scenario: An employee converts a question
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testAConvertedQuestionOpensTheSameKindOfCase (phpunit)
- **GIVEN** a ticket asked from a dossier
- **WHEN** pipelinq calls `start()` with `origin: pipelinq` and the ticket as `originReference`
- **THEN** the case MUST be the same kind of case, for the same resident, with the dossier's items as case objects

#### Scenario: A request without a dossier
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testARequestWithoutADossier (phpunit)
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
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testSomeoneElsesDossierIsNotFound (phpunit)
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
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testTheDossierRecordsTheCaseOnce (phpunit)
- **GIVEN** a request started from a dossier
- **WHEN** the dossier is read
- **THEN** its `sourceOf` MUST hold the case reference
- **AND** its items MUST be unchanged

### Requirement: The Woo request reads the answers a resident gives (REQ-WDI-001)

The Woo request intake SHALL read a period date written as `jjjj-mm-dd` or day first (`dd-mm-jjjj`, also with `/` or `.` and without leading zeros) and SHALL keep it as `jjjj-mm-dd`. It SHALL read the requester kind from its stored value or from the Dutch word the form shows for it (Inwoner, Journalist, Organisatie), in any case.

#### Scenario: A resident writes the period day first
@e2e exclude covered by tests/Unit/Disclosure/PortalWooRequestDutchAnswersTest.php::testADayWrittenDayFirstIsKeptAsADate (phpunit)
- GIVEN Sanne asks for documents from 01-01-2026 to 13/10/2026
- WHEN the portal forwards her request
- THEN the case is opened and keeps the period as 2026-01-01 to 2026-10-13

#### Scenario: A resident's requester kind arrives as the word she read
@e2e exclude covered by tests/Unit/Disclosure/PortalWooRequestDutchAnswersTest.php::testTheRequestersDutchWordIsKeptAsItsValue (phpunit)
- GIVEN the request says she asks as "Inwoner"
- WHEN it is opened
- THEN the case keeps `burger`

### Requirement: A refused Woo request names the field in the resident's language (REQ-WDI-002)

When the portal route refuses a Woo request because of one answer, it SHALL answer 400 with `errors` holding that field's name and one sentence, and SHALL word that sentence in Dutch unless the forward asks for English. Nothing SHALL be written.

#### Scenario: A day that does not exist
@e2e exclude covered by tests/Unit/Disclosure/PortalWooRequestDutchAnswersTest.php::testAnImpossibleDayIsRefusedOnItsFieldInDutch (phpunit)
- GIVEN Sanne writes 31-02-2026 as the start of the period
- WHEN the portal forwards her request
- THEN the route answers 400 with `errors.periodeVan` "Schrijf de datum als dag-maand-jaar, bijvoorbeeld 1-3-2026." and opens no case

### Requirement: The confirmation names its dates as days (REQ-WDI-003)

The answer to a Woo request that was opened SHALL carry each of its dates (term start, deadline, receipt) also as the day a person reads ("14 oktober 2026"), written by the formatter the letters use, beside the stored value. The portal confirmation SHALL name the readable days.

#### Scenario: Sanne reads her confirmation
@e2e exclude covered by tests/Unit/Disclosure/PortalWooRequestDutchAnswersTest.php::testSannesConfirmationReadsHerDates (phpunit)
- GIVEN her request was received on 14 October 2026 at 12:34 and must be answered by 11 November 2026
- WHEN the confirmation shows
- THEN it reads "Wij tellen de termijn vanaf 14 oktober 2026. U krijgt uiterlijk op 11 november 2026 antwoord."

### Requirement: A request is filed on the current version of the case type

The Woo request intake SHALL file a new request on the version of the Woo request case type that nothing has superseded, found from the seeded first version along `supersededBy`. A link that cannot be read SHALL end the walk on the last readable version, and a loop SHALL end where it would repeat.

#### Scenario: version 2 is current
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php::testARequestIsFiledOnTheCurrentVersionOfTheCaseType (phpunit)
- **GIVEN** version 1 is superseded by version 2
- **WHEN** a resident sends a request
- **THEN** the case is filed on version 2

### Requirement: Every version of the Woo case type is a Woo request

A rule that holds for Woo requests only SHALL hold for a case on any version of the Woo request case type: the first version by its fixed id, a later one by the shared identifier.

#### Scenario: a clarification on version 2
@e2e exclude covered by tests/Unit/Service/AanvullingsverzoekServiceTest.php::testAClarificationIsAskedOnEveryVersionOfTheWooCaseType (phpunit)
- **WHEN** a handler asks a clarification on a case of version 2
- **THEN** it is asked, as on version 1, and refused on a case of another type

### Requirement: A case filed for a resident names who asked (REQ-WRI-006)

A Woo request that carries a requester name SHALL write that name as the case's `initiatorDisplayName`, unless the writer set one, whichever path wrote it: the intake writes it, and a case written straight into the case schema (portaliq's create, decision 179) gets it from the answer its case type's `portalIntake.requesterName` names. The case page's Requester SHALL show `initiatorDisplayName`, so a request filed by a resident without a register row reads with their name, and a case naming nobody reads as empty.

#### Scenario: A portal request shows its requester
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testTheCaseNamesWhoAsked (phpunit)
- **GIVEN** a resident who files a Woo request on the portal as "Sanne de Vries"
- **WHEN** a handler opens the case
- **THEN** Requester reads "Sanne de Vries"

#### Scenario: A request portaliq writes straight into the case names its requester
@e2e exclude covered by tests/Unit/Service/Intake/CaseTypeIntakeTest.php::testAReceivedRequestIsCompleted (phpunit)
- **GIVEN** the Woo case type's `portalIntake.requesterName` is `verzoekerNaam`
- **WHEN** portaliq creates a case whose answers carry `verzoekerNaam` "Sanne de Vries" and no `initiatorDisplayName`
- **THEN** the case carries `initiatorDisplayName` "Sanne de Vries"

#### Scenario: A request without a name names nobody
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeTest.php::testTheCaseNamesWhoAsked (phpunit)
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
@e2e exclude covered by tests/Unit/Disclosure/PortalFiledCaseOpensLikeAStaffCaseTest.php::testTheFiledCaseIsAnnouncedAndItsReceiptIsQueued (phpunit)

- **GIVEN** the shipped Woo request case type
- **WHEN** a resident files a Woo request through the portal
- **THEN** the case is announced as created exactly once
- **AND** an acknowledgement of receipt is queued for it

#### Scenario: The filed case carries its case type's opening fields
@e2e exclude covered by tests/Unit/Disclosure/PortalFiledCaseOpensLikeAStaffCaseTest.php::testTheFiledCaseTakesItsOpeningFieldsFromItsCaseType (phpunit)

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

### Requirement: dossiq receives a Woo request in opencatalogi's shape (REQ-WTO-001)

`OCA\Dossiq\Service\Intake\RequestCaseIntake` SHALL offer
`receive(array $answers, string $receivedAt = '', string $origin = 'portal-form'): array`.

It SHALL read the answer keys opencatalogi's intake reads: `requestedInformation` (required),
`requesterName`, `requesterEmail`, `requesterPhone`, `requesterAddress`, and the optional
`channel` (`web`, `email`, `post`, `counter`, `phone`) and `subjectRef`. It SHALL map them onto
the case: `requestedInformation` to `wooRequest.omschrijving` and, cut at 120 characters on a word
boundary, to `wooRequest.onderwerp`; `requesterName` to `wooRequest.verzoekerNaam`;
`requesterEmail` to `wooRequest.verzoekerEmail`; and `channel` to the case `intakeChannel`
(`web` to `website`, `email` to `email`, `post` to `post`, `counter` to `balie`, `phone` to
`phone`). Phone and address SHALL be kept beside the name and e-mail address, as
`wooRequest.verzoekerTelefoon` and `wooRequest.verzoekerAdres` (amended 10 Oct: the Woo case type
seeds no requester role type, and a role requires a participant reference an anonymous requester
does not have). `origin` SHALL be one of
`portal-form` or `opencatalogi`, and both SHALL be added to `RequestCaseIntake::ORIGINS` and to the
`wooRequest.origin` enum. For these two origins `subjectRef` SHALL be optional.

It SHALL answer exactly these keys:
`{outcome: 'armed'|'not-armed'|'refused'|'unavailable', requestId: string, reference: string, dueAt: string, message: string, caseUrl: string}`,
where `requestId` is the case uuid, `reference` is the case `identifier`, and `dueAt` is the rolled
deadline as `Y-m-d`. A refusal SHALL store nothing.

`OCA\Dossiq\Portal\PortalContributionProvider` SHALL offer
`receiveWooRequest(array $answers, string $receivedAt = ''): array`, the same name, arguments and
first five return keys as `OCA\OpenCatalogi\Portal\PortalContributionProvider::receiveWooRequest()`,
calling `receive()` with origin `portal-form`.

#### Scenario: An anonymous portal form becomes a Woo case
- **GIVEN** dossiq installed with the Woo request case type and the term engine available
- **WHEN** `PortalContributionProvider::receiveWooRequest(['requestedInformation' => 'Alle adviezen over de Stationsweg 2025', 'requesterName' => 'J. de Vries', 'requesterEmail' => 'j@example.nl'], '2026-11-27T10:15:00+01:00')` is called
- **THEN** it SHALL answer `outcome` `armed`, a `requestId` that is a case uuid, the case `identifier` as `reference`, and `dueAt` `2026-12-28`
- **AND** the case SHALL carry `wooRequest.origin` `portal-form`, `intakeChannel` `website` and `wooRequest.verzoekerEmail` `j@example.nl`

#### Scenario: A request for nothing is refused and stores nothing
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php::testARequestForNothingIsRefusedAndWritesNothing (phpunit)
- **GIVEN** answers with an empty `requestedInformation`
- **WHEN** `receive()` is called
- **THEN** it SHALL answer `outcome` `refused` with a message saying what is missing, and empty `requestId`, `reference` and `dueAt`
- **AND** no case SHALL have been written

#### Scenario: The same keys on both sides
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php::testEveryOutcomeCarriesAllSixKeysAsStrings (phpunit)
- **GIVEN** opencatalogi's `receiveWooRequest()` docblock return shape `{outcome, requestId, reference, dueAt, message}`
- **WHEN** dossiq's `receiveWooRequest()` answers any outcome
- **THEN** every one of those five keys SHALL be present and a string

### Requirement: armed means a term runs, counted from when the requester sent it (REQ-WTO-002)

Under Woo art. 4.4 lid 1 and Awb art. 4:1 the term runs from receipt. `receive()` SHALL start the
case on `receivedAt` (falling back to now only when it is empty or unreadable) and SHALL answer
`armed` only when all of these hold after the write: the case has a statutory term instance, the
instance's FlowTimer is armed, and the case `deadline` equals the instance's rolled
`endDateCurrent`. `dueAt` SHALL be that date. When the case was written but any of these fails,
it SHALL answer `not-armed` with the case's `requestId` and `reference`, an empty `dueAt` and the
reason, and the case SHALL carry an internal timeline entry saying the term did not start. When
OpenRegister, the dossiq register, the case type or the term engine is missing, it SHALL answer
`unavailable` and SHALL write nothing.

#### Scenario: The term counts from the moment the requester sent it
- **GIVEN** a portal form sent on 2026-11-27 and delivered by portaliq's job on 2026-11-30
- **WHEN** the delivery calls `receiveWooRequest()` with `receivedAt` 2026-11-27T23:50:00+01:00
- **THEN** the case `startDate` SHALL be 2026-11-27 and `dueAt` SHALL be 2026-12-28

#### Scenario: A portal form filed under a derived case type runs on its parent's term
- **GIVEN** the Zuiddrecht site's public Woo form, bound to case type `woo-verzoek-site`, whose `parentCaseType` is `woo-verzoek` and which declares no term of its own
- **WHEN** a visitor without a session submits it
- **THEN** the case SHALL have one running statutory term, resolved from `woo-verzoek`'s definition, whose end date is the case `deadline` the submit answered

#### Scenario: The requester is told when the clock started
@e2e exclude covered by tests/Unit/Service/AcknowledgementDutyTest.php::testTheAcknowledgementNamesTheStartAndTheDueDate (phpunit)
- **GIVEN** a request received through `receiveWooRequest()` with `outcome` `armed`
- **WHEN** the acknowledgement of receipt is sent to the requester
- **THEN** its text SHALL name the receipt date 2026-11-27 and the due date 2026-12-28, the same `dueAt` the intake answered

#### Scenario: A case without a running term is not reported as armed
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php::testARefusedTimerIsNotArmed (phpunit)
- **GIVEN** a term engine that refuses to arm the timer
- **WHEN** `receive()` writes the case
- **THEN** it SHALL answer `not-armed` with the case uuid and identifier and an empty `dueAt`
- **AND** the case SHALL carry an internal timeline entry naming the refusal

#### Scenario: No term engine, no case
@e2e exclude covered by tests/Unit/Disclosure/WooRequestIntakeReceiveTest.php::testNoTermEngineWritesNoCase (phpunit)
- **GIVEN** OpenRegister's term engine classes do not resolve
- **WHEN** `receive()` is called with a valid request
- **THEN** it SHALL answer `unavailable` and no case SHALL exist afterwards

### Requirement: The term behaves as opencatalogi's did, proven on its fixtures (REQ-WTO-003)

A parity suite SHALL replay opencatalogi's statutory term scenarios against dossiq's term on a
Woo case, with a fixed clock and a fixed calendar: the start told at intake; a P28D term rolled
under Awt art. 1; one P14D extension with a reason (Woo art. 4.4 lid 2) and a second refused with
nothing changed; a suspension while clarification is awaited (Awb art. 4:15 lid 1 sub a) during
which no due moment passes, and a resume that puts the term back on the clock; and a terms report
that counts `met`, `missed`, `running` and `suspended` and answers no share when nothing is decided.
Every scenario SHALL name the opencatalogi test it mirrors.

Nothing in this requirement is code for the procedure (decision 182). The term, its extension, its
suspension and the report are the generic term engine, for every case type; what is Woo is the
term definition (28 days, one extension of 14) and the case type the report groups by. The report
SHALL classify every term instance as `met` (decided on or before its end), `missed` (ran out, or
decided after its end), `suspended` (paused) or `running`, and SHALL answer `metShare` (also
published as `withinTermPct`) as met / (met + missed) with one decimal, or null when that sum is
0. The dashboard snapshot's `withinTermPercent` SHALL follow the same rule, and the dashboard
SHALL show no figure for null.

#### Scenario: One extension, a second refused
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testTheFirstExtensionIsGrantedForTwoWeeks and ::testTheSecondExtensionIsRefused and ::testARefusedSecondExtensionChangesNothing (phpunit)

- **GIVEN** a Woo case received 2026-10-05 with `deadline` 2026-11-02
- **WHEN** the handler extends with the reason "Zienswijzen van derden" and then tries again
- **THEN** the first extension SHALL move the deadline to 2026-11-16
- **AND** the second SHALL be refused with HTTP 409 and the deadline SHALL stay 2026-11-16

#### Scenario: A suspension stops the clock and a resume restarts it
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testAPauseSuspendsTheTermAndLeavesNoDueMoment and ::testAResumePutsTheTermBackOnTheClock (phpunit)

- **GIVEN** a running Woo term with `deadline` 2026-11-02 and a requester reachable by e-mail
- **WHEN** the handler asks for clarification on 2026-10-12 and the requester answers on 2026-10-19
- **THEN** while suspended the term SHALL report `suspended` and no reminder or expiry SHALL fire
- **AND** after the resume the `deadline` SHALL be 2026-11-09

#### Scenario: The report counts like opencatalogi's
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testTermsReportCountsEveryOutcome (phpunit)
- **GIVEN** four Woo terms in one quarter: one decided on time, one decided late, one running, one suspended
- **WHEN** the quarterly report is read for that quarter
- **THEN** the Woo case type SHALL report `met` 1, `missed` 1, `running` 1, `suspended` 1 and `metShare` 50.0

#### Scenario: A share of nothing is not full compliance
@e2e exclude covered by tests/Unit/Service/Term/StatutoryTermParityTest.php::testAShareOfNothingIsNotFullCompliance (phpunit)

- **GIVEN** two running Woo terms and none decided in the quarter
- **WHEN** the quarterly report is read
- **THEN** `metShare` for the Woo case type SHALL be null, not 100

### Requirement: Every stored opencatalogi request is imported exactly once (REQ-WTO-004)

The import is the generic `case-record-import` capability (REQ-CRI-001 to REQ-CRI-003, decision
182); what is Woo about it is configuration. The seeded Woo case type (`woo-verzoek`,
`register.d/81-woo-verzoek.json`) SHALL declare one `recordImports` entry, key
`opencatalogi-woo-requests`, that reads every `wooRequest` object in opencatalogi's `publication`
register, and `occ dossiq:case:import-records woo-verzoek` SHALL run it. `unmigrated` SHALL count the
source requests that carry no `migratedTo`.

The declaration SHALL:

1. match an existing case on `wooRequest.originReference` (the source uuid, written with
   `wooRequest.origin` `opencatalogi`), so a second run writes no second case;
2. write `startDate` and `receivedAt` from `receivedAt`, the requester into `wooRequest`
   (`verzoekerNaam`, `verzoekerEmail`, `verzoekerTelefoon`, `verzoekerAdres`), the question into
   `title` and `wooRequest.onderwerp` (cut at 120 characters) and `description` and
   `wooRequest.omschrijving`, `intakeChannel` from `channel` (`web` website, `email`, `post`,
   `counter` balie, `phone`; empty is `other`), and the old reference in `formerReferences`
   (`{application: 'opencatalogi', reference}`), declared searchable;
3. map the status: `received` to "Ontvangst", `in_progress` to "Beoordelen documenten",
   `awaiting_clarification` to "Beoordeling ontvankelijkheid" with the term suspended, `decided` to
   "Afgehandeld" with `endDate` from `decidedAt` and the term closed, and `withdrawn` to "Afgehandeld"
   with the result "Ingetrokken";
4. carry the term from `dueAt` (after its extension and suspensions), `extensionCount` and
   `extensionReason` (REQ-CRI-003; one extension is the case type's `extensionPeriod`, P14D);
5. stamp `migratedTo` (the case uuid) and `migratedAt`, and answer `termTimer` as the source timer.

#### Scenario: A running request moves with its remaining time
- **GIVEN** an opencatalogi `wooRequest` WOO-2026-A1B2C3, `received` on 2026-10-05, `dueAt` 2026-11-02, no extension
- **WHEN** the import runs on 2026-10-20
- **THEN** a Woo case SHALL exist with `startDate` 2026-10-05, `deadline` 2026-11-02 and status "Ontvangst"
- **AND** an armed FlowTimer SHALL fire at the end of 2026-11-02
- **AND** the source SHALL carry `migratedTo` with that case uuid

#### Scenario: An extended, suspended request keeps both
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testAnExtendedSuspendedRequestKeepsBoth + tests/Unit/Service/DeadlineExtensionLimitTest.php::testALaterExtensionOfASuspendedExtendedTermIsAConflict + tests/Unit/Controller/AssessedCaseControllerTest.php::testASecondWooExtensionAnswers409 (phpunit)
- **GIVEN** a source request with `extensionCount` 1, `extensionReason` "Zienswijzen", status `awaiting_clarification` and `dueAt` 2026-11-23
- **WHEN** the import runs
- **THEN** the case term SHALL show one extension with that reason, status suspended, and `deadline` 2026-11-23
- **AND** a later extension on the case SHALL be refused with 409

#### Scenario: Running the import twice changes nothing
- **GIVEN** an import that already migrated every request
- **WHEN** it runs again
- **THEN** `imported` SHALL be 0, `alreadyImported` SHALL equal the number of requests, no timer SHALL be armed and `unmigrated` SHALL be 0

#### Scenario: A half-finished request is completed, not duplicated
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testAHalfFinishedRequestIsCompletedNotDuplicated (phpunit)
- **GIVEN** a source request whose case was written but whose timer failed to arm in the last run
- **WHEN** the import runs again with the engine available
- **THEN** the existing case SHALL get its timer, the source SHALL be stamped, and only one case SHALL refer to that source

#### Scenario: A citizen's old number still finds the case
- **GIVEN** an imported case whose `formerReferences` holds WOO-2026-A1B2C3
- **WHEN** a handler searches cases for "WOO-2026-A1B2C3"
- **THEN** the case SHALL be in the results

#### Scenario: No opencatalogi, nothing to import
@e2e exclude covered by tests/Unit/Service/Import/CaseRecordImportTest.php::testWithoutOpencatalogiNothingIsImported and tests/Unit/Command/ImportCaseRecordsCommandTest.php::testAnAbsentSourceAppIsSaidAndExitsZero (phpunit)
- **GIVEN** opencatalogi is not installed
- **WHEN** `occ dossiq:case:import-records woo-verzoek` runs
- **THEN** it SHALL say opencatalogi is not installed, answer zeros, exit 0 and write nothing

### Requirement: The decision and inventory are drafted from the organisation's templates (REQ-WTO-005)

Decision 182: the drafting is the generic capability `case-document-drafts` (REQ-CDD-001 to
REQ-CDD-003), configured here. The Woo case type (`register.d/81-woo-verzoek.json`) SHALL declare
`documentDrafts.decision` (template `woo-besluit`) and `documentDrafts.inventory` (template
`woo-inventarislijst`), both in namespace `dossiq`, format `docx`, data key `wooDecision`, with
`reference` (case `identifier`), `subject` (case `title`), `receivedAt` (case `startDate`),
`decisionDate` (`@today`), `documents` (the case's `woo_assessment_schema` records by `caseRef`,
sorted by `documentRef`, numbered into `inventoryNumber`, `classification` mapped `openbaar` to
`disclose`, `deels_openbaar` to `partially-disclose`, `niet_openbaar` to `withhold`, and
`weigeringsgronden` as `groundCodes`) and `decisionKind` (the shared assessment, `not-held` without
documents, `partially-disclose` when mixed). When the handler creates the Woo decision,
`AssessedDecision::assembleDecision()` SHALL draft both and answer them under `draft` and
`inventoryDraft`; the decision record SHALL be written either way. The organisation's letterhead
and name come from the filinq template, not from the data. The `woo-besluit` and
`woo-inventarislijst` templates themselves are filinq content (filinq's `woo-request-workflow`).

#### Scenario: filinq drafts the besluit
@e2e exclude covered by tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php::testTheWooDecisionIsDraftedFromItsCaseTypesTemplateAndFiled and tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php::testTheInventoryIsDraftedFromItsOwnTemplate and tests/Unit/Service/DecisionDocument/AssessedDecisionTest.php::testFilinqDraftsTheBesluitAndTheInventory (phpunit: the besluit and the inventory are each drafted from their template, filed on the case, and answered drafted)
- **GIVEN** filinq installed with the organisation's `woo-besluit` template
- **WHEN** the handler creates the decision on a fully assessed Woo case
- **THEN** a besluit document and an inventory document SHALL be on the case, and the response SHALL say `drafted`

#### Scenario: The wooDecision has the shape filinq checks
@e2e exclude covered by tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php::testTheWooDecisionCarriesTheShapeFilinqChecks (phpunit: the decision data carries reference, subject, receivedAt, decisionDate, decisionKind and three documents with unique inventory numbers, assessments disclose, partially-disclose and withhold, and ground codes on the last two)
- **GIVEN** a Woo case with one `openbaar`, one `deels_openbaar` and one `niet_openbaar` assessment, the last two with weigeringsgronden
- **WHEN** dossiq builds the `wooDecision` for the draft request
- **THEN** it SHALL carry `reference`, `subject`, `receivedAt`, `decisionDate`, `decisionKind` and three `documents` with unique `inventoryNumber`s, assessments `disclose`, `partially-disclose` and `withhold`, and non-empty `groundCodes` on the last two

### Requirement: Without filinq the decision says no draft was made (REQ-WTO-006)

Per REQ-CDD-003: without filinq (not installed, or nobody answered the event) the draft SHALL answer
`filinq-missing`; on filinq's error it SHALL answer `failed` with filinq's error as the reason. No
placeholder document SHALL be filed. The decision response SHALL carry that answer.

#### Scenario: No filinq, no fake letter
@e2e exclude covered by tests/Unit/Service/Drafts/CaseDocumentDraftsTest.php::testAnUnhandledEventIsFilinqMissing (phpunit)
- **GIVEN** filinq is not installed
- **WHEN** the handler creates the decision
- **THEN** the decision SHALL be stored, the response SHALL carry `draft.status` `filinq-missing`, and no new document SHALL be on the case
