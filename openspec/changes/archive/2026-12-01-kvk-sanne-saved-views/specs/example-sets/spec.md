## ADDED Requirements

### Requirement: The KvK set gives Sanne her saved views in the menu

Dossiq's part of the `kvk` example set MUST declare two private saved views owned by Sanne Verhoeven, named
Inschrijvingen vandaag and Termijn deze week, and MUST put both, in that order, in her menu under My views.

#### Scenario: Sanne opens Dossiq

- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven opens Dossiq
- THEN the navigation lists Inschrijvingen vandaag and Termijn deze week under her own views

#### Scenario: Termijn deze week lists her own cases due within a week

- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven opens Termijn deze week
- THEN the list holds her open cases whose deadline falls from today up to seven days ahead
