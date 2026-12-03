## ADDED Requirements

### Requirement: Team registratie handles the kvk set's appeals

The `kvk` example set SHALL append team registratie's group to `handling.teams` of the beroep case type, so the team
and its lead read the open appeals of its sub-team Juridische zaken, and removing the set SHALL take it off again.

#### Scenario: The team lead counts the appeals in his team's open cases
- GIVEN the `kvk` example set is installed
- WHEN Ruud Hofstede opens the werkvoorraad of team registratie
- THEN it holds 42 open cases, BR-2026-0031 and BR-2026-0034 among them

#### Scenario: Every open kvk case is handled by team registratie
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
