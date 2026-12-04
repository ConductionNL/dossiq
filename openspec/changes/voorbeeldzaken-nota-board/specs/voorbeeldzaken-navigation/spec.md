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
