---
kind: code
---

# Proposal: mandate-matrix-asks-decidiq

## Summary

dossiq keeps a mandate matrix of its own: ten `Mandaat*` classes, two controllers, eleven `/api/mandate/*` routes, three settings components and five schemas (`mandaterings-besluit`, `mandaat`, `organisatie-rol` with its assignments, `mandaat-gebruik`, `mandaat-escalatie`). Decision 182 and hydra ADR-118 put the mandate registry in decidiq (capability C17, lane R9). This change moves every mandate question dossiq asks onto decidiq's delegatie- en mandaatregister and retires the local matrix. It is `procedures-are-configuration-dossiq` T12.

## Why now

decidiq now answers all of it:

| dossiq today | decidiq | Since |
|---|---|---|
| `MandaatCheckService::isAuthorized`, `DecisionDocument/MandaatVerifier` | `DelegatedAuthorityCheck::check(actor, act, amount, moment)` (REQ-DMR-009) | delegated-authority-check, archived 2026-11-28 |
| `MandaatCheckService::getApplicableForUser`, `CaseType/RoleMandateCeilings`, `MandaatMatrixController::applicable` | `AuthorityHolders::heldBy(actor)` (REQ-DMR-011) | authority-holders-and-uses, decidiq#2822 |
| `MandaatEscalatieService::resolveEscalatiePath` | `AuthorityHolders::holdersOf(act, amount)` (REQ-DMR-012) | decidiq#2822 |
| `MandaatGebruikService` (never written: `logMandaatGebruik` has no caller) | `AuthorityUseLog::record()` (REQ-DMR-013) | decidiq#2822 |
| `MandaatImportService`, `Mandaat/MandaatCsvParser`, `Mandaat/MandaatRepository`, `Mandaat/MandaatRegistryService`, `MandaatRegistryController` | OpenRegister import on `authority-delegation` (REQ-DMR-010) | delegated-authority-check |

The transition guard already asks decidiq (`Transitions/DelegatedAuthorityGuard`, delegated-authority-guard, archived 2026-11-25). What is left is the rest of the matrix.

## What changes

- The guard records each authorised use in decidiq's use log (`AuthorityUseLog::record`), so the audit trail of a case's mandate uses finally exists.
- `MandaatVerifier` (beschikking approval) asks `DelegatedAuthorityCheck` with the decision's amount in euro instead of walking `mandaat-regeling` levels.
- Escalation: a refused act becomes an OpenRegister user task whose candidates are `AuthorityHolders::holdersOf(act, amount)`; `MandaatEscalatieService`, its schema and its three routes retire.
- Case-type rights and role ceilings read `AuthorityHolders::heldBy` instead of the local matrix.
- The existing rows move once: an occ command copies every in-force `mandaat` under an active `mandaterings-besluit` into decidiq `authority-delegation` rows (dry run first, idempotent, keyed on the source id), as design.md section 2 says.
- Removal release: the ten classes, both controllers, the `/api/mandate/*` routes, `DelegationImportPanel`, `RoleAssignmentsTable`, `DelegationMatrixTab`, the five schemas (deactivated, rows kept readable) and the stored keys `mandaat_decidesk_connection`, `mandaat_default_extension_days`, `mandaat_auto_finalize_approved`.

## Not in this change

- `organisatie-rol` as a concept for case-type rights outside mandates (`CaseTypeRightsByRole` reads roles for more than ceilings) stays until `tenancy-onto-openregister-organisation` decides where roles live.
- REQ-DMR-006 stands in decidiq: decidiq answers, dossiq enforces.

## Open question

How a role-based mandate (a `mandaat` row on an `organisatie-rol`, held through assignments with their own `primair`/`waarnemer`/`tijdelijk` windows) maps onto decidiq's delegations, which name an account or a Nextcloud group (design.md section 2). Queued for Ruben; task 2.1 waits on it.
