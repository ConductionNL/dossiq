# case-roles-board-rows-r40 Specification

## Purpose
How the Roles section of the case page words each party: its role line, the secrecy pill only where it applies, and indicators such as repeated reports.

## Requirements

### Requirement: The Roles rows read as the board draws them

The Roles section of a case SHALL name the primary party "Primaire partij", SHALL show "Geen geheimhouding" on the primary person only when it carries no geheimhouding indicator, and SHALL draw an indicator as "Indicator: {label}".

#### Scenario: DqCaseParties
@e2e exclude a declaration read; covered by tests/vitest/caseRolesBoardRowsR40.spec.js::says no secrecy on the primary person only and ::names the primary party and an indicator in the board's words, and tests/vitest/caseRolesBoardRowsSimple.spec.js for the simple structure (vitest)
- GIVEN Sanne de Vries is the primary party and J. van Wijk her representative, neither with secrecy, and Bewonersvereniging Lindelaan carries "Meerdere meldingen"
- WHEN the Betrokkenen tab opens
- THEN Sanne's row reads "Primaire partij · verzoeker" and "Geen geheimhouding", J. van Wijk's row has no secrecy pill, and the reporter's row ends with "Indicator: Meerdere meldingen"
