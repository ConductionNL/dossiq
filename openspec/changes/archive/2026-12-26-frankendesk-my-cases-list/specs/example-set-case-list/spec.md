# Example set case list

## ADDED Requirements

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
