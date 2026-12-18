## ADDED Requirements

### Requirement: The frankendesk navigation uses the words, icons and counts of board Sidebar
The frankendesk example set's menu overlay SHALL label the team queue Team work queue, the cases caption Shared
workplaces, the contacts entry Persons with the Account icon, the documentation entry Help and the settings
foldout Settings, SHALL give Case types the Book icon, and SHALL give My cases and the team queue a count.

#### Scenario: A Dutch reader opens Dossiq
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens Dossiq
- THEN the navigation reads Werkvoorraad team, Gedeelde werkplekken, Personen, Hulp and Instellingen
- AND Mijn zaken shows the number of the reader's open cases and Werkvoorraad team the number of the team's

### Requirement: The case list offers the views board Sidebar pins
The frankendesk example set SHALL add the default views `onboardings-this-month` (the organisation onboarding
case type with the deadline in this month) and `awaiting-organisation` (open cases waiting on the organisation)
to the Cases page, and SHALL pin both in Inês Carvalho's menu (her `cn_saved_view_menu` preference).

#### Scenario: A reader pinned both views
- GIVEN a reader whose `cn_saved_view_menu` preference lists `default:onboardings-this-month` and
  `default:awaiting-organisation` on page Cases
- WHEN the reader opens Dossiq in Dutch
- THEN My views lists Onboardings deze maand and Wacht op de organisatie

#### Scenario: Inês opens Dossiq after the set is installed
- GIVEN the frankendesk example set is installed with Inês Carvalho adopted
- WHEN she opens Dossiq in Dutch
- THEN My views lists Onboardings deze maand and Wacht op de organisatie, in that order
