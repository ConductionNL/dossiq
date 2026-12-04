## ADDED Requirements

### Requirement: The policy note's overview draws the DqNota board's note card
The beleidsnota case type MUST declare the overview sections of board `rijkshuisstijl/DqNota` and
MUST list only `case-overview-sections` in its overview cards, with configuration only.

#### Scenario: The note's overview
- GIVEN an instance with the beleidsnota package and the voorbeeldzaken example set installed
- WHEN a user opens MVZ-2026-4021
- THEN the Overview tab MUST show Gevraagd besluit with the decision asked of the minister
- AND it MUST show Kerngegevens with Soort, Beleidsterrein, Dossier, Datum, Rubricering and Woo
- AND it MUST show Kern van de nota with its three points
- AND it MUST NOT show the generic case data, priority, locations, case plan, term and flows cards

#### Scenario: Other case types unchanged
- GIVEN a case type that declares no overview cards
- WHEN a user opens a case of that type
- THEN its Overview tab MUST show the generic cards as before

### Requirement: The policy note's header offers the paraaf buttons in the reader's language
The beleidsnota case type MUST declare Terug naar opsteller, Paraaf met opmerking and Paraaf zetten
as `transitionActions`, written per language, with Paraaf zetten as its primary action. The caseType
property `transitionActions` MUST be translatable, so OpenRegister hands each reader the list in their
language and a plain list keeps working as the source language's.

#### Scenario: A Dutch reader sees the board's buttons
- GIVEN the beleidsnota package installed and a reader whose language is Dutch
- WHEN the reader opens MVZ-2026-4021 in Ter besluitvorming
- THEN the header MUST show Terug naar opsteller and Paraaf met opmerking
- AND the primary button MUST read Paraaf zetten
- AND Paraaf met opmerking MUST ask for a remark before it moves the note

#### Scenario: An English reader sees English labels
- GIVEN the same package and a reader whose language is English
- WHEN the reader opens a beleidsnota case
- THEN the buttons MUST read Back to the writer, Initial with a remark and Initial

#### Scenario: A case type with a plain list keeps its buttons
- GIVEN a case type whose transitionActions is a plain list (the KvK packages)
- WHEN a user opens one of its cases
- THEN its buttons MUST show as before
