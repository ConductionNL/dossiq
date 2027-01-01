# notification-labels Specification

## Purpose
What a user reads where dossiq names itself outside its own pages: a readable label for every notification rule in the notification settings, the installed version in the settings footer, and a title on every step of the getting-started tour.

## Requirements

### Requirement: Every dossiq notification rule has a label

dossiq SHALL pass CnAppRoot a label for every rule it declares under
`x-openregister-notifications`, keyed `<schema slug>.<rule key>`, with an
English and a Dutch entry.

#### Scenario: The person opens their notification settings
@e2e exclude covered by tests/vitest/notificationLabels.spec.js::reads the assignment switch in Dutch as a sentence, not as its key and tests/vitest/notificationLabels.spec.js::has a Dutch entry for every label (vitest)

- **GIVEN** the rule `case/caseAssigned`
- **WHEN** a Dutch-speaking person opens the notification pane
- **THEN** the switch reads "Een zaak wordt aan mij toegewezen", not "caseAssigned"

### Requirement: The settings footer shows the installed version

The dossiq page SHALL provide the installed version as the `version` initial
state, and the bundle SHALL read `appVersion` from it in the browser through
the library's `appVersionDefine()`. A build against a library without that
helper SHALL fail.

#### Scenario: A release installed over an older build
@e2e exclude covered by tests/Unit/Controller/DashboardControllerInstalledVersionTest.php::testTheVersionFollowsTheInstall (phpunit: the page hands over the installed version) and tests/vitest/appVersion.spec.js::reads the installed version in the browser when the library can (vitest: the bundle reads that state instead of a build-time literal)

- **GIVEN** dossiq 0.4.48-beta installed from a bundle built while info.xml said 0.4.47-unstable
- **WHEN** the person opens the settings modal
- **THEN** the footer reads "dossiq 0.4.48-beta…"

#### Scenario: A build against a library without the helper

@e2e exclude covered by tests/vitest/appVersion.spec.js ('stops the build on a library without the helper, which is the control') (vitest)

- **GIVEN** an installed @conduction/nextcloud-vue whose `webpack` entry has no `appVersionDefine()`
- **WHEN** webpack loads its config
- **THEN** the build stops with an error that names the missing helper, and no bundle with a build-time version is written

### Requirement: Every tour step has a title

Every step of every tour in the manifest SHALL have a title with an English
and a Dutch entry.

#### Scenario: Step 3 of the getting-started tour
@e2e exclude covered in part by tests/vitest/walkthroughStepTitles.spec.js::names step 3 of the getting-started tour "All cases", and reads "Alle zaken" in Dutch (vitest): the step's title and its Dutch entry; the popover and the screen reader sentence "Stap 3 van 6" are not drawn in a browser, and the tour now has 7 steps, so the spec's "6" no longer matches the manifest

- **GIVEN** the getting-started tour at step 3
- **WHEN** the popover opens
- **THEN** it shows the title "Alle zaken" (en "All cases") and a screen reader hears "Stap 3 van 6: Alle zaken", as board DqTour draws "Stap 3 van 6"
