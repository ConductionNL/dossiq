## ADDED Requirements

### Requirement: Sanne's work queue reads as the start page board

In the `kvk` example set, HR-2026-0412, HR-2026-0380, HR-2026-0401 and HR-2026-0414 MUST be assigned to Sanne Verhoeven,
who MUST keep seven open cases, and the team queue MUST hold four unassigned cases in status Ontvangen.

#### Scenario: Sanne opens her start page

- GIVEN the `kvk` example set is installed
- WHEN Sanne Verhoeven opens her start page
- THEN her work queue holds seven open cases, among them the uitschrijving of Groenwerk Van Dijk & Zn. VOF and the
  inschrijving of Sem de Bruijn

#### Scenario: the team queue keeps four cases

- GIVEN the `kvk` example set is installed
- WHEN the team lead reads the cases without a handler
- THEN HR-2026-0400, HR-2026-0407, HR-2026-0411 and HR-2026-0413 wait in group registratie, status Ontvangen
