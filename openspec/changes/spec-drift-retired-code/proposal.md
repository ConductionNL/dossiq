# Spec drift: scenarios that name retired code

## Why
Four specs name code that no longer exists, so a worker checks the same scenarios again and the coverage count is not honest. The code is right in each case (the retirements were deliberate); the specs are rewritten to what it does.

## What changes (this slice)
- `tenant-onboarding`: "Go-live activates tenant" describes `activate()` as it is: it emits the first billing line and writes no tenant status (`testActivateWritesNoTenantStatus`). A scenario for the refusal is added.
- `sla-charts-via-analytics-leaf`: the requirements describe the manifest dashboard widgets over the server-shaped `/api/reports/processing-time` series and the server-side `DeadlineComplianceCalculator`, with their phpunit and vitest tests, instead of `DoorlooptijdDashboard.vue` and `computeSlaCompliance`.

## Already right, nothing to change
- `zgw-business-rules-compliance`: the scenario on this branch already says `besluittype` and links `ZgwBrcRulesServiceTest::testACreateWithoutBesluittypeIsRefusedAsRequired`.
- `tenant-crud-lifecycle`: there is no live spec of that name under `openspec/specs/`; its slug scenarios exist only in the archived change `tenant-zaaksysteem-saas-02-tenant-crud-lifecycle`, which is history.

Story: ConductionNL/dossiq#10654
