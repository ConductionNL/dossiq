# first-time-setup Specification

## Purpose
Give dossiq a first-time setup flow that (a) is rendered by the abstract `CnSetupWizard`, (b) gates the app until the OpenRegister register/schemas are initialised, and (c) lets an admin seed bezwaar/beroep (and the other repair seeds) from the UI — which is impossible today because OpenRegister enforces RBAC on `saveObject` and the browser request runs without create rights. Seeding therefore MUST run server-side with system privileges.

## Requirements

### Requirement: REQ-SETUP-PRO-001 — dossiq Declares Its Setup Steps In The Manifest

dossiq SHALL declare a `setup` block in `src/manifest.json` whose steps follow board DqSetup's stepper, in its order: Welkom (`welcome`), Voorbeeldgegevens (`demo-data`, with `load-demo-data` behind it), Organisatie (`organisation-details`), Huisstijl (`house-style`), Zaaktypen (`case-types`) and Klaar (`done`, the summary board DqSetupDone draws), and SHALL set `completionConfigKey` to `setup_completed_version`. The stepper SHALL read "Dossiq instellen, stap <n> van 6".

dossiq SHALL NOT declare a `seed` step. The requirement used to mandate one, and the step was retired while the bezwaar/beroep seed data was parked and every click answered 422. The `seed` ACTION stays and installs the on-request `bezwaar-beroep` package (case-types REQ-CT-50); offering it in the wizard again is a product choice that has not been made.

The declared step list and the reported step list SHALL agree in both directions. A step the manifest renders but the status never reports is a step the wizard cannot gate on; a step the status reports but no manifest renders is one the wizard can never prompt for.

#### Scenario: Required register-check gates the app

- **GIVEN** dossiq is enabled but its OpenRegister `register` / `case_type_schema` are not configured
- **WHEN** an admin opens the app
- **THEN** the abstract `CnSetupWizard` SHALL gate the shell on the `register-check` step
- **AND** the app's normal navigation SHALL NOT be reachable until `register-check` reports done

#### Scenario: Optional seed does not gate

@e2e exclude The `seed` step was RETIRED, so this scenario's second clause is false against the product and no test can make it true. Its payload is parked: the bezwaar/beroep case types live under `_caseTypes_disabled` in `lib/Settings/bezwaar_seed_data.json`, so the seeder returned success with every counter at zero, which made the affordance one-shot and silently useless. Reporting that honestly instead left a step whose every click was a 422, so the step went and the action stayed for an operator who un-parks the data. The rewrite this exclusion was waiting on has now landed: REQ-SETUP-PRO-001 above states the retirement, and "No step is offered that the wizard cannot fulfil" below describes the wizard that ships, which is where `tests/e2e/case-type-edit-and-setup.spec.ts` "the wizard offers no step the seed action cannot fulfil" is now cited. THIS scenario stays excluded, because its own second clause is still about an offered `seed` step and rewording it to mean some other optional step would quietly change what it requires.

- **GIVEN** the register is initialised but no bezwaar/beroep data is seeded
- **WHEN** an admin opens the app
- **THEN** the app SHALL be usable, its shell reachable behind the wizard
- **AND** the outstanding optional step SHALL be offered (auto-opened once, dismissible) and re-runnable from the admin page

#### Scenario: No step is offered that the wizard cannot fulfil
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testTheRetiredSeedStepIsNotReported, ::testEveryActionableManifestStepIsReported, ::testARecordedSeedDoesNotResurrectTheStep, ::testASeedThatInstalledThePackageRecordsTheStepAsDone, ::testASeedOfAnAlreadyInstalledPackageStillRecordsTheStepAsDone and ::testARefusedOrFailedSeedReportsTheInstallersOwnMessage (phpunit)


- **GIVEN** the manifest declares no `seed` step
- **WHEN** the wizard reads `GET /apps/dossiq/api/setup/status`
- **THEN** the payload SHALL NOT report a `seed` step, so the wizard cannot prompt for one
- **AND** it SHALL still report the steps the manifest does declare, `case-types` among them
- **AND** `POST /apps/dossiq/api/setup/action/seed` SHALL answer success when the package installed or was already current, and 422 with `success: false` when the installer refused it, never a success-shaped zero
- **AND** neither answer SHALL add the step back to the payload

### Requirement: REQ-SETUP-PRO-002 — Seeding Runs Server-Side With System Privileges

dossiq SHALL expose `POST /apps/dossiq/api/setup/action/{actionId}` (admin-only, CSRF-protected) whose `seed` action installs the on-request case definition package `bezwaar-beroep` through the package installer **server-side**, in the admin's request, so OpenRegister `saveObject` succeeds regardless of what the browser could write. The wizard SHALL NOT write OpenRegister objects directly from the browser.

#### Scenario: Wizard seed action succeeds where a browser write would be denied
@e2e exclude covered in part by tests/Unit/Controller/SetupControllerStatusTest.php::testASeedThatInstalledThePackageRecordsTheStepAsDone and ::testASeedOfAnAlreadyInstalledPackageStillRecordsTheStepAsDone (phpunit): the action asks the installer for exactly the bezwaar-beroep package and answers success for an installed or current package; that the installer writes the case types, status types, role types and flows, and that the write is permitted, is PackageInstaller's and a live instance's behaviour and is not run here



- **GIVEN** an admin and bezwaar/beroep not yet installed
- **WHEN** the client POSTs `setup/action/seed`
- **THEN** the server SHALL create the Bezwaar and Beroep case types, their status types, role types and flows
- **AND** the call SHALL NOT fail with *"User 'Anonymous' does not have permission to 'create'"*
- **AND** the action SHALL be idempotent (re-running reports the package as current and writes nothing)

#### Scenario: occ command remains a CLI fallback

@e2e exclude a command line, not a screen; the packages workflow runs `occ dossiq:package:install --all` on a clean instance and reads the rows back with Newman

- **GIVEN** the same package installer
- **WHEN** an operator runs `occ dossiq:package:install bezwaar-beroep`
- **THEN** the install SHALL produce the identical result as the `seed` action

### Requirement: REQ-SETUP-PRO-003 — Setup Status Is Reported For The Wizard

dossiq SHALL expose `GET /apps/dossiq/api/setup/status` returning `{ version, completed, datasets, steps: { <id>: { done } } }`, where `register-check.done` reflects OpenRegister enabled AND `register` + `case_type_schema` configured. There SHALL be no `seed` key: the wizard no longer declares that step, and the payload is its step contract.

#### Scenario: Status drives gating and completion

- **GIVEN** the wizard queries setup status
- **WHEN** `register-check.done` is false
- **THEN** `completed` SHALL be false and the wizard SHALL gate on `register-check`
- **AND** once all required steps report done, dossiq SHALL write `setup_completed_version` to app config and the wizard SHALL stop gating

### Requirement: The first run names the minimum an instance needs (REQ-SETUP-010)

dossiq SHALL declare the minimum configuration an instance needs before it
can take a case: an organisation, a selected mail account, at least one
published case type, at least one role with a holder, and a working
calendar. Each item SHALL be read live at request time and SHALL NOT be a
stored completion flag. An item whose read fails SHALL report not done and
SHALL name the failure. Only `register-check` SHALL gate the app; no
readiness item SHALL block it.

#### Scenario: an administrator sees what is still missing
@e2e tests/e2e/first-run-and-the-tour.spec.ts

- **GIVEN** an instance with a register but no published case type
- **WHEN** an administrator opens the first run screen
- **THEN** the case type item SHALL read not done
- **AND** the organisation item SHALL read done

#### Scenario: a readiness item re-reads itself
@e2e exclude covered by tests/Unit/Controller/SetupControllerReadinessTest.php::testSatisfyingAnItemMakesItReadDoneOnTheNextRead (phpunit)
@e2e tests/e2e/first-run-and-the-tour.spec.ts

- **GIVEN** a readiness item reading not done
- **WHEN** the administrator satisfies it and returns
- **THEN** it SHALL read done without the page being reinstalled

#### Scenario: an unconfigured instance is still usable

- **GIVEN** an instance where four of the five items read not done
- **WHEN** an administrator opens the app
- **THEN** the navigation SHALL be reachable
- **AND** only `register-check` SHALL gate it

#### Scenario: an item whose read throws is not done
@e2e exclude covered by tests/Unit/Controller/SetupControllerReadinessTest.php::testAnItemWhoseReadThrowsIsNotDoneAndNamesTheFailure (phpunit)

- **GIVEN** a readiness item whose read raises
- **WHEN** the status is read
- **THEN** the item SHALL report not done
- **AND** it SHALL name the failure

#### Scenario: the boot status carries only what the wizard reads
@e2e tests/e2e/first-run-and-the-tour.spec.ts

- **GIVEN** an administrator opening any dossiq page
- **WHEN** the shell reads `GET /api/setup/status` without `include`
- **THEN** `readiness` SHALL hold only the items the setup wizard's rows name (`readinessItem`)
- **AND** the status SHALL carry no `tourSteps`
- **AND** with `include=firstRun`, as the first run screen asks, it SHALL carry every declared item and `tourSteps`

### Requirement: Every readiness item names the screen that satisfies it (REQ-SETUP-011)

Each readiness item SHALL name the screen an administrator goes to in order
to satisfy it. The declared item list and the reported item list SHALL
agree in both directions: no item SHALL be rendered that the status does
not report, and no item SHALL be reported that no screen can satisfy.

#### Scenario: an item leads somewhere
@e2e tests/e2e/first-run-and-the-tour.spec.ts

- **GIVEN** the mail account item reading not done
- **WHEN** an administrator follows it
- **THEN** they SHALL land on the mail settings screen

#### Scenario: the two lists agree
@e2e exclude covered by tests/Unit/Controller/SetupDeclaredMatchesReportedTest.php::testTheTwoListsAgree (phpunit)

- **GIVEN** the declared readiness items and the reported ones
- **WHEN** they are compared
- **THEN** every declared item SHALL be reported
- **AND** every reported item SHALL be declared

### Requirement: The tour is per surface and per person (REQ-SETUP-012)

Tour completion SHALL be recorded per person and per surface, not once for
the whole app. A person who has finished every existing surface SHALL be
offered the step for a surface added later. A tour step naming a surface
that no longer exists SHALL be reported as broken beside the readiness
items and SHALL NOT be silently skipped.

#### Scenario: a handler who joined later is still taught
@e2e tests/e2e/first-run-and-the-tour.spec.ts

- **GIVEN** an instance whose administrator finished the tour
- **WHEN** a new handler opens the app for the first time
- **THEN** they SHALL be offered the tour

#### Scenario: a new surface is offered to someone who finished the rest
@e2e tests/e2e/first-run-and-the-tour.spec.ts

- **GIVEN** a person who completed every tour step
- **WHEN** a surface with its own step is added
- **THEN** that step SHALL be offered to them
- **AND** the finished steps SHALL NOT be offered again

#### Scenario: a step that lost its surface is reported
@e2e exclude covered by tests/Unit/Service/WalkthroughCompletionTest.php::testAStepThatLostItsSurfaceIsCaughtAndNamed (phpunit)

- **GIVEN** a tour step naming a page that no longer exists
- **WHEN** the first run status is read
- **THEN** the step SHALL be reported as broken
- **AND** it SHALL name the missing surface

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testTheCardPostsItsDatasetAndTheLoadRecordsTheChoice and ::testAFailedCardLoadStoresNothing (phpunit)

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds

#### Scenario: An unknown dataset is refused
@e2e exclude covered by tests/Unit/Controller/Support/DatasetLoadTest.php::testAnUnknownDatasetIsRefusedAndNothingIsRecorded (phpunit)

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A call without a body keeps working
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testALoadWithoutABodyLoadsTheStoredDataset (phpunit)

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A failed load leaves the step open
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testAFailedCardLoadStoresNothing (phpunit)

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testEveryActionableManifestStepIsReported and tests/Unit/Controller/SetupControllerStatusTest.php::testTheRetiredSeedStepIsNotReported (phpunit)

- GIVEN the Dossiq manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

### Requirement: Provisioning runs from the admin settings page

Provisioning, repair and register-import actions MUST NOT be wizard steps. The admin settings page MUST offer the register import. In Dossiq that is the existing Re-import configuration button, which runs the same forced import as `init-register`. The `init-register` setup action MUST keep working for runbooks and scripts.

#### Scenario: The administrator repairs the register from the admin page

- GIVEN an administrator on the Dossiq admin settings page
- WHEN they press Re-import configuration
- THEN the page posts to `/api/settings/load`
- AND the register and schemas are imported with `force: true`
- AND the result message is shown on the page

#### Scenario: The wizard no longer asks
@e2e exclude covered by tests/Unit/Architecture/RetiredNavEntriesStayGoneTest.php::testTheRegisterCheckStepIsGone (phpunit)

- GIVEN the Dossiq manifest
- WHEN the setup steps are read
- THEN none of `register-check` is a step

### Requirement: A closed setup wizard stays closed in every browser

The manifest SHALL declare `setup.dismissAction: "dismiss-setup"`. The
`dismiss-setup` setup action SHALL be admin-only and SHALL store the current
setup version under the app-config key `setup_dismissed_version`. It SHALL NOT
write any other key, so a demo-data choice or a dwangsom secret the
administrator set stays as it was. `GET /api/setup/status` SHALL report
`dismissed` as that stored version (an integer) once it is set, and SHALL leave
`dismissed` out before that.

#### Scenario: Closing the wizard records the setup version
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testClosingTheWizardRecordsOnlyTheSetupVersion (phpunit)

- **GIVEN** an administrator on an instance with the demo-data step open
- **WHEN** CnAppRoot posts `dismiss-setup` with `{ "finished": false }`
- **THEN** the action SHALL answer `success: true`
- **AND** `setup_dismissed_version` SHALL hold the setup version
- **AND** no other app-config key SHALL be written

#### Scenario: A real choice survives the close
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testARealChoiceSurvivesTheClose (phpunit)

- **GIVEN** an administrator who picked the dataset "demo" earlier
- **WHEN** the wizard is closed
- **THEN** `demo_dataset` SHALL still read "demo"

#### Scenario: Another browser does not reopen the wizard

@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testStatusReportsTheClosedVersion and ::testNoCloseNoDismissedKey (phpunit)

- **GIVEN** `setup_dismissed_version` holds 1 and the manifest `setup.version` is 1
- **WHEN** the status is read
- **THEN** it SHALL carry `dismissed: 1`
- **AND** CnAppRoot SHALL keep the wizard closed in a browser with empty storage

#### Scenario: No close, no dismissed key
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testNoCloseNoDismissedKey (phpunit)

- **GIVEN** an instance where nobody closed the wizard
- **WHEN** the status is read
- **THEN** it SHALL carry no `dismissed` key

### Requirement: The wizard opens with a welcome, then the example data

The setup wizard SHALL offer, in this order: Welcome, Example data, Organisation, House style, Case types, and Done (ADR-111 rule 4: say what the app is, then offer the data that shows it working). It SHALL NOT ask for the dwangsom callback secret: that procedure-specific setting is set under admin settings > Financial integration. `GET /api/setup/status` SHALL report each of them, the welcome always as done.

#### Scenario: The status names the wizard's steps
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testTheStatusNamesTheWizardsSteps and ::testTheDwangsomSecretIsNotAWizardStep (phpunit)

- **WHEN** an administrator's wizard asks for the setup status
- **THEN** `steps` holds `welcome`, `demo-data`, `organisation-details`, `house-style`, `case-types` and `done`
- **AND** it holds no `dwangsom-secret`

### Requirement: The organisation's name and logo live on the organisation

The Organisation step SHALL write the name and logo address onto the active OpenRegister Organisation and SHALL NOT store them in dossiq's app config. A blank field SHALL keep the current value. A value that cannot be written SHALL be reported, not dropped.

#### Scenario: A name is saved onto the organisation
@e2e exclude covered by tests/Unit/Service/Setup/ActiveOrganisationProfileTest.php::testABlankFieldKeepsTheCurrentValue and tests/Unit/Controller/SetupControllerStatusTest.php::testOrganisationFieldsAreWrittenToTheOrganisation (phpunit)

- **GIVEN** the active organisation is called "Default Organisation"
- **WHEN** the administrator enters "Gemeente Waterland" and leaves the logo blank
- **THEN** the organisation is called "Gemeente Waterland" and keeps its logo
- **AND** no app-config value is written

### Requirement: The house style is handed to Thematiq

The House style step SHALL require the Thematiq app. The stepper SHALL keep Huisstijl as step 4 of 6 either way, as board DqSetup draws it. Where Thematiq is not installed, the wizard SHALL pass over the step, and the Klaar summary (board DqSetupDone) SHALL list Huisstijl as "Overgeslagen: de huisstijl regel je in Thematiq, niet hier", naming Thematiq as the screen that sets it.

#### Scenario: Without Thematiq the step is skipped

- **GIVEN** Thematiq is not installed
- **WHEN** the administrator opens the wizard
- **THEN** the stepper still shows Huisstijl, the wizard passes over it, and the summary reads "Overgeslagen: de huisstijl regel je in Thematiq, niet hier"

### Requirement: The case types step installs on-request packages

The Case types step SHALL offer a "None for now" card and one card per valid on-request case definition package. A card's Load button SHALL install that package and record the choice; a refused install SHALL store nothing. A package the step does not offer SHALL be refused before the installer runs.

#### Scenario: A card installs its package
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testACaseTypeCardInstallsItsPackage (phpunit)

- **WHEN** the administrator presses Load on the Subsidie card
- **THEN** the subsidie package is installed and the step is done

### Requirement: Example data loads on Next

The Example data step SHALL offer "Load example data" first and "Start empty" second. Nothing SHALL load until the administrator presses Next: the pick is posted with `POST /api/setup/config`, which imports the example set or records the decline. A failed import SHALL answer 422 and leave the step open.

#### Scenario: Next loads the picked set
@e2e exclude covered by tests/Unit/Controller/SetupControllerStatusTest.php::testAKnownDatasetIsStoredAlongsideTheOtherFields and ::testAFailedLoadOnNextKeepsTheWizardOnTheStep (phpunit): Next on the picked set loads it and records the decision as installed, and a failed load answers 422 and records nothing, so the wizard stays on the step; the first fails when the load stops recording the decision. Which data the set holds is covered by the example-data scenarios

- **WHEN** the administrator keeps "Load example data" and presses Next
- **THEN** the example set is imported and the step is done

### Requirement: Example data fills the work pages

The example data the setup wizard loads SHALL include curated, fictional work for the user who loads it: assigned cases with deadlines relative to the day of loading, a Woo request with assessed documents and refusal grounds, and data subject requests. Load-time tokens (`@me`, `@myGroup`, `@today±Nd`, `@now±Nd`) SHALL be filled in before the import. `@myGroup` is the loader's first group other than `admin`, by id. With nobody signed in, or with no such group, the property SHALL be left out.

#### Scenario: Loading the example data assigns work to the loader

- **GIVEN** a fresh install
- **WHEN** pieter loads the example data on 19 October
- **THEN** four Woo requests are assigned to pieter, one with a deadline of 21 October
- **AND** the Marktplein request holds two partly public documents with refusal grounds

### Requirement: The setup status reads each package's installed version once

Within one request, the installed version of a shipped package SHALL be read from the ledger at most once, however many callers ask for it, and a ledger write in that request SHALL make the next ask read it again.

#### Scenario: The setup status asks twice
@e2e exclude covered by tests/Unit/Service/Starter/ShippedPackageRecordTest.php::testTheInstalledVersionIsReadOnceAndAWriteReadsAgain and tests/Unit/Service/Starter/ShippedPackageRecordTest.php::testOneLedgerReadAnswersEverySet (phpunit)
- **GIVEN** an instance with 13 shipped packages
- **WHEN** `GET /api/setup/status` builds the case-type options and decides the case-types step
- **THEN** the ledger SHALL be read once per package, not twice

#### Scenario: An install in the same request
- **GIVEN** a package's installed version was read
- **WHEN** an install in the same request writes the ledger
- **THEN** the next read SHALL return the new version

@e2e exclude Asserted in tests/Unit/Service/Starter/ShippedPackageRecordTest.php; the request timing was measured on the sandbox reference stack.

### Requirement: The setup status remembers the installed set versions across requests

The installed version of every shipped set, once read completely from the ledger, SHALL be answered from a cache on the next requests of the same reader for at most 5 minutes, and every ledger write dossiq makes SHALL make the next request read the ledger again, on every server of the instance.

#### Scenario: The next page load
@e2e exclude covered by tests/Unit/Service/Starter/ShippedPackageRecordTest.php::testAKeptReadAnswersTheNextRequest (phpunit)
- **GIVEN** a request read the installed version of every set from the ledger
- **WHEN** the same user's next page load asks `GET /api/setup/status`
- **THEN** the installed versions SHALL be answered without reading the ledger

#### Scenario: An install in between
@e2e exclude covered by tests/Unit/Service/Starter/ShippedPackageRecordTest.php::testAWriteIsSeenByTheNextRequest (phpunit)
- **GIVEN** the installed versions are kept
- **WHEN** a package install writes the ledger
- **THEN** the next request SHALL read the ledger again and return the new version

#### Scenario: A read during an install
- **GIVEN** a request is reading the whole ledger
- **WHEN** an install writes the ledger before that read is kept
- **THEN** the next request SHALL NOT be answered from that read

@e2e exclude Asserted in tests/Unit/Service/Starter/ShippedPackageRecordTest.php; the request timing is measured on the sandbox reference stack.

### Requirement: A user's page does not ask for the admin-only setup status

The SPA page SHALL preload `setup_status` as `{forbidden: true}` for a signed-in user who may not read the setup status, so the shell settles without calling `GET /api/setup/status`. The users who may read it are the ones the endpoint admits: an administrator, and a member of a group Nextcloud delegated Dossiq's admin settings to. Their page SHALL NOT carry that preload.

#### Scenario: A user opens Dossiq
@e2e exclude covered by tests/Unit/Listener/SetupStatusInitialStateListenerTest.php::testAUsersPagePreloadsForbidden (phpunit)
- **GIVEN** sanne is signed in and is not an administrator
- **WHEN** she opens any Dossiq page
- **THEN** the page's initial state holds `setup_status` = `{forbidden: true}`
- **AND** the shell does not request `/apps/dossiq/api/setup/status`

#### Scenario: An administrator opens Dossiq
@e2e exclude covered by tests/Unit/Listener/SetupStatusInitialStateListenerTest.php::testAnAdminsPagePreloadsNothing (phpunit)
- **GIVEN** admin is signed in and is an administrator
- **WHEN** they open any Dossiq page
- **THEN** the page carries no `setup_status` initial state
- **AND** the shell reads the live setup status as before

#### Scenario: A delegated administrator opens Dossiq
@e2e exclude covered by tests/Unit/Listener/SetupStatusInitialStateListenerTest.php::testADelegatedAdminsPagePreloadsNothing (phpunit)
- **GIVEN** pieter is signed in, is not an administrator, and is in a group delegated Dossiq's admin settings
- **WHEN** they open any Dossiq page
- **THEN** the page carries no `setup_status` initial state
- **AND** the shell reads the live setup status, so the setup wizard can show for them
