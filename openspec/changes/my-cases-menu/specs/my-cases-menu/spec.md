# My cases menu

## ADDED Requirements

### Requirement: The menu shows counts for my cases and the team queue

The menu SHALL show Mijn zaken and Werkvoorraad team with their counts directly under Dashboard.

#### Scenario: Counts in the menu
- GIVEN Noor has 5 open cases and her team queue holds 23
- WHEN she opens any Dossiq page
- THEN the menu shows "Mijn zaken 5" and "Werkvoorraad team 23" directly under Dashboard

### Requirement: A caption heads the team items

The menu SHALL show a caption above the team items Alle zaken, Werkbord, Taken and Zaaktypen.

#### Scenario: Team caption
- GIVEN Noor belongs to a team
- WHEN the menu renders
- THEN a caption heads the team items (fixed text Team until the library can draw the team name)

### Requirement: Mijn zaken is current on its page

#### Scenario: Mijn zaken is current on its page
- GIVEN Noor opens Mijn zaken
- THEN that menu item is marked current
