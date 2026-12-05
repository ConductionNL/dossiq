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

### Requirement: The policy dossier draws board DqDossier's Overview and side column
The beleidsdossier case type MUST list Kerngegevens (`case-overview-sections`) and the dossier's documents
(`case-documents-list`) as its Overview cards, and the related cases, who is involved and the course of the dossier
(`side-related-cases`, `side-social-people`, `side-case-course`) as its side cards, with configuration only.

#### Scenario: The Wdto dossier as the board draws it
- GIVEN the package and the voorbeeldzaken example set are installed
- WHEN Wouter Dijkstra opens DOS-2026-014
- THEN the Overview MUST show Kerngegevens with Dossiernummer, Beleidsterrein, Directie, Opdrachtgever, Beoogde inwerkingtreding and Rubricering
- AND it MUST show Documenten with the advies toezichthouder and the consultatieverslag
- AND the side column MUST show the related note and Kamervragen, the people involved with Wouter Dijkstra as owner, and the dossier's course
- AND the generic case data, priority, locations, case plan, term and flows cards MUST NOT show

