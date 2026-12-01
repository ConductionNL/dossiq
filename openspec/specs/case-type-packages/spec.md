# case-type-packages Specification

**OpenSpec changes**: [handelsregister-case-content-as-drawn](../../changes/archive/2026-12-01-handelsregister-case-content-as-drawn/) _(archived 2026-12-01)_

## Purpose

What the shipped case type packages hold, so an installed package walks the steps its boards draw.

## Requirements

### Requirement: A counter registration confirms on the ID check, not on a kept ID copy

The Handelsregister counter registrations SHALL guard their confirming transition on the ID check date (`datumIdentiteitscontrole`) and SHALL NOT require an `Identiteitsbewijs` document.

#### Scenario: The demo eenmanszaak can be confirmed
- **GIVEN** HR-2026-0412 of the `kvk` example set is in status Beoordeling with its KVK-nummer, registration date and ID check date filled
- **WHEN** Sanne opens the case
- **THEN** no "Vereist veld ontbreekt" warning shows
- **AND** the header reads "stap 4 van 5"
- **AND** "Inschrijving bevestigen" is enabled

### Requirement: The annual accounts case names no decision

The annual accounts case type SHALL walk five steps (Termijn bewaken, Deponering, Te laat gesignaleerd, Signaal aan het OM, Afgesloten) and its "Wat nu?" card SHALL NOT name a decision step.

#### Scenario: A late filing
- **GIVEN** HR-2026-0349 is in status Te laat after Te laat gesignaleerd, and its filing never came
- **WHEN** Lotte opens the case
- **THEN** the step chip reads "stap 4 van 5" with step 2 drawn as missed
- **AND** the card reads "Wat nu? Signaal aan het OM verzenden" and says there is no decision of KVK and no bezwaar

### Requirement: The demo cases are named as their boards name them

The two board cases of the `kvk` example set SHALL carry the title their board's header draws: HR-2026-0412 the company's name, HR-2026-0349 the company's name and its financial year. The case type stays in the type pill, so the title does not repeat it.

#### Scenario: The counter registration's header
- **GIVEN** the `kvk` example set is installed
- **WHEN** Sanne opens HR-2026-0412
- **THEN** the header's name reads "Bakkerij De Gouden Korst" and the type pill reads "Inschrijving eenmanszaak"

#### Scenario: The late annual accounts' header
- **GIVEN** the `kvk` example set is installed
- **WHEN** Lotte opens HR-2026-0349
- **THEN** the header's name reads "Kwakkel Advies B.V., boekjaar 2025"
