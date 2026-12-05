# ADR-006: The case transition engine and parafering are a dated exception

- **Status:** Proposed
- **Date:** 2026-12-01
- **Sunset:** 2027-06-30
- **Gate 23 rules:** 5
- **Deciders:** Ruben van der Linde, dossiq architecture
- **Scope:** dossiq, the case status engine, the beschikking lifecycle and parafering
- **References:** hydra ADR-135 (flows and automation), Decision 1 and Decision 15. Hydra ADR-022 (apps consume OpenRegister abstractions) and its successor ADR-128, Decision 5. Hydra gate 23, `or-abstraction-anti-patterns`, rule 5 (`consume-or-workflow-engine-fleet-wide`). Hydra issue ConductionNL/hydra#801 and pull request ConductionNL/hydra#811. dossiq ADR-005.

## Context

ADR-135 gives every fleet workflow to OpenRegister's flow engine. It names
dossiq's case engine and parafering as convergence targets. Until OpenRegister
can carry them, dossiq keeps them under a dated exception ADR in its own
repository. This is that ADR. Ruben decided it on 2026-11-30, in the ADR
compaction.

Gate 23 rule 5 fails any app-local `*StatusTransition*Service.php`,
`*WorkflowEngine*.php` or `*StateMachine*.php`. It has blocked since
2026-10-03. ADR-005 already exempts two of the files below under ADR-022. This
ADR moves that exception under ADR-135 and ties its end to OpenRegister's case
layer.

## What the code holds today

The CMMN runtime is gone. The nine classes of the old engine
(`CaseModelEngine`, `PlanItemStateMachine`, `PlanItemTransitions`,
`SentryEvaluator` and five more) were removed by `retire-cmmn-caseplanstate`.
That change stands at 17 of 18 tasks. The one open task removes the
`casePlanState` property, last, once the drain shows no populated blob.

What remains is the status engine for cases whose type uses a workflow
template, and the beschikking lifecycle. Parafering runs on that engine.

- `StatusTransitionService` (797 lines) is the only write path for
  `case.status`. It loads the workflow template of the case type, runs the
  guards of each transition through `GuardRegistry`, writes the status and a
  `statusRecord`, and dispatches the transition's actions through
  `SideEffectDispatcher`. It splits its work over about sixty classes in the
  `OCA\Dossiq\Service\Transitions` namespace: guards, action handlers, the
  authorizer and the move ledger.
- `StateMachineService` (286 lines) guards the beschikking. Its states are
  ontwerp, akkoord-mandaat, ondertekend, verzonden, ontvangen-bevestiging and
  gearchiveerd, with one back edge from akkoord-mandaat to ontwerp. It logs
  every move.
- `StateMachineServiceInterface` is the contract other classes inject in place
  of `StateMachineService`.
- `CaseActionProvider` answers OpenRegister's available-actions call for the
  `case` schema from the case type's workflow template. OpenRegister asks it,
  because its own static and graph lifecycle modes cannot express a template
  per case type.
- Parafering is a status in the besluitvorming case types (the college, mandaat
  and raad flows). `ApprovalGuard` adds an approval check to every transition.
  It asks `ApprovalGate` for the verdict, and `ApprovalGate` reads it from
  decidiq. `ApprovalRequest` raises the decidiq decision that an act waits on.
  dossiq stores no approval of its own.
- `WorkflowEditor.vue` (916 lines) is the case type editor for statuses and
  transitions. It draws its own SVG canvas and does not use `CnGraphCanvas`.
  It is a consumer, not an engine, and gate 23 does not see it.

## Decision

Per ADR-135 Decision 1, dossiq keeps these files until OpenRegister can run
them. Gate 23 suppresses them under rule 5 and under no other rule. A finding
on another rule is reported as usual.

- `lib/Service/StatusTransitionService.php` (gate 23 rules: 5)
- `lib/Service/StateMachineService.php` (gate 23 rules: 5)
- `lib/Kernel/Contracts/StateMachineServiceInterface.php` (gate 23 rules: 5)

No directory is exempt. A new class that matches rule 5 is a finding, even
next to these files.

## Why OpenRegister cannot hold it yet

- A case's edge list is data. Each case type carries its own workflow
  template, which an administrator edits. OpenRegister's lifecycle needs an
  enum and a static map, or derives moves from sibling rows by order. It has
  no lifecycle whose edges come from a related definition object, with guards,
  authorization and actions per edge. ADR-127 (in review) rules how per-parent
  status graphs reach the engine. Until that is built, the engine stays here.
- Approvals in parafering are read from decidiq. ADR-135 moves them to task
  sequences on OpenRegister's task entity (Decisions 1 and 7). dossiq does not
  consume task sequences yet.
- The beschikking lifecycle could be declared with `x-openregister-lifecycle`
  today. No change proposes that yet. It is the first file that can go.

## What already goes through OpenRegister

- Every case, status row, `statusRecord` and beschikking is an OpenRegister
  object. The engine writes through `CaseStatusStore`.
- CMMN case plans run on OpenRegister's case layer. `CasePlanProjectionService`
  projects a published `caseModel` onto it at case start, and
  `MigrateCmmnCasePlans` drains old blobs into its plan-item rows.
- Workflow templates and automatic actions are projected onto OpenRegister
  flows by `WorkflowTemplateFlowMigrator` and `AutomaticActionFlowMigrator`.
  That is a staging step. It does not remove the engine.
- The transition authorizer checks OpenRegister RBAC groups.
- Signing goes through filinq. `DocumentSigningRequester` raises the request,
  and `SigningConclusionRecorder` records the outcome on the decision.

## Migration target

ADR-135 Decision 1 and Decision 9.

- `StatusTransitionService` converges on OpenRegister's flow engine. The
  guards and actions become node types dossiq contributes.
- `StateMachineService` and its interface go when the beschikking lifecycle is
  declared in the register, with the immutability from ondertekend as a
  lifecycle guard.
- Parafering converges on OpenRegister approval through task sequences.
- `WorkflowEditor.vue` stays as an editor and moves onto `CnGraphCanvas`.

## Sunset

**2027-06-30.** On that date the gate stops honouring this ADR, and every path
it names counts again.

## Review trigger

Review this ADR when OpenRegister's case layer can run a case type's status
graph with per-edge guards and actions (ADR-135 Decision 9, ADR-127). Review
it as well when OpenRegister task sequences can carry an approval. Each file
leaves this list as soon as its target lands, not on the sunset date.
