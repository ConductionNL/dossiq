## ADDED Requirements

### Requirement: The kvk set pauses the terms of cases waiting on the entrepreneur

The kvk example set SHALL declare, for each case that waits on the entrepreneur (HR-2026-0405, 0410, 0393, 0392 and
0391), exactly one statutory `deadlineInstance` in status `paused`, starting with the case and ending at the case's
start date plus its case type's processing period.

#### Scenario: the team lead counts the stopped clocks
- **GIVEN** the kvk set is installed
- **WHEN** Ruud's team page counts `deadlineInstance` objects with status `paused`
- **THEN** the figure "wacht op ondernemer" reads 5
