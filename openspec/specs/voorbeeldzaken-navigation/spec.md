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
