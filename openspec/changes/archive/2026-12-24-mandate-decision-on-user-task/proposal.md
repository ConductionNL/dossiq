# An escalated decision is decided on its user task

## Why

Since mandate-matrix (synced 10 Dec 2026), `escalateCreate` goes through `CaseMandates::escalate()` and opens an OpenRegister user task of kind `mandate-decision`, with decidiq's holders of the act as candidates. Nothing writes `mandateEscalation` objects any more, yet `escalateApprove` and `escalateReject` still acted on that store through `MandaatEscalatieService`. So the approve and reject routes worked on rows nobody creates, and one decision had two stores.

Coordinator decision 24 Dec 2026 (delegated by Ruben, on app-dossiq's 23 Dec QUESTION): point approve and reject at the user task, mark the old mandaat-matrix requirements superseded, and record the use when a holder approves. Conservative and reversible: no data is deleted.

## What changes

- `POST /api/mandate/escalations/{id}/approve` and `/reject` take the id of the `mandate-decision` user task. `MandateDecisions` reads the task's `metadata.dossiq.mandate`, asks decidiq whether the approver holds the act, and completes the task with outcome `approved` or `rejected` (the engine rules on the candidate pool).
- `MandateDecisionUseListener` records the use through `DecidiqMandates::recordUse()` on the engine's committed `TaskTerminalEvent` of an approved mandate-decision task, attributed to whoever completed it, so an approval from OpenRegister's own inbox records one too.
- Both routes now refuse an anonymous caller before anything is reached, and answer refusals with their own status (404 unknown task, 403 mandate not held, 409 engine refused, 503 register unreadable).
- mandate-matrix gains the requirement `An escalated decision is decided on its user task`.
- mandaat-matrix requirements `Escalation Approval and Rejection` and `Escalation Rerouting on Personnel Change` are marked superseded by mandate-matrix (headings and scenarios kept until the legacy store is removed).

## Not in this change

Refreshing the candidates of open `mandate-decision` tasks on a role handover. OpenRegister has the verb (`TaskService::offer()` rewrites the pool) but no query for the open tasks of one kind outside a person's inbox. That needs an OpenRegister change first (`TaskMapper` open-by-kind lookup), then a dossiq listener on role assignments.

## Impact

`MandaatMatrixController` no longer depends on `MandaatEscalatieServiceInterface`. The legacy service and its `mandateEscalation` schema stay in place until a later change retires them.
