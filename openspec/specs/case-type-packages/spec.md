# case-type-packages Specification

**OpenSpec changes**: [handelsregister-case-content-as-drawn](../../changes/archive/2026-12-01-handelsregister-case-content-as-drawn/) _(archived 2026-12-01)_

## Purpose

What the shipped case type packages hold, so an installed package walks the steps its boards draw.

## Requirements

### Requirement: A counter registration confirms on the ID check, not on a kept ID copy

The Handelsregister counter registrations SHALL guard their confirming transition on the ID check date (`datumIdentiteitscontrole`) and SHALL NOT require an `Identiteitsbewijs` document.

#### Scenario: The demo eenmanszaak can be confirmed
- **GIVEN** HR-2026-0412 of the `kvk` example set is in status Beoordeling with its KVK-nummer, registration date and ID check date filled
- **WHEN** Sanne opens the case
- **THEN** no "Vereist veld ontbreekt" warning shows
- **AND** the header reads "stap 4 van 5"
- **AND** "Inschrijving bevestigen" is enabled

### Requirement: The annual accounts case names no decision

The annual accounts case type SHALL walk five steps (Termijn bewaken, Deponering, Te laat gesignaleerd, Signaal aan het OM, Afgesloten) and its "Wat nu?" card SHALL NOT name a decision step.

#### Scenario: A late filing
- **GIVEN** HR-2026-0349 is in status Te laat after Te laat gesignaleerd, and its filing never came
- **WHEN** Lotte opens the case
- **THEN** the step chip reads "stap 4 van 5" with step 2 drawn as missed
- **AND** the card reads "Wat nu? Signaal aan het OM verzenden" and says there is no decision of KVK and no bezwaar

### Requirement: The demo cases are named as their boards name them

The two board cases of the `kvk` example set SHALL carry the title their board's header draws: HR-2026-0412 the company's name, HR-2026-0349 the company's name and its financial year. The case type stays in the type pill, so the title does not repeat it.

#### Scenario: The counter registration's header
- **GIVEN** the `kvk` example set is installed
- **WHEN** Sanne opens HR-2026-0412
- **THEN** the header's name reads "Bakkerij De Gouden Korst" and the type pill reads "Inschrijving eenmanszaak"

#### Scenario: The late annual accounts' header
- **GIVEN** the `kvk` example set is installed
- **WHEN** Lotte opens HR-2026-0349
- **THEN** the header's name reads "Kwakkel Advies B.V., boekjaar 2025"

### Requirement: Dossiq ships an organisation onboarding package

Dossiq MUST ship an on-request package `organisatie-onboarding` whose case type runs request, intake, set-up,
delivery and acceptance, shows step progress, and declares its header buttons as configuration.

#### Scenario: The intake is completed from the header
@e2e exclude covered by tests/Unit/Settings/OrganisationOnboardingPackageTest.php::testIntakeAfrondenMovesTheCaseIntoSetUp (phpunit)

- GIVEN a case of type `organisatie-onboarding` in status In behandeling (phase Intake)
- WHEN the handler clicks "Intake afronden"
- THEN the case moves to In uitvoering (phase Inrichten tenant)

#### Scenario: Aborting asks for a reason
@e2e exclude covered by tests/Unit/Settings/OrganisationOnboardingPackageTest.php::testAfbrekenAsksWhyAndEndsTheCase (phpunit)

- WHEN the handler clicks "Afbreken"
- THEN a dialog asks why the onboarding stops, and the case moves to Beëindigd

### Requirement: a move case writes the new address into the organisation register

The `handelsregister-mutaties` package SHALL ship a case type `kvk-verhuizing` whose answers hold the new address as
structured fields, and whose done transition SHALL update the organisation object matched by the case's KVK number
with that address through the generic `writeObject` action.

#### Scenario: finishing a move updates the address

- GIVEN a `kvk-verhuizing` case with `kvkNummer` 90000001, `nieuweStraatnaam` Korenmolenstraat, `nieuwHuisnummer` 8,
  `nieuwePostcode` 3812PL, `nieuwePlaats` Amersfoort and a `datumIngang`
- AND a `dossiq/kvkCompany` object with `kvkNumber` 90000001
- WHEN the clerk runs "Verhuizing inschrijven"
- THEN the case moves to Afgehandeld
- AND that object's `address` is {Korenmolenstraat, 8, 3812PL, Amersfoort} and its other fields are unchanged

#### Scenario: the address must be complete

@e2e exclude covered by tests/Unit/Service/Transitions/RegisterAMoveGuardsTheAddressTest.php (phpunit)

- GIVEN a `kvk-verhuizing` case without `nieuwePostcode`
- WHEN the clerk runs "Verhuizing inschrijven"
- THEN the move is refused by the requiredField guard on `nieuwePostcode`

#### Scenario: no organisation with that number

- GIVEN a `kvk-verhuizing` case whose `kvkNummer` matches no `kvkCompany`
- WHEN the clerk runs "Verhuizing inschrijven"
- THEN the case moves to Afgehandeld and the writeObject action row reports the failed write

### Requirement: A policy dossier package
Dossiq MUST ship an on-request package `beleidsdossier` with one case type for the dossier of a
policy or legislative trajectory, its phases as statuses with step progress.

#### Scenario: Six phases on the bar
@e2e exclude covered by tests/Unit/Settings/PackageStatusBarAndPublicWordsTest.php::testSixPhasesOnTheBarAndTheClosingsOffIt (phpunit)
- GIVEN the package is installed
- WHEN a user opens a case of type Beleidsdossier
- THEN the step bar MUST show Verkenning, Hoofdlijnen, Internetconsultatie, Advies Raad van State, Tweede Kamer and Eerste Kamer
- AND the closing statuses In werking getreden and Ingetrokken MUST stay off the bar unless the case is in one

#### Scenario: The voorbeeldzaken dossier
- GIVEN the voorbeeldzaken example set is installed after the package
- WHEN a user opens DOS-2026-014
- THEN the case MUST be in Internetconsultatie, owned by Wouter Dijkstra
- AND it MUST list the hoofdlijnennota MVZ-2026-4021 and both Wdto Kamervragen as related cases

### Requirement: The policy dossier draws board DqDossier's Overview and side column
The beleidsdossier case type MUST list Kerngegevens (`case-overview-sections`) and the dossier's documents
(`case-documents-list`) as its Overview cards, and the related cases, who is involved and the course of the dossier
(`side-related-cases`, `side-social-people`, `side-case-course`) as its side cards, with configuration only.

#### Scenario: The Wdto dossier as the board draws it
- GIVEN the package and the voorbeeldzaken example set are installed
- WHEN Wouter Dijkstra opens DOS-2026-014
- THEN the Overview MUST show Kerngegevens with Dossiernummer, Beleidsterrein, Directie, Opdrachtgever, Beoogde inwerkingtreding and Rubricering
- AND it MUST show Documenten with the advies toezichthouder and the consultatieverslag
- AND the side column MUST show the related note and Kamervragen, the people involved with Wouter Dijkstra as owner, and the dossier's course
- AND the generic case data, priority, locations, case plan, term and flows cards MUST NOT show

### Requirement: A first registration's statuses carry words for the applicant
Every status type in the `handelsregister-inschrijving` package SHALL carry a `publicDescription` in Dutch and
English, written for the applicant, so a portal can say what the status means without publishing the handler's
`description`.

#### Scenario: The applicant opens a registration under assessment
@e2e exclude covered by tests/Unit/Settings/PackageStatusBarAndPublicWordsTest.php::testAssessmentTellsTheApplicantADecisionFollows + tests/Unit/Service/Transitions/StatusPublicLabelsTest.php::testDeclaredDescriptionIsShown (phpunit)
- **GIVEN** the `handelsregister-inschrijving` package is installed
- **AND** a registration case is in status Beoordeling
- **WHEN** the applicant's portal reads the case
- **THEN** `statusPublicDescription` reads "Je opgave is gecontroleerd. We nemen nu een besluit."
- **AND** the case's steps carry that description on the Beoordeling step

#### Scenario: The handler's description stays inside
@e2e exclude covered by tests/Unit/Settings/PackageStatusBarAndPublicWordsTest.php::testEveryStatusHasPublicWordsApartFromTheHandlers + tests/Unit/Service/Transitions/StatusPublicLabelsTest.php::testDescriptionNeverFallsBackToTheInternalOne (phpunit)
- **GIVEN** a status type of the package
- **WHEN** a portal reads its public description
- **THEN** it reads the `publicDescription`, never the internal `description`

### Requirement: The Issue case type carries the issue-tracker fields (REQ-CTP-ISSUE-02)

The package `conduction-issues` SHALL declare on case type `conduction-issue` the fields repository, issueNummer, issueUrl, trackerStatus (open or gesloten), labels, toegewezen and mijlpaal, so an issue-tracker sync can keep a case and its issue together. It SHALL contain no sync-specific code.

#### Scenario: A synced issue's details are on the case
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest, and the case page by the Playwright run of integriq's issue-tracker-sync
- **GIVEN** the package installed and an issue-tracker sync that links issue 42 of `example-org/example-repo`
- **WHEN** the sync creates the case
- **THEN** the case SHALL carry repository `example-org/example-repo`, issueNummer 42, the issue URL and trackerStatus open

### Requirement: The Issue case type carries the publish fields (REQ-CTP-ISSUE-03)

The package `conduction-issues` SHALL declare on case type `conduction-issue` the fields publishTarget (`<owner>/<repo>`, `private:<repo>` or `archive`), publicatieStatus (nog-niet, klaar, review-nodig or gepubliceerd), publicatieVoorstel (the redacted proposal) and publicatieGoedgekeurd (the reviewer's approval), so integriq can publish a reviewed case as a new issue. It SHALL contain no publish-specific code.

#### Scenario: A case is marked for publication
@e2e exclude package configuration with no screen of its own; covered by PHPUnit ConductionIssuesPackageTest, and the publish flow by integriq's case-publish-to-github tests
- **GIVEN** the package installed
- **WHEN** a case worker sets publishTarget `example-org/example-repo` and publicatieStatus `klaar`
- **THEN** the case SHALL carry both values, and integriq's publisher SHALL read it as ready to publish

### Requirement: The Cases index publishes a selection to GitHub through integriq (REQ-CTP-ISSUE-04)

The Cases index SHALL offer a bulk action "Publish to GitHub" (under More) that sends the selected case ids to integriq's admin-only `POST /apps/integriq/api/issue-tracker/publish` in batches of at most 100, and SHALL show integriq's per-case outcome counts (published, needs review, skipped) above the list. dossiq SHALL decide nothing about a case's readiness, target or content: integriq answers that per case, so a selection that mixes ready and unready cases is safe. A refused call SHALL stop the run and say why (not an administrator, no integriq, request budget paused, unreachable); batches sent before the refusal stay counted.

#### Scenario: A mixed selection is published
- **GIVEN** three selected Issue cases, one ready with a target, one whose text the outbound content guard holds, one not ready
- **WHEN** an administrator chooses More, Publish to GitHub
- **THEN** integriq SHALL be called once with the three ids
- **AND** the notice SHALL read "1 case published, 1 case needs review, 1 case skipped" as a warning

#### Scenario: A non-administrator is refused
@e2e exclude needs integriq on the instance; covered by vitest casePublish.spec.js
- **GIVEN** a case worker who is not an administrator
- **WHEN** they choose Publish to GitHub
- **THEN** integriq SHALL answer 403 and the notice SHALL say only an administrator can publish cases to GitHub, and nothing SHALL be published

### Requirement: Conduction's issues run as a case type (REQ-CTP-ISSUE-01)

The package `conduction-issues` SHALL ship one case type `conduction-issue` with the statuses Nieuw, Refinement, Opgepakt, In behandeling, In review, Te deployen, Opgelost and Gesloten, and the fields type, prioriteit, component, klant, melder, behandelaar, sprint and externeSleutel. It SHALL contain no issue-specific code.

#### Scenario: An issue follows the Jira-like flow

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testAnApprovedReviewResolvesAndAResolvedIssueClosesOrReopens (phpunit)

- **GIVEN** an issue in status In review
- **WHEN** the reviewer approves it
- **THEN** the case SHALL move to Opgelost, and from there to Gesloten or back to In behandeling

#### Scenario: A refined issue and a fix waiting for deployment

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testARefinedIssueAndAFixWaitingForDeployment (phpunit)

- **GIVEN** an issue in Nieuw that needs working out before anyone can pick it up
- **WHEN** a handler refines it
- **THEN** the case SHALL move to Refinement, and from there to Opgepakt, In behandeling or Gesloten
- **AND** a fix approved in In review MAY move to Te deployen first, and from there to Opgelost, or back to In behandeling

#### Scenario: A former Jira key is searchable

@e2e exclude checked by hand on a dev instance with the package and the example set installed (dossiq#10358, 25 Dec 2026: `_search=WOO-589` finds the issue); that the example set writes `externeSleutel` is asserted by tests/Unit/Settings/ConductionIssuesPackageTest.php::testExampleSetUsesDeclaredFields (phpunit)

- **GIVEN** an issue with externeSleutel WOO-589
- **WHEN** a user searches for WOO-589
- **THEN** the issue SHALL be found

### Requirement: Jira issue types with their own workflow get their own case type (REQ-CTP-ISSUE-05)

The package `conduction-issues` SHALL also ship the case types `conduction-epic` (Epic), `conduction-beheermelding` (Beheermelding), `conduction-partnerbesluit` (Partnerbesluit) and `conduction-iso-registratie` (ISO-registratie), each with its own statuses, exactly one final status, its own flow and an `externeSleutel` field, because the Jira issue types they replace run a workflow of their own. The Issue case type SHALL declare `acceptatiecriteria`, `schatting` and `tshirt`. A Jira global transition (from any status) SHALL be written as one explicit move per source status, never as a wildcard. It SHALL contain no case-type-specific code.

#### Scenario: A service request waits on the client

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testAServiceRequestWaitsOnTheClientAndTheClientApproves (phpunit)

- GIVEN the package is installed
- WHEN a Beheermelding moves from Te deployen with "Naar klant"
- THEN its status is Wacht op klant
- AND "Klant akkoord" moves it to Opgelost

#### Scenario: A partner decision is recorded

@e2e exclude covered by tests/Unit/Settings/ConductionIssuesPackageTest.php::testARejectedPartnerDecisionIsAfgewezenAndClosesAsGesloten (phpunit)

- GIVEN a Partnerbesluit in Besluit
- WHEN the partners reject it
- THEN its status is Afgewezen and "Sluiten" moves it to the final status Gesloten
