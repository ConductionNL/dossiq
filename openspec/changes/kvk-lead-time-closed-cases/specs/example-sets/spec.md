## ADDED Requirements

### Requirement: The kvk team closed cases in the past month across the board's case types
The kvk example set MUST hold closed cases of team registratie Utrecht that ended within 30 days before install,
for at least these case types: Inschrijving eenmanszaak, Wijziging ondernemingsgegevens, Uitschrijving, Functionaris,
Inschrijving bv of nv, UBO-opgave and Inschrijving buitenlandse rechtspersoon. Those cases MUST NOT change the 42
open cases or how they are spread over the team.

#### Scenario: the team lead reads the lead time per case type
- GIVEN the kvk example set is installed
- WHEN ruud.hofstede opens Mijn team
- THEN "Doorlooptijd per zaaktype" shows a bar for each of those case types, at about 1 to 7 working days
- AND no bar for Deponering jaarrekening
