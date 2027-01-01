# example-set Specification

## Purpose
Dossiq's part of the Zuiddrecht story example set: the cases, contacts, groups and app configuration OpenRegister's example-set loader installs across every enabled app for a demo or test instance.

## Requirements

### Requirement: Dossiq ships its part of the zuiddrecht example set (REQ-ZES-001)

Dossiq SHALL ship `lib/Settings/example-sets/zuiddrecht.json` in the format of OpenRegister's example-set loader. The fragment SHALL declare `after: ["opencatalogi"]`. Every object SHALL find its case type, status type, result type, role type and decision type by a lookup on a row dossiq ships, and SHALL NOT declare a case type, status type or result type of its own. Every person, organisation, BSN, KVK number and e-mail address SHALL come from the cast through `{{cast:...}}`. Every date SHALL be relative to the install day.

#### Scenario: The fragment resolves against the shipped register
@e2e exclude covered in part by tests/Unit/Settings/ZuiddrechtFragmentFitsTheRegisterTest.php::testEveryDossiqObjectFitsAShippedSchema and ::testEveryObjectReferenceNamesAnObjectOfTheSet (phpunit): every dossiq object of the set names a schema the merged register ships and writes no key that schema does not declare, and every object placeholder names an object the set holds. Not tested: the named lookups against the case-type packages and openregister's cast, and value validation against each property's type
- **GIVEN** dossiq's merged register (`dossiq_register.json` plus `register.d/`) and the cast of openregister's `zuiddrecht.json`
- **WHEN** every placeholder of the fragment is resolved and every object is validated against its schema
- **THEN** every lookup SHALL find a shipped row, every object SHALL satisfy its schema, and no object SHALL carry a key its schema does not declare


#### Scenario: The set adds cases for the cast residents and businesses
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtCastCasesTest.php::testHenkHasAGrantedParkingPermitWithItsKccPhoneContact (phpunit)
- **GIVEN** an instance with openregister, opencatalogi and dossiq enabled
- **WHEN** `occ openregister:example-set:install zuiddrecht` runs
- **THEN** dossiq SHALL hold a granted parking permit for Henk Bakker with its KCC phone contact, a licence plate change for Henk Bakker with Linda Bakker as Gemachtigde, a report by Fatima El-Amrani with a planned desk appointment, a canopy permit for Slagerij Van der Berg filed under its KVK number, and a handled Woo request of CloudGemeente B.V.


### Requirement: The cast employees get dossiq's groups (REQ-ZES-002)

The fragment SHALL add these memberships: Daan, Esra, Thomas and Marleen to `dossiq-medewerkers`; Thomas to `behandelaars` and `dossiq-sensitive`; Marleen to `dossiq-coordinators`; Daan to `kcc`; Noor to `procest-admin`. It SHALL NOT add anyone to Nextcloud's `admin` group.

#### Scenario: The Woo coordinator reads Woo requests and sensitive fields
- **GIVEN** the set is installed
- **WHEN** Thomas Kuiper signs in
- **THEN** he SHALL be a member of `dossiq-medewerkers`, `behandelaars` and `dossiq-sensitive`, and not of `admin`


### Requirement: The published Woo request shows its decision and its publication (REQ-ZES-003)

The handled Woo request SHALL be at its final status with result Deels openbaar gemaakt, `wooPublicationStatus: published` and a `wooWithheldNote`. Its Woo decision SHALL carry a `wooSummary` and a `wooPublication` whose `publicationId` is the opencatalogi publication "Woo-besluit over de aanbesteding van het zaaksysteem", found by a lookup on its title in the `publication` register.

#### Scenario: The decision names the publication opencatalogi wrote earlier in the set
- **GIVEN** opencatalogi's fragment of the set declares that publication
- **WHEN** the set is checked or installed
- **THEN** the decision's `wooPublication.publicationId` SHALL be that publication's id

@e2e exclude Cross-app ordering is the loader's (REQ-EXS-001, REQ-EXS-004 in openregister#4603); checked statically by resolving the lookup against opencatalogi's fragment.

### Requirement: The set makes dossiq ready to run its background jobs (REQ-ZES-004)

The fragment SHALL declare the service account `dossiq-background` in group `dossiq-background-service`, and SHALL set dossiq's app config `background_service_account` to that account through `{{account:background.uid}}`. It SHALL set `woo_publication_catalog_slug` to `zuiddrecht`. After its objects, it SHALL link the granted parking permit and the handled Woo request to their results through changes on those cases.

#### Scenario: Background jobs have an account after install
@e2e exclude covered in part by tests/Unit/Settings/ZuiddrechtBackgroundAccountTest.php::testTheConfiguredAccountIsTheSetsBackgroundAccount and ::testAFinishedCasePointsAtItsResult (phpunit): the set points `background_service_account` at its declared account `dossiq-background`, that account is in `dossiq-background-service`, and a change links each of the two finished cases to the result the set holds for it. Not tested: that the installer creates the account enabled, which is openregister's example-set installer
- **GIVEN** a fresh instance
- **WHEN** the set is installed
- **THEN** `dossiq background_service_account` SHALL name an enabled account in `dossiq-background-service`, and both finished cases SHALL point at their result


### Requirement: The kvk set pauses the terms of cases waiting on the entrepreneur

The kvk example set SHALL declare, for each case that waits on the entrepreneur (HR-2026-0405, 0410, 0393, 0392 and
0391), exactly one statutory `deadlineInstance` in status `paused`, starting with the case and ending at the case's
start date plus its case type's processing period.

#### Scenario: the team lead counts the stopped clocks
@e2e exclude covered by tests/Unit/Settings/KvkTeamLeadReadsAppealsTest.php::testTheTeamLeadCountsFiveStoppedClocks (phpunit)
- **GIVEN** the kvk set is installed
- **WHEN** Ruud's team page counts `deadlineInstance` objects with status `paused`
- **THEN** the figure "wacht op ondernemer" reads 5

### Requirement: Team registratie handles the kvk set's appeals

The `kvk` example set SHALL append team registratie's group to `handling.teams` of the beroep case type, so the team
and its lead read the open appeals of its sub-team Juridische zaken, and removing the set SHALL take it off again.

#### Scenario: The team lead counts the appeals in his team's open cases
@e2e exclude covered by tests/Unit/Settings/KvkTeamLeadReadsAppealsTest.php::testTheWerkvoorraadHoldsFortyTwoOpenCasesWithBothAppeals and ::testEveryOpenCaseIsHandledByTeamRegistratie (phpunit)
- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens the werkvoorraad of team registratie
- THEN it holds 42 open cases, BR-2026-0031 and BR-2026-0034 among them

#### Scenario: Every open kvk case is handled by team registratie
@e2e exclude covered by tests/Unit/Settings/KvkTeamLeadReadsAppealsTest.php::testEveryOpenCaseIsHandledByTeamRegistratie (phpunit)
- GIVEN the `kvk` example set and the case type packages it needs
- WHEN the case type of every open case is looked up
- THEN its handling teams, after the set's changes, include team registratie

### Requirement: HR-2026-0401 is Sanne Verhoeven's third case by deadline

The `kvk` example set SHALL choose the start dates of HR-2026-0401 and HR-2026-0393 so that, by computed deadline,
Sanne Verhoeven's open cases read HR-2026-0412, HR-2026-0380, HR-2026-0401, HR-2026-0393, and HR-2026-0401 falls due
after today + 7.

#### Scenario: Sanne's third case is the Groenwerk deregistration
- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven's open cases are sorted by deadline
- THEN the first four are HR-2026-0412, HR-2026-0380, HR-2026-0401 and HR-2026-0393
- AND her deadlines this week are two

### Requirement: The kvk set's waiting cases say they wait on the applicant

The `kvk` example set SHALL give each case that waits on the entrepreneur (HR-2026-0405, HR-2026-0410, HR-2026-0393,
HR-2026-0392, HR-2026-0391) `pauseWaitingOn` "applicant" and a `waitingSince` equal to the moment it entered its
waiting status, and SHALL give each of their paused statutory terms `pauseWaitingOn` "applicant".

#### Scenario: The team lead is offered a reminder on the paused UBO filing
- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens his start page with "Termijnen in gevaar"
- THEN the row of HR-2026-0410 offers "Rappel sturen"

#### Scenario: Only the waiting cases wait on the applicant
@e2e exclude covered by tests/Unit/Settings/KvkWaitingTermsPausedTest.php::testEachWaitingCaseWaitsOnTheApplicant (phpunit)
- GIVEN the `kvk` example set
- WHEN the cases with a filled `pauseWaitingOn` are listed
- THEN they are exactly HR-2026-0405, HR-2026-0410, HR-2026-0393, HR-2026-0392 and HR-2026-0391

### Requirement: Two of the kvk team's deadlines this week are already past

The `kvk` example set SHALL date its cases so that, of the open cases with a deadline up to today + 7, exactly two
are past their deadline: HR-2026-0349 (Lotte de Graaf) and HR-2026-0410 (Iris Brouwer, waiting on the entrepreneur
for 12 days), and the number of such cases stays six.

#### Scenario: The team lead sees two cases over time
- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens his team page
- THEN six of the team's open cases fall due up to today + 7, two of them before today
- AND Iris Brouwer's bar reads one case over time of her six

#### Scenario: The paused UBO-opgave has waited twelve days
@e2e exclude covered by tests/Unit/Settings/KvkTeamLeadReadsAppealsTest.php::testThePausedUboOpgaveHasWaitedTwelveDays (phpunit)
- GIVEN the `kvk` example set is installed
- WHEN HR-2026-0410 is opened
- THEN it has waited on the entrepreneur since twelve days ago and its paused term ended two days ago
