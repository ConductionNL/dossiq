# example-set-case-list Specification

## Purpose
What dossiq does for example set case list. The requirements were first written by the change `frankendesk-cases-segments` (archived 2026-12-02 under `openspec/changes/archive/2026-12-02-frankendesk-cases-segments/`) and cover: La Frankendesk's My cases switches between mine, my team's and all cases. The change `frankendesk-case-list-tabs` (archived 2026-12-02 under `openspec/changes/archive/2026-12-02-frankendesk-case-list-tabs/`) added that its state tabs draw as underlined tabs.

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

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a reader opens My cases (`savedView=default:my-caseload`)
- THEN no bulk band, no view switch and no Filter button show above the table

#### Scenario: Selecting rows
- WHEN the reader selects a row
- THEN the bulk band appears with its actions

### Requirement: My cases draws no disabled view segments
The frankendesk example set's `my-caseload` view SHALL name the table as the only view switch segment, so the
board look draws no switch with disabled cards, board and map segments.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a reader opens My cases (`savedView=default:my-caseload`)
- THEN no view switch shows above the table, neither enabled nor disabled segments

### Requirement: My cases draws Export and New case beside the title
The frankendesk example set's `my-caseload` view SHALL declare the header buttons of board DqCases: an export
button labelled Export with the upload icon, and the add button as the primary button.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens My cases (`savedView=default:my-caseload`)
- THEN Exporteren and Nieuwe zaak show beside the title
- AND no Downloaden button and no Acties menu show

### Requirement: My cases draws Kolommen and Exporteren as text buttons
The frankendesk example set's `my-caseload` view SHALL declare, beside the title and in this order, the column chooser
and the export button as text buttons (variant tertiary) and the add button as the primary button.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens My cases (`savedView=default:my-caseload`)
- THEN Kolommen, Exporteren and Nieuwe zaak show beside the title in that order
- AND Kolommen and Exporteren are text buttons without a border
- AND Kolommen opens a menu with one checkbox per column of the list
