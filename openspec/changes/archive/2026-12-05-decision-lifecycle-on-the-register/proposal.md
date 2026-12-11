# Proposal: decision-lifecycle-on-the-register

Status: started 5 December 2026 by helper-dossiq-4, as task 2.1 of `gate-23-exceptions-retired` asks: "a change of its own, reviewed, because it carries the rule that a signed decision cannot change."

## Why

`StateMachineService` is one of the paths ADR-005 excuses from gate 23 rule 5 (state machines belong to OpenRegister). It holds three rules for the beschikking in PHP constants:

1. the transition table: six states, five forward edges and one back edge (`approved-mandate` -> `draft`);
2. the freeze (REQ-BES-008): from `signed` on, the content fields are refused, whatever the route;
3. the write-once pointer (REQ-BES-012): `supersededBy`, once set, never changes.

It also refuses a delete from `signed` on, and writes a `stateMachineLog` row per transition.

OpenRegister now has a declared home for each of the first three:

| dossiq today | OpenRegister declaration |
| --- | --- |
| `TRANSITIONS` | `x-openregister-lifecycle.field` + `transitions` (name -> `{from, to}`) |
| `IMMUTABLE_STATUSES` x `CONTENT_FIELDS` | `x-openregister-lifecycle.states.<state>.fields.readOnly` (no groups: everyone, administrators included), read from the STORED state by `StateFieldRuleListener`, with the author's `message` |
| `WRITE_ONCE_FIELDS` | property keyword `immutable: true` ("accept the first answer, refuse every change after it"), enforced inside a system operation too |

Two have none yet:

- **A delete refused by state, for everyone.** `x-openregister-authorization` conditions bind non-administrators only, and `freezesObject` freezes the whole row, which would also refuse the process events REQ-BES-008 keeps allowed after signing (dispatch, receipt, bezwaar link, archive). Needed: an OpenRegister capability, a state block that refuses delete.
- **The transition log with evidence.** OpenRegister's audit trail records every transition, but not the caller's evidence (TSP report id, message id). `stateMachineLog` stays a dossiq record, written by the callers that hold the evidence; it is a record, not a state machine, and gate 23 does not name it.

## What changes

Phase 1 (this PR, additive): the beschikking schema (which also stores the generic decision documents, so the declaration is the union of both status graphs) declares its lifecycle, its frozen fields per state and `supersededBy` as immutable. OpenRegister then refuses an undeclared move, a content edit after signing and a second `supersededBy` on every route, including a direct object-API write that today only the dossiq listener stops. `StateMachineService` and `DecisionDocumentImmutabilityListener` stay in place, so each rule is enforced twice until phase 2 proves the declaration live.

Phase 2: repoint the callers (`BeschikkingService`, `ContractBindings`, `DecisionDocument/*`, `SigningConclusionRecorder`) to let OpenRegister refuse and map its refusal to the 409 REQ-BES-005/008 promise; move the log write into a small log-only class; delete `StateMachineService`, its interface and tests, and drop its path from ADR-005.

Phase 3: once OpenRegister can refuse a delete by state, declare it and delete `DecisionDocumentImmutabilityListener`.

## Out of scope

Case status (`StatusTransitionService`) and decision tables: their own changes (gate-23 4.1, `dossiq-decisions-to-decidiq`).
