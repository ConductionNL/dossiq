# enforcement-advice Specification

## Purpose
What dossiq does for enforcement advice. The requirements were first written by the change `screens-round12-enforcement-advice` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-screens-round12-enforcement-advice/`) and cover: An enforcement advice reads as its board (REQ-EA-1).

## Requirements

### Requirement: An enforcement advice reads as its board (REQ-EA-1)

`LhsRecommendationDetail` SHALL show the recommended intervention as the header
pill, the final intervention in the stage field, Enforcement as the breadcrumb,
the calculation date in the meta line, and a side column with the case and
inspection, the behaviour, consequence and matrix version, and the history.
The pill names the advice itself, so it keeps reading the recommendation after
a deviation; the stage field shows where the advice ended up.

#### Scenario: The advised intervention heads the page
@e2e exclude a manifest declaration read; covered by tests/vitest/enforcementAdviceHeader.spec.js ('reads "Order subject to a penalty" in the pill for a penalty order', 'names the advice's case in the side column and links it to the case') (vitest)

- **GIVEN** an advice whose recommended intervention is an order subject to a penalty
- **WHEN** you open it
- **THEN** the header pill SHALL read Order subject to a penalty and the side column SHALL name its case

#### Scenario: After a deviation the pill keeps the recommendation

- **GIVEN** an advice whose final intervention differs from the recommended one
- **WHEN** you open it
- **THEN** the header pill SHALL read the recommended intervention and the stage field SHALL read the final intervention

@e2e exclude covered by tests/vitest/lhsAdvicePageBoard.spec.js::names the advice in the header pill, not the intervention applied after a deviation (vitest)
