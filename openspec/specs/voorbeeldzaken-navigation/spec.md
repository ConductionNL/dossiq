# voorbeeldzaken-navigation Specification

## Purpose

How the Ministerie van Voorbeeldzaken example set lays the rijkshuisstijl boards over Dossiq's generic pages: its navigation, its saved views (Nota's, Kamervragen) and the case types its cases use, with configuration only.

## Requirements

### Requirement: The Kamervragen view draws the Kamervragen board
The `parliamentary-questions` default view of the voorbeeldzaken example set MUST lay the page config
of board `rijkshuisstijl/DqKamervragen` over the cases list while it is active, with configuration only.

#### Scenario: Header, figures and tabs
- GIVEN an instance with the voorbeeldzaken example set installed
- WHEN a user opens Kamervragen in Dossiq's navigation
- THEN the page MUST read the title Kamervragen with the line on the three-week term
- AND it MUST show Exporteren and Kamervragen registreren
- AND it MUST show four figures: open, termijn binnen 5 dagen, uitstelbericht verstuurd and op tijd beantwoord
- AND it MUST show the tabs Open, Termijn deze week, Uitstel gevraagd and Beantwoord with their counts

#### Scenario: Columns
- GIVEN the Kamervragen view is active
- THEN the table MUST read Nummer, Onderwerp, Ontvangen, Termijn, Stap and Behandelaar
- AND leaving the view MUST restore the page's own columns

### Requirement: The policy note's overview draws the DqNota board's note card
The beleidsnota case type MUST declare the overview sections of board `rijkshuisstijl/DqNota` and
MUST list only `case-overview-sections` and `case-documents-list` in its overview cards, with configuration only.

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

### Requirement: The policy note lists its documents in the body
The beleidsnota case type MUST list the generic Overview card `case-documents-list`, which draws the case's documents
as board `rijkshuisstijl/DqNota` draws Documenten. The card MUST read the dossier listing the Files tab reads, so a
reader sees only the documents that tab shows them.

#### Scenario: The Wdto note's documents
- GIVEN an instance with the beleidsnota package and the voorbeeldzaken example set installed
- WHEN a user opens MVZ-2026-4021
- THEN the Overview tab MUST show Documenten with Nota hoofdlijnen Wdto v3.docx, Brief aan de Tweede Kamer, concept.docx,
  Advies toezichthouder over de Wdto.pdf and Consultatieverslag Wdto, concept.docx
- AND each row MUST show its document type (Nota, Brief, Advies, Verslag)

#### Scenario: Add document opens the Files tab
- GIVEN a user on the Overview tab of MVZ-2026-4021
- WHEN the user presses Add document in the Documenten card
- THEN the Files tab MUST open

#### Scenario: Other case types unchanged
- GIVEN a case type that does not list `case-documents-list`
- WHEN a user opens a case of that type
- THEN its Overview tab MUST NOT show the Documenten card

### Requirement: The policy note shows its sign-off route
The beleidsnota case type MUST list the generic Overview card `case-approval-route`, which draws the route the case
travels for sign-off as board `rijkshuisstijl/DqNota` draws Parafen: one row per step in order, with the signer's
name and role, when they signed or since when the step waits, the step's state, and the signer's remark. The route
MUST be read from decidiq (its route engine's stages for the case and its approval actions) and MUST NOT be stored on
the case. `GET /api/cases/{caseId}/approval-route` MUST answer `{routed, steps}` to a user who may read the case and
404 to one who may not.

#### Scenario: The Wdto note's route
- GIVEN an instance with decidiq, the beleidsnota package and the voorbeeldzaken example set installed
- WHEN Annemiek opens MVZ-2026-4021
- THEN the Overview tab MUST show Parafen with Wouter Dijkstra (submitted), Daan Mulder (approved with a remark, and
  the remark under his row), Annemiek Vos (your turn), De directeur-generaal and De minister (not yet)
- AND the card header MUST read 2 of 5 signed
- AND another reader MUST see Annemiek's step as waiting, not as theirs

#### Scenario: No decidiq or no route
- GIVEN an instance without decidiq, or a case decidiq holds no route for
- WHEN a user opens a case whose type lists `case-approval-route`
- THEN the endpoint MUST answer `routed: false` with no steps and the card MUST say the case is not on a sign-off route
- AND the voorbeeldzaken example set MUST install without the route on an instance without decidiq

#### Scenario: Other case types unchanged
- GIVEN a case type that does not list `case-approval-route`
- WHEN a user opens a case of that type
- THEN its Overview tab MUST NOT show the Parafen card
