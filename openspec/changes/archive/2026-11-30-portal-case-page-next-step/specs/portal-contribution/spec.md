# Delta: portal-contribution

## ADDED Requirements

### Requirement: The case page lists the open requests of that case (REQ-PCN-001)

The questions collection `vragenAanU` MUST declare `caseField: case`, the field
that holds the case a request for completion belongs to, so the portal's case
page can list that case's open requests above its status steps.

#### Scenario: A request for completion shows on its case
- GIVEN a case with an open request for completion for the resident
- WHEN the resident opens that case in the portal
- THEN the portal reads `vragenAanU` and lists the request, because its `case` holds the case's id

### Requirement: The case carries the planned decision date (REQ-PCN-002)

The case MUST carry `plannedDecisionDate`, the date part of the handler's
`plannedEndDate`, written on every save of the case, and empty when the
handler planned no end date. `mijnZaken` MUST project it.

#### Scenario: The handler plans an end date
- GIVEN a case whose `plannedEndDate` is `2026-12-15T00:00:00+01:00`
- WHEN the case is saved
- THEN `plannedDecisionDate` is `2026-12-15`

#### Scenario: No end date is planned
- GIVEN a case without a `plannedEndDate` that carries a `plannedDecisionDate`
- WHEN the case is saved
- THEN `plannedDecisionDate` is cleared

### Requirement: A case type may name the action at each status (REQ-PCN-003)

The case type MAY declare `portalStatusActions`, an object keyed by status
whose entries are `{label, kind, target}` with `kind` one of `task`, `page`
or `action`. A case type that declares none offers no button at any step.

#### Scenario: A case type names the action at "In behandeling"
- GIVEN a case type with `portalStatusActions` naming a `task` at its current status
- WHEN the resident opens a case of that type in the portal
- THEN the portal shows a button with that label at the current step
