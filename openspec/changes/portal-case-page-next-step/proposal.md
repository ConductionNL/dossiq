# Proposal: portal-case-page-next-step

## Why

portaliq's case page (`case-page-tasks-decision-dates-and-next-step`, merged on
portaliq development) reads three things from the case app, asked for in
ConductionNL/dossiq#6886. dossiq supplied none of them, so the live check
against the Zaak board (29 Nov 2026) showed no task banner, no "Verwacht
besluit" row and no button at the current step.

## What changes

- The questions collection `vragenAanU` names `caseField: case`, so the case
  page lists the open requests for completion of that case in its banner.
- The case carries `plannedDecisionDate`, the day the handler plans to decide:
  the date part of `plannedEndDate`, written on every save of the case by the
  listener that already writes `legalDecisionDate`. `mijnZaken` projects it.
- The case type may declare `portalStatusActions`: per status, the label, kind
  (`task`, `page` or `action`) and target of the button the portal shows at
  that step. A case type that declares none shows no button.

## Out of scope

- Seeding `portalStatusActions` on example case types: which status offers
  which action is the case type's configuration, set by the administrator.
- An admin screen for `portalStatusActions`.
