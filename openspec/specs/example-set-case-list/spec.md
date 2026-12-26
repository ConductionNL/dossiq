# example-set-case-list Specification

## Purpose
What dossiq does for example set case list. The requirements were first written by the change `frankendesk-cases-segments` (archived 2026-12-02 under `openspec/changes/archive/2026-12-02-frankendesk-cases-segments/`) and cover: La Frankendesk's My cases switches between mine, my team's and all cases. The change `frankendesk-case-list-tabs` (archived 2026-12-02 under `openspec/changes/archive/2026-12-02-frankendesk-case-list-tabs/`) added that its state tabs draw as underlined tabs. The change `frankendesk-my-cases-list` (archived 2026-12-26 under `openspec/changes/archive/2026-12-26-frankendesk-my-cases-list/`) added that an example set can open My cases on a configured case list view.

## Requirements

### Requirement: La Frankendesk's My cases switches between mine, my team's and all cases

The frankendesk example set's My cases view MUST declare a segment switch Mijn zaken, Team werkplekken, Alles, with
Mijn zaken pressed by default, narrowing together with the state tabs.

#### Scenario: Inês widens to her team

- GIVEN the frankendesk set is installed and Inês opens My cases
- THEN Mijn zaken is pressed and the list holds her open cases
- WHEN she presses Team werkplekken
- THEN the list holds the open cases of her team and the Open tab stays active

### Requirement: My cases draws its state tabs as underlined tabs

The La Frankendesk My cases view MUST draw its state quick filters as underlined tabs with their counts, on a row of
their own above the segment switch.

#### Scenario: Inês opens My cases

- GIVEN the La Frankendesk example set is installed
- WHEN Inês opens My cases
- THEN Open, Wacht op organisatie, Afgerond and Alles draw as tabs with counts above Mijn zaken / Team werkplekken / Alles

### Requirement: My cases draws no idle bulk band, view switch or Filter button
The frankendesk example set's `my-caseload` view SHALL hide the bulk band until a selection, the view switch
and the Filter button, as board DqCases draws none of them.

#### Scenario: Opening my cases shows no bulk band, view switch or Filter
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws no bulk band before a selection, no view switch and no Filter button, as the board') (vitest)
- GIVEN the frankendesk example set is installed
- WHEN a reader opens My cases (`savedView=default:my-caseload`)
- THEN no bulk band, no view switch and no Filter button show above the table

#### Scenario: Selecting rows
- WHEN the reader selects a row
- THEN the bulk band appears with its actions

### Requirement: My cases draws no disabled view segments
The frankendesk example set's `my-caseload` view SHALL name the table as the only view switch segment, so the
board look draws no switch with disabled cards, board and map segments.

#### Scenario: Opening my cases shows no disabled view segments
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws no bulk band before a selection, no view switch and no Filter button, as the board'; viewSwitch is the table alone) (vitest)
- GIVEN the frankendesk example set is installed
- WHEN a reader opens My cases (`savedView=default:my-caseload`)
- THEN no view switch shows above the table, neither enabled nor disabled segments

### Requirement: My cases draws Export and New case beside the title
The frankendesk example set's `my-caseload` view SHALL declare the header buttons of board DqCases: an export
button labelled Export with the upload icon, and the add button as the primary button.

#### Scenario: Opening my cases shows Export and New case beside the title
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws Columns, Export and New case beside the title, as the board') (vitest)
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens My cases (`savedView=default:my-caseload`)
- THEN Exporteren and Nieuwe zaak show beside the title
- AND no Downloaden button and no Acties menu show

### Requirement: My cases draws Kolommen and Exporteren as text buttons
The frankendesk example set's `my-caseload` view SHALL declare, beside the title and in this order, the column chooser
and the export button as text buttons (variant tertiary) and the add button as the primary button.

#### Scenario: Opening my cases shows Kolommen and Exporteren as text buttons
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws Columns, Export and New case beside the title, as the board') (vitest)
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens My cases (`savedView=default:my-caseload`)
- THEN Kolommen, Exporteren and Nieuwe zaak show beside the title in that order
- AND Kolommen and Exporteren are text buttons without a border
- AND Kolommen opens a menu with one checkbox per column of the list

### Requirement: The frankendesk navigation uses the words, icons and counts of board Sidebar
The frankendesk example set's menu overlay SHALL label the team queue Team work queue, the cases caption Shared
workplaces, the contacts entry Persons with the Account icon, the documentation entry Help and the settings
foldout Settings, SHALL give Case types the Book icon, and SHALL give My cases and the team queue a count.

#### Scenario: A Dutch reader opens Dossiq
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws the navigation words and icons of board Sidebar') (vitest)
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens Dossiq
- THEN the navigation reads Werkvoorraad team, Gedeelde werkplekken, Personen, Hulp and Instellingen
- AND Mijn zaken shows the number of the reader's open cases and Werkvoorraad team the number of the team's

### Requirement: The case list offers the views board Sidebar pins
The frankendesk example set SHALL add the default views `onboardings-this-month` (the organisation onboarding
case type with the deadline in this month) and `awaiting-organisation` (open cases waiting on the organisation)
to the Cases page, and SHALL pin both in Inês Carvalho's menu (her `cn_saved_view_menu` preference).

#### Scenario: A reader pinned both views
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('ships the two views board Sidebar pins under My views') + tests/Unit/Settings/FrankendeskCaseListRowsTest.php::testInesPinsTheBoardsTwoViews (vitest, phpunit)
- GIVEN a reader whose `cn_saved_view_menu` preference lists `default:onboardings-this-month` and
  `default:awaiting-organisation` on page Cases
- WHEN the reader opens Dossiq in Dutch
- THEN My views lists Onboardings deze maand and Wacht op de organisatie

#### Scenario: Inês opens Dossiq after the set is installed
@e2e exclude covered by tests/Unit/Settings/FrankendeskCaseListRowsTest.php::testInesPinsTheBoardsTwoViews (phpunit)
- GIVEN the frankendesk example set is installed with Inês Carvalho adopted
- WHEN she opens Dossiq in Dutch
- THEN My views lists Onboardings deze maand and Wacht op de organisatie, in that order

### Requirement: La Frankendesk's My cases draws no row actions and no column-head filters
The frankendesk example set's my-caseload view MUST override `actions` to `[]`, `showEditAction`, `showCopyAction` and
`showDeleteAction` to `false` and `headerFilters` to `false`.

#### Scenario: The list of board DqCases
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws no row actions column and no filters on the column heads, as the board') (vitest)
- GIVEN the frankendesk example set's overlay over the simple structure profile
- WHEN the my-caseload view of the Cases page is read
- THEN its overrides MUST carry `actions: []`, the three built-in toggles false and `headerFilters: false`

### Requirement: La Frankendesk's My cases draws the Status and Sortering selects
The frankendesk example set's my-caseload view MUST declare, after its case type filter select, a `quickFilters`
select labelled Status and a `sort` select labelled Sort with the one option Deadline.

#### Scenario: The toolbar of board DqCases
@e2e exclude covered by tests/vitest/frankendeskCaseList.spec.js ('draws the case type, status and sort selects after the segment switch, as the board') (vitest)
- GIVEN the frankendesk example set's overlay over the simple structure profile
- WHEN the my-caseload view of the Cases page is read
- THEN its `filterSelects` MUST be the case type select, `{ kind: 'quickFilters', label: 'Status' }` and
  `{ kind: 'sort', label: 'Sort', options: [{ value: 'deadline', label: 'Deadline' }] }`
- AND Status, Sort and Deadline MUST have Dutch translations in Dossiq's catalogue

### Requirement: The La Frankendesk set draws the case page header as board DqCase
The frankendesk example set MUST configure the case page header with the breadcrumb above, plain facts (number, step
progress, handler), the record's description as the line under the name, the actions under that line and edit in
the menu.

#### Scenario: The onboarding case
- GIVEN the frankendesk example set is loaded
- WHEN a reader opens case 2026-0412
- THEN the header reads "2026-0412 · stap 2 van 5 · behandelaar Inês Carvalho" above the name and the actions sit under the description line

### Requirement: An example set can open My cases on a configured case list view
An example set's `menu_overlay` SHALL be able to point the My cases menu entry at a saved view of the case list
and give that view its own columns, counted tabs and header lines, without code changes.

#### Scenario: Inês opens My cases in La Frankendesk
- GIVEN the frankendesk example set is installed
- WHEN Inês clicks My cases in Dossiq's navigation
- THEN the case list opens on the view my-caseload, showing only cases she handles
- AND the columns read Zaak, Organisatie, Stap, Status, Termijn and Behandelaar
- AND the tabs read Open, Wacht op organisatie, Afgerond and Alles, each with its count

#### Scenario: The line under the title counts her cases
- GIVEN Inês has open cases, one due today and one waiting on the organisation
- WHEN the view my-caseload is shown
- THEN the line under the title reads "<n> open zaken, <n> met een termijn vandaag, <n> wacht op de organisatie."
