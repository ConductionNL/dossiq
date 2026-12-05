# Tasks: ask-person-onto-the-user-task-node

Serves OpenRegister `flow-typed-principals` 8.2.

## 1. Measure the gaps (no code moves before these are answered)

- [x] 1.1 Run one shipped ask both ways on a live stack (NC 34 + PostgreSQL 16, OpenRegister main, dossiq development): the bag each node writes for a completed task, and every downstream condition in the 9 shipped nodes' flows that reads it. Write the two bags side by side here.
  - Measured live (or-06, 5 Dec, NC 34.0.6 + PostgreSQL 16.13, OpenRegister main 7b28b35f, dossiq branch of #8309). Completed task, bag on the item under the step's key:
    - `dossiq.askPerson` (`aanvullingBericht`): `{taskUuid, state: completed, decided: true, outcome: done, rejected: false, comment, result, answers, completedBy, completedAt, performerType: user, assignee: behandelaars, onBehalfOf, mandate, decision: completed, status: completed, taskId, node, completedDate: "", recovered: false}`
    - `openregister.user-task` (`aanvulling`): `{taskUuid, state: completed, decided: true, outcome: completed, rejected: false, comment, result, answers, completedBy, completedAt, performerType: group, assignee: group:behandelaars, onBehalfOf, mandate}`
    - The user-task bag lacks `decision`, `status`, `taskId`, `node`, `completedDate` and `recovered`. No switch or template in the 4 affected flows reads any of them, so no condition changes (D4).
- [x] 1.2 Does `openregister.user-task` accept a relative `dueAt`? If not, decide between an engine PR on main and a dossiq pre-step (D2).
  - Yes, no engine change (or-06, 5 Dec, OpenRegister main cd338a28): `UserTaskConfig::taskData()` renders `dueAt` as a template and `TaskBuilder::parseDate()` builds it with `new DateTime($value)`, so `dueInDays: N` maps to `dueAt: "+N days"`, counted from task creation as `dueInDays` was. Seen: `new DateTime("+3 days")` parses. Note for 2.1: `taskData()` stores `routingFallback` through `trim((string) ...)`, so a typed `{type, id}` object there would be stored as `Array` on the task row (the performers read it typed); keep `routingFallback` a string or fix that line on OpenRegister main first.
- [x] 1.3 Where the cast of `{{cast:<area>.gid}}` is known at run time, and whether a `cast` principal resolver is needed (D3).
  - Not at run time: at install (or-06, 5 Dec, OpenRegister main cd338a28). `{{cast:...}}` is an example-set placeholder; `ExampleSetValues::filled()` replaces it when the set is installed, so a stored flow already carries the area's group id. The 4 cast assignees (`zuiddrecht.json` 3, `60-regulier-case-type-flow.json` 1) map to `{type: group, id: "{{cast:<area>.gid}}"}` and are filled the same way. No `cast` resolver.
- [x] 1.4 The case page Tasks tab lists an engine task anchored only by `objectUuid` (the user-task node's `subjectAnchor()`), with no `case` field.
  - Read (or-06, 5 Dec), live check still to do: askPerson's task already lands as an engine task anchored the same way. `AskPersonTaskStore::create()` goes through `EngineTaskGateway::mirrorImport()`, and `EngineTaskPayload::build()` writes the case id as `objectUuid`; the user-task node's `TaskConfigCommon::subjectAnchor()` writes the item's uuid (the case) as `objectUuid`. So the Tasks tab reads both by the same field; tick on a live listing.
  - Live (or-06, 5 Dec): the case page's own query (`engineTask.openForCase`: `GET /apps/openregister/api/flow-tasks?objectUuid=<case>&scope=all&sort=dueAt&limit=100`) lists the user-task node's task "Vraag de indiener om aanvulling" (`objectUuid` = the case, no `case` field), for admin and for eva in `behandelaars`.
- [x] 1.5 The four re-read cases of "An ask advances on its task, not on a signal" hold for `openregister.user-task` (completed, terminated, gone, unreadable store).
  - Live (or-06, 5 Dec): **completed** advances, and the case flow loops to a new task with the bag on the item. **Open** re-suspends on the same task with no second one. **Gone** (row deleted) fails: "Task … no longer exists". **Terminated** advanced with `decided: false` by default, which was a gap: OpenRegister#12133 adds opt-in `failOnWithdraw`; with it set, the run failed "Withdrawn: task … ended as terminated without an answer". All 9 shipped asks set it. **Unreadable store**: the engine reads its own table, so the askPerson case (another app's store out of reach) has no counterpart. A database error fails the run visibly, and that is kept (DECISION or-06 in COORDINATOR-QUEUE).

## 2. Shipped declarations

- [x] 2.1 Rewrite the 9 nodes per D2 and D3, with `routingFallback` where the case handler was implied; bump the touched schema/flow versions so installs re-import.
  - Done (or-06, 5 Dec): `{{ case.assignee }}` became `{type: user, id: "{{ assignee }}"}` with `routingFallback: {type: group, id: behandelaars}` (ask-aanvulling, ask-message); `behandelaars`, `bezwaarcommissie` and the cast areas became `{type: group}` references; `dueInDays` → `dueAt: "+N days"`; `signalKey` → `outcomeKey` (`answer` where absent). The engine had no way to apply a fallback when `{{ assignee }}` names nobody: an unassigned task is open to anyone. Fixed on OpenRegister main (openregister#12111): an empty item assignee takes the declared `routingFallback` when no candidate pool is set, and a typed fallback is stored as `type:id`, not `Array`. case 1.54.5, bacAdviceRequest 1.0.2, register 0.20.123.
  - Static read for 1.1: no switch or template in the 4 affected flows reads an ask's bag (`aanvulling`, `voorbereiding`, `aanvullingBericht`, `beraadslagingGestart`, `adviesUitgebracht`, `answer`), so the bag shape change rewrites no condition.
- [x] 2.2 `CaseFlowDeclarationTest` and `ProvisionAssignedGroupsTest` read the new keys (every templated assignee has a declared fallback; every group named is provisioned).
  - Done (or-06, 5 Dec): both read `openregister.user-task` (typed or bare performers) as well as the deprecated node; full unit suite 20849 tests green.

## 3. Stored flows

- [x] 3.1 Repair step: rewrite `dossiq.askPerson` nodes in stored flows per D2/D3, idempotent, and report by flow and node every one it cannot map, leaving that node untouched.
  - Done (or-06, 5 Dec): a `dossiq.askPerson` row in `RetiredNodeMap` with translation `ask-person`, carried by the existing repair step `RewriteRetiredFlowNodes` (idempotent, published flows get a new version) through `RetiredAskSteps`. A literal name becomes a group when the group exists, else a role when the role resolves to somebody. `{{ case.assignee }}` becomes `{{ assignee }}` with the fallback as a group, and every ask gets `failOnWithdraw: true`. Refused and left in place, with the reason in the repair's report: another template, a name that is neither a group nor a role, the case handler with no fallback, a non-numeric `dueInDays`, and a key the user-task step does not read.
- [x] 3.2 Unit test with the measured shapes: a literal group, a templated case assignee, a cast area, a fallback, an unmappable value.
  - Done (or-06, 5 Dec): `RetiredAskStepsTest`, 6 tests, including one through `RetiredNodeRewriter` (one ask replaced, one reported as unmappable and left in place).

## 4. Deprecate, then remove

- [x] 4.1 `dossiq.askPerson` logs a deprecation warning naming the flow and node; the palette entry in `src/manifest.json` goes.
  - Done (or-06, 5 Dec): `DossiqAskPersonNode::execute()` warns with `flow` and `node` (`DossiqAskPersonNodeTest`). The palette entry "Persoon vragen" stays where board DqFlow draws it (4th under Dossiq, pinned by `flowPageAsDrawn.spec.js`) but now inserts `openregister.user-task`; `dossiq.askPerson` is no longer offered.
- [ ] 4.2 One release later: remove `DossiqAskPersonNode`, `AskPerson*`, the `flow:DossiqAskPersonNode` origin in `EngineTaskSource` and the askPerson half of `TaskCompletionResumeListener`; the requirements in `case-flow-human-steps` that name `dossiq.askPerson` move to the engine's spec or are removed.

## 5. Verify

- [ ] 5.1 Live: the Zuiddrecht regulier case flow and a bezwaar committee referral each create one engine task for the right person, advance on completion, and the case page lists the task.
- [ ] 5.2 `composer check:strict` on changed files, the unit tests of touched classes, `openspec validate ask-person-onto-the-user-task-node --strict`.
