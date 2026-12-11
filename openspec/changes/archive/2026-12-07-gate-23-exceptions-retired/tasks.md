# Tasks: gate-23-exceptions-retired

Decided on 5 December 2026 (proposal.md, Decision): option C, the exceptions stay sunsetting, the definition-driven lifecycle comes first.

## 1. Decision

- [x] 1.1 Record the decision per cluster in proposal.md, and as `DECISION (dossiq-3)` in the coordinator queue.
- [x] 1.2 The audit cluster (rule 2) needs no ADR: gate 23 clears a class that writes through OpenRegister's `AuditTrailMapper`, and ADR-004 leaves rule 2 uncovered on purpose. Recorded in proposal.md.

## 2. Retire what has a target (option A)

- [x] 2.1 `StateMachineService`: declare the decision lifecycle on the register (`x-openregister-lifecycle`: six states, one back edge), move "immutable from signed" into a guard OpenRegister enforces, repoint its callers (`BeschikkingService`, `ContractBindings`, `DecisionDocument/*`, `SigningConclusionRecorder`, `DecisionDocumentImmutabilityListener`) and delete the class, its interface and its tests. Drop its path from ADR-005.
  - Open: a change of its own, reviewed, because it carries the rule that a signed decision cannot change. Done 5 Dec 2026 by `decision-lifecycle-on-the-register` (dossiq#8304, #8317, #8323, #8328 and this PR; openregister#12151, #12172, #12187): the lifecycle, the freeze, the write-once pointer and the delete refusal are declared on the register and enforced by OpenRegister; the remainder is `DecisionMoves`, and the path is off ADR-005.
- [x] 2.2 `CopyEmbeddedObjectionAuditTrail`: delete it once its dry run reports zero embedded arrays on every instance.
  - Open: needs that measurement on the live instances.
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, dossiq development 1ced3477, OpenRegister main 9b45fde8, zuiddrecht example set, 94 cases): the `CopyEmbeddedObjectionAuditTrail` step (maintenance:repair) reports 0 embedded bezwaar audit entries copied and 0 not copied on both registers (83, 111). Zero on this host; the deletion is handed back to a cloud lane.
  - Done 7 Dec 2026 (helper-keepiq-1): the repair step, its info.xml entry and fresh-install note, its unit test and its row in `RepairStepRegistrationTest` are deleted; REQ-BAT-004 now says the arrays stay as written and the copy step is retired (delta in `specs/bezwaar-awb-audit-trail`).
- [x] 2.3 `TenantMigrationService`: deleted by `tenancy-onto-openregister-organisation` task 6.4.
  - Open: waits on that task (a person records `unmigrated = 0`).
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, dossiq development 1ced3477, OpenRegister main 9b45fde8, zuiddrecht example set, 94 cases): the tenancy repair step reports `unmigrated = 0` (tenants migrated 0, already present 1, refused 0, failed 0, of 1), and `occ dossiq:migrate-tenants --dry-run` says the same (orphans 0). Recorded under tenancy-onto-openregister-organisation 6.4.
  - Done 7 Dec 2026 (helper-filinq-1): deleted by dossiq#8929 (tenancy 6.4, change archived). For the archive: the 2.2 delta on bezwaar-awb-audit-trail is now REMOVED + ADDED under a new requirement name (a MODIFIED block cannot drop the old scenario), and `skip_specs` left `.openspec.yaml` because the change carries a delta.

## 3. Keep the sunsets honest

- [x] 3.1 Before 2027-01-31, re-argue ADR-005 at its sunset: renew it with a new date that names only what still has no OpenRegister target (`StatusTransitionService`, `BulkStatusTransitionService`), and drop the paths that retired.
  - Open: due in January 2027.
  - 6 Dec 2026 (dossiq-1): change `case-status-on-the-openregister-edges-lifecycle` plans the retirement of `StatusTransitionService` onto OpenRegister's edges lifecycle; once it lands, the renewal names only what it leaves.
  - 6 Dec 2026 (dossiq-5): nothing is left to renew. dossiq#8573 deletes `StatusTransitionService`; `BulkStatusTransitionService` and `Cmmn/PlanItemStateMachine` were already gone. ADR-005 is marked Retired with a Retirement section naming where each path went, so gate 23 rule 5 suppresses no dossiq path any more.

## 4. One OpenRegister change per missing capability (option B, in order)

- [x] 4.1 An openregister change for a definition-driven lifecycle: an edge list read from a related definition object, with per-edge guards, authorisation and actions. dossiq retires `StatusTransitionService` when it lands.
  - Open: written 6 Dec 2026 as openregister change `lifecycle-edges-read-from-a-definition-object` (openregister#12804): an `edges` block on `x-openregister-lifecycle` (definition `schema`, `match`/`where`, `list`, edge `keys`) whose edges run through the static-transition code (authorization gate, `requires` guard, `actions[]`, the save-path listeners), failing closed on no or two definitions. Built the same day (openregister#12805, #12806, #12808, #12814): the save path and the engine enforce an `edges` lifecycle, schema save accepts it. Live-checked on NC 34 + PostgreSQL 16 and archived (openregister#12827, requirements in openregister `specs/object-lifecycle`). Left for dossiq, as its own change: the follow-up that declares `edges` on `case.status` over `workflowTemplate` (`keys`: `from` `fromStatus`, `to` `toStatus`), moves its guard types onto registered `requires` guards and its automatic actions onto lifecycle actions, and retires `StatusTransitionService`.
