# ADR-005: The workflow and transition services are an ADR-022 documented exception

- **Status:** Retired (6 December 2026): no listed path exists any more, see Retirement
- **Date:** 2026-09-11
- **Sunset:** 2027-01-31
- **Gate 23 rules:** 5
- **Deciders:** Ruben van der Linde, dossiq architecture
- **Scope:** dossiq, case status machinery and the CMMN case plan
- **References:** hydra ADR-022 (apps consume OpenRegister abstractions), exception clause. Hydra gate 23, `or-abstraction-anti-patterns`, rule 5. Change `retire-cmmn-caseplanstate`. Canonical specs `status-transition-engine`, `case-status-machinery`, `case-bulk-status-transition`, `beschikking-generatie`.

## Retirement (6 December 2026)

The gate suppresses nothing under this ADR any more. Every path it listed is gone:

- `lib/Service/Cmmn/PlanItemStateMachine.php`: deleted with the CMMN case plan (`retire-cmmn-caseplanstate`).
- `lib/Service/BulkStatusTransitionService.php`: deleted; the bulk move runs through OpenRegister's bulk actions (`TransitionCasesAction`).
- `lib/Service/StatusTransitionService.php`: deleted by `case-status-on-the-openregister-edges-lifecycle` (task 5.1). A case's status moves on OpenRegister's edges lifecycle, read from the case's `workflowTemplate`. What stays in dossiq is the app's own judgement and record, named by what it does: `CaseEdgeGuard` and `GuardedMove` (the typed pre-flight, D-9), `CaseStatusPanel` (the moves offered and withheld), `FreeFormMove` (the administrator's move off the edges, D-6), `CaseMoveLedger` (the status records) and the `CaseMoveEffects` listener. None of them matches rule 5's name patterns, and none keeps a transition table: the edges are OpenRegister's.

The text below is the record of why the exception existed.

## Context

ADR-022 gives the lifecycle and the workflow engine to OpenRegister. Gate 23
rule 5 enforces that on file name: anything called `*StateMachine*.php`,
`*StatusTransition*Service.php` or `*WorkflowEngine*.php`. It blocks from
2026-10-03.

Four dossiq files match. They are not one problem, and they do not retire
together.

`Cmmn/PlanItemStateMachine` is a straight duplicate. OpenRegister ships the CMMN
case layer: the same six-state plan-item table, sentries, cascade, fail-closed
authorization, rows with their own audit table, and routes on `/api/cases`. The
copy is the one to delete.

`StatusTransitionService` is not a duplicate, and calling it one would be wrong.
Its edge list lives in `workflowTemplate` objects per case type, so `case.status`
is a reference to a `statusType` row rather than an enum. OpenRegister's static
lifecycle mode needs an enum and cannot apply. Its graph mode derives moves from
sibling rows by order, with no per-edge guards, conditions, authorization or
actions. OpenRegister has no lifecycle whose edge list is read from a related
definition object. Its own source says so.

`BulkStatusTransitionService` wraps that engine for one to a hundred cases, with
a readiness preview and per-case failure isolation. It holds no map of its own.
OpenRegister has no bulk transition and no bulk available-actions, so there is
nothing to consume yet.

`StateMachineService` was the beschikking machine: six states, one back edge, and
immutability from `signed`. It is retired (5 December 2026,
`decision-lifecycle-on-the-register`): the beschikking schema declares the
lifecycle, the frozen fields, the write-once successor pointer and the delete
refusal, OpenRegister enforces them, and what was left (asking the register
whether a move is allowed, and the transition log) is `DecisionMoves`, which no
longer carries a table of its own. Its path is off the list below.

## Decision

Per the ADR-022 exception clause, the gate suppresses these paths under gate 23
rule 5, the state-machine and workflow-engine name rule, and under no other
rule. The `Gate 23 rules: 5` line in the header is what tells the gate so. If
one of these files later trips a different rule, that finding is reported as
usual. Every suppression is printed on every gate run with this ADR named
beside it.

- `lib/Service/Cmmn/PlanItemStateMachine.php`
- `lib/Service/StatusTransitionService.php`
- `lib/Service/BulkStatusTransitionService.php`

## The gap this ADR records

Of the three paths still listed, one has a change that retires it.

`retire-cmmn-caseplanstate` owns `Cmmn/PlanItemStateMachine`. It stands at zero
of sixteen tasks. Its order is fixed by data risk: project the blob, drain it
with a dry run and a strict mode, prove the migration is idempotent, and remove
the `casePlanState` property last, because OpenRegister strips undeclared
properties on the next save and removing the declaration while rows are
populated destroys them.

The other two have **no owning change at all** (the third, `StateMachineService`, has retired). That is the gap, and it is the
reason this ADR carries a shorter sunset than the tenant one.

- `StateMachineService`: done, see above (`decision-lifecycle-on-the-register`).
- `StatusTransitionService` needs an abstraction OpenRegister does not have:
  a lifecycle whose edge list comes from a related definition object, carrying
  per-edge guards, authorization and actions. The archived
  `workflow-definitions-to-flow` change projects templates onto flows without
  removing the engine, so it is a staging step and not the retirement.
- `BulkStatusTransitionService` moves when the engine it wraps moves. The bulk
  endpoint itself is generic and belongs upstream, and should be proposed as an
  OpenRegister change now rather than waiting.

Writing the two missing changes is the work this ADR asks for. An exception
with no plan behind it is a permanent one.

## What this exception does not cover

The other local transition tables are not exempted, and the gate does not see
them either, which is worse. `ComplaintService`, `ConsultationService`,
`AdviceService`, `GrantService`, `AdvisoryCommitteeService` and
`InformatieobjectStatusLifecycle` each carry their own map by constant. They are
tracked in the `LocalStatusMachineryTest` allowlist, and that allowlist is the
census to shrink.

Eight dossiq schemas already declare a lifecycle. Nothing listens to the
transition event OpenRegister raises for them, so none of them fan out.

## Sunset

**2027-01-31.** On that date the gate stops honouring this ADR and all three
paths count again.

`Cmmn/PlanItemStateMachine` can retire well before it, once the drain report
shows zero populated blobs. `StateMachineService` has retired.

## Status of the work

Nothing here is done. `retire-cmmn-caseplanstate` is at zero of sixteen, and the
other three files have no change to be at any point of. This ADR records a
scheduled migration and a gap in it. It is not a claim of progress.

## Next

Open the three missing changes, starting with the beschikking lifecycle, and
propose the bulk transition endpoint upstream in openregister.
