# getting-started-tour Specification

## Purpose
The getting-started tour walks a new user through dossiq's menu. This capability keeps every tour step pointing at something the user can actually see and click, by the name the menu gives it.

## Requirements

### Requirement: A tour task names the menu label its target carries

Every step of the `dossiq:getting-started` tour that targets a navigation item
and has a task SHALL name that item by the label it carries in the menu, in
both the simple and the full structure. When the item sits in the Advanced
foldout, the task SHALL say to open Advanced first.

#### Scenario: The cases step in the simple structure

- **GIVEN** the simple menu structure, where "Cases" is a caption and the item is "All cases"
- **WHEN** the tour reaches the cases step
- **THEN** the task reads "Klik op Alle zaken in het menu" (en "Click All cases in the menu"), as board DqTour draws it

#### Scenario: The case types step names the menu label
@e2e exclude a text property of the tour declaration; covered by tests/vitest/advancedHoldsCatalogueFolders.spec.js ('opens Advanced, then Case types') (vitest)

- **GIVEN** either menu structure, with Case types in the Advanced foldout
- **WHEN** the tour reaches the case types step
- **THEN** the task reads "Open Geavanceerd, daarna Zaaktypen" (en "Open Advanced, then Case types")

#### Scenario: A renamed menu item

- **GIVEN** a menu item whose label changes
- **WHEN** a tour task still names the old label
- **THEN** `tests/vitest/tourMenuLabels.spec.js` fails

### Requirement: The tour says only what the page shows

A step of the `dossiq:getting-started` tour SHALL NOT state a count the
instance does not hold, SHALL name a page the way the page names itself, and
SHALL describe the list it points at as that list describes itself.

#### Scenario: The case types step names no count
@e2e exclude a text property of the tour declaration; covered by tests/vitest/tourTellsTheTruth.spec.js ('states no count of case types in the case types step') (vitest)
- **WHEN** the tour reaches the case types step
- **THEN** its text names no number of case types

#### Scenario: The last step
@e2e exclude covered by tests/vitest/tourTellsTheTruth.spec.js::names the dashboard the same way in the last step title and text (vitest)
- **WHEN** the tour reaches its last step
- **THEN** title and text both say dashboard, the label of the Dashboard menu item

#### Scenario: The cases step
- **GIVEN** the cases list says it shows the open cases in your teams
- **WHEN** the tour reaches the cases step
- **THEN** its text says open cases in your teams, and not every case, open and closed

### Requirement: The tour has the six steps of board DqTour

The `dossiq:getting-started` tour SHALL have six steps in this order: Welkom bij
Dossiq, Dashboard, Alle zaken, Taken, Zaaktypen and Dashboard. Steps 2 to 6 SHALL
be tasks that name a menu item and move on only when the person opens it; they
SHALL offer no Next button. Before the last step the tour SHALL have one optional
stop, Flows, that names the Flows menu item under Advanced, moves on when the person
opens it, and offers a Next button, because the administrator may hide Flows from a
person.

#### Scenario: Step 3 of the tour
- **GIVEN** the tour at step 3
- **WHEN** the popover opens
- **THEN** its title is "Alle zaken", its text "Open Alle zaken: de open zaken in uw teams, op termijn gesorteerd." and its task "Klik op Alle zaken in het menu"

#### Scenario: The person is on the dashboard at step 2
- **GIVEN** the tour starts on the dashboard
- **WHEN** the person clicks Dashboard in the menu at step 2
- **THEN** the tour moves to step 3, although the page does not change

#### Scenario: A person who cannot see Flows
- **GIVEN** the tour at the Flows stop
- **WHEN** the person has no Flows item in the menu
- **THEN** the stop offers Next, and Next goes on to the last step

### Requirement: The getting-started tour MUST start only from the dashboard

The getting-started tour SHALL auto-start only on the Dashboard route. A user whose first visit is a deep link SHALL see the page they opened, and SHALL get the tour when they first open the dashboard.

#### Scenario: First visit through a link to a Woo request

- **GIVEN** a staff user who never saw the tour
- **WHEN** they open a link to a Woo request
- **THEN** the case page shows without the welcome card
- **AND** when they open the dashboard the tour starts at "Welkom bij Dossiq" (en "Welcome to Dossiq")

### Requirement: The Zuiddrecht staff MUST have seen the getting-started tour

The Zuiddrecht example-set fragment SHALL mark the getting-started tour as seen for every staff member it gives work to, by writing the per-user value `pref_` plus the manifest's `walkthrough.completionConfigKey` with the manifest's `version`, so a demo opens on the work and not on the tour.

#### Scenario: A demo employee opens dossiq

- **GIVEN** the Zuiddrecht example set is installed
- **WHEN** Esra Demir opens dossiq for the first time
- **THEN** her `pref_walkthrough_completed_version` holds the manifest version
- **AND** the getting-started tour does not start
