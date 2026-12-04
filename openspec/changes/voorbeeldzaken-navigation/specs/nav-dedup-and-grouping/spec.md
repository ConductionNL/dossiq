## ADDED Requirements

### Requirement: The voorbeeldzaken example set configures the ministry's navigation
The voorbeeldzaken example set MUST carry a `menu_overlay` that draws the navigation of board
`rijkshuisstijl/Sidebar` over the simple structure profile, with configuration only.

#### Scenario: The ministry's groups
- GIVEN an instance with the voorbeeldzaken example set installed
- WHEN Dossiq builds its navigation
- THEN the main list MUST read Dashboard, Mijn werk, the caption Beleid en wetgeving, Dossiers,
  Nota's, Kamervragen, Taken, the caption Relaties, Organisaties and Personen
- AND Werkvoorraad, Werkbord and Objecten MUST NOT be drawn

#### Scenario: Kamervragen asks for attention
- GIVEN open Kamervragen cases
- THEN the Kamervragen entry MUST open the cases list on the saved view over case type kamervragen
- AND it MUST show their count as an attention count
