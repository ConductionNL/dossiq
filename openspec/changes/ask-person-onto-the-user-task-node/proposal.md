---
kind: code
depends_on: []
---

# dossiq.askPerson retires onto OpenRegister's user-task node

## Why

OpenRegister's `flow-typed-principals` names this as its task 8.2: once the
typed performer references and the app resolvers exist, `dossiq.askPerson`
retires onto `openregister.user-task`. The resolvers exist now: dossiq's
`role` (dossiq#8285, `OrganisationRolePrincipalResolver`) and decidiq's
`position` (decidiq#2650). Only hermiq's `function` is open, and no shipped
dossiq flow names a function.

`dossiq.askPerson` is already a thin wrapper around the engine. Its task is an
engine task (`AskPersonTaskStore::create()` goes through
`EngineTaskGateway::mirrorImport()`), its answer is read from that task on
every heartbeat (the recovery `openregister.user-task` learned in
openregister#3358), and its form is resolved by OpenRegister's `TaskFormReader`.
What is left in dossiq is a second copy of the same cycle (create, suspend,
re-read, answer) and a free-text assignee that only dossiq's
`AssigneeResolver` understands. Two nodes doing one job drift: the heartbeat
fix had to be made twice, and the typed picker, the "resolves to nobody"
refusal and the agent performer reach only the engine's node.

## Measured, 5 Dec 2026 (dossiq development, OpenRegister main cd338a28)

Shipped declarations carry **9 `dossiq.askPerson` nodes**: 3 in
`dossiq_register.json`, 3 in `example-sets/zuiddrecht.json`, 2 in
`register.d/72-committees-to-decidiq.json`, 1 in
`example-sets/zuiddrecht.d/60-regulier-case-type-flow.json`; plus the palette
entry in `src/manifest.json`. Keys used: `question` 9, `details` 9,
`assignee` 9, `dueInDays` 9, `signalKey` 5, `assigneeFallback` 2. Assignees:
`{{cast:woo-en-informatie.gid}}` 3, `{{ case.assignee }}` 2,
`bezwaarcommissie` 2, `behandelaars` 1, `{{cast:vergunningen.gid}}` 1.
OpenRegister's proposal measured 30 more on a demo instance, authored in the
flow editor; those live in stored flows, not in this repository.

## What the user-task node already covers, and what it does not

| askPerson behaviour | openregister.user-task | Gap |
|---|---|---|
| One task per ask, kept in the resume slot, never a second on a heartbeat | yes (`needs a node resume slot`) | none |
| Re-reads the task on every pass; `completed` advances, `terminated`/`disabled` fails, a gone row fails, an unreadable store re-suspends | yes (openregister#3358 recovery, `recovered` on the audit) | verify the four cases against `case-flow-human-steps` scenarios |
| `question`, `details`, `dueInDays`, `signalKey` | `title`, `description`, `dueAt`, `outcomeKey` | key mapping; `dueInDays` is relative, `dueAt` must accept a relative value or the mapping renders a date |
| Assignee rendered against the case, under its own keys and a `case.` prefix (`{{ case.assignee }}`) | templated against the item json, no `case.` prefix | declarations rewritten to `{{ assignee }}` or a typed reference |
| `{{cast:<area>.gid}}`: the group of a cast area | no equivalent | a typed `group` reference to the area's group, rendered by dossiq before the node runs, or a dossiq-contributed principal type |
| `assigneeFallback` | `routingFallback` (typed) | key mapping |
| Nothing named: the case handler (`AssigneeResolver::caseHandler()`) | refuses "No performer can be resolved" | declare it: `routingFallback: {{ assignee }}` on every case step; no implicit third step in the engine |
| Answer bag `{decision: completed, status, taskId, node, completedDate, recovered}` on every item under `signalKey` | outcome bag on every item under `outcomeKey` | compare the bag shapes; rewrite downstream switch conditions that read `answer.decision` |
| The task is attached to the case (`case`), so the case page Tasks tab lists it | `subjectAnchor()`: `objectUuid` from the item | verify the case page lists an engine task anchored by `objectUuid` |
| Form keys checked at save (`AskPersonConfigCheck`, through `TaskFormReader`) | checked at save (`formSchema`, same reader) | none |

## What changes

- Every shipped `dossiq.askPerson` node becomes an `openregister.user-task`
  node with the mapped keys and a typed assignee.
- A repair step rewrites `dossiq.askPerson` nodes in stored flows the same way
  and reports, by flow and node, every one it cannot map. It never drops one.
- `dossiq.askPerson` stays registered for one release as a deprecated node
  that logs a warning naming the flow, so a flow imported from an older export
  still runs. It is removed in the release after.
- The palette entry in `src/manifest.json` goes; the editor offers the
  engine's "Ask a person or group".
- `EngineTaskSource`'s `flow:DossiqAskPersonNode` origin and
  `TaskCompletionResumeListener` keep working for the deprecated release, then
  go with the node.

## Out of scope

- hermiq's `function` resolver (OpenRegister `flow-typed-principals` 8.1, waits
  on who owns job functions).
- `AssigneeResolver` itself: `CreateTaskHandler` and the status checklist still
  use it outside flows.

## Impact

| Area | Change |
|---|---|
| `lib/Settings/dossiq_register.json`, `register.d/72-committees-to-decidiq.json`, `example-sets/zuiddrecht*.json` | 9 nodes rewritten |
| `lib/Repair/` | new: stored-flow migration with a report |
| `lib/Flow/DossiqAskPersonNode.php`, `AskPerson*.php` | deprecated, then removed |
| `src/manifest.json` | palette entry removed |
| OpenRegister | only if a gap above needs the engine (relative `dueAt`, bag shape); each its own PR on main |
