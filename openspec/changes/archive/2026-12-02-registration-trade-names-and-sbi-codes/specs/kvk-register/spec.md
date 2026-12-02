## ADDED Requirements

### Requirement: A first registration records every trade name and its SBI codes

Every case type of the `handelsregister-inschrijving` package SHALL carry a list field
`handelsnamen` (entries of type string) and a list field `sbiActiviteiten` whose entries SHALL be
one of the SBI codes the case type lists in `items.enum`. Both fields are configuration in the
package; no class, schema or route is named after the Handelsregister.

#### Scenario: A clerk adds a second trade name

- GIVEN registration case HR-2026-0412 of case type `kvk-inschrijving-eenmanszaak`
- WHEN the clerk edits the case and enters "Bakkerij De Gouden Korst" and "De Gouden Korst Banket" under Handelsnamen
- THEN the case answers `handelsnamen` with both names, in that order

#### Scenario: SBI codes come from the code list

- GIVEN the same case
- WHEN the clerk picks "10711 Brood- en banketbakkerijen" and "47241 Winkels in brood en banketbakkerswerk" under Activiteiten (SBI)
- THEN the case answers `sbiActiviteiten` with both codes
- AND the form offers only the codes of the list
