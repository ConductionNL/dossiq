## ADDED Requirements

### Requirement: A policy dossier package
Dossiq MUST ship an on-request package `beleidsdossier` with one case type for the dossier of a
policy or legislative trajectory, its phases as statuses with step progress.

#### Scenario: Six phases on the bar
- GIVEN the package is installed
- WHEN a user opens a case of type Beleidsdossier
- THEN the step bar MUST show Verkenning, Hoofdlijnen, Internetconsultatie, Advies Raad van State, Tweede Kamer and Eerste Kamer
- AND the closing statuses In werking getreden and Ingetrokken MUST stay off the bar unless the case is in one

#### Scenario: The voorbeeldzaken dossier
- GIVEN the voorbeeldzaken example set is installed after the package
- WHEN a user opens DOS-2026-014
- THEN the case MUST be in Internetconsultatie, owned by Wouter Dijkstra
- AND it MUST list the hoofdlijnennota MVZ-2026-4021 and both Wdto Kamervragen as related cases
