# Design: a case's status moves on OpenRegister's edges lifecycle

## D-1 The block

```json
"x-openregister-lifecycle": {
  "field": "status",
  "initial": { "from": "caseType", "field": "initialStatus" },
  "edges": {
    "schema": "workflowTemplate",
    "pin": "workflowTemplate",
    "match": { "caseType": "caseType", "variant": "variant" },
    "matchIfEmpty": { "variant": "standaard" },
    "where": { "isActive": true },
    "list": "transitions",
    "keys": { "id": "id", "from": "fromStatus", "to": "toStatus", "label": "label" },
    "defaults": {
      "requires": "OCA\\Dossiq\\Lifecycle\\CaseEdgeGuard",
      "actions": [{ "action": "OCA\\Dossiq\\Lifecycle\\CaseMoveStamp" }],
      "inputs": [
        { "field": "resultType", "required": false },
        { "field": "moveComment", "required": false }
      ]
    }
  }
}
```

`initial` is unchanged. `pin` and `defaults` are the two OpenRegister additions
(D-5); `defaults.inputs` came with openregister#13096 (`lifecycle-edges-carry-inputs`),
because an edge without `inputs` refuses any payload. `resultType` and
`moveComment` are not case properties: `CaseMoveStamp` takes both off the payload
before the save, and keeps the comment in `CaseMoveNotes` for the status record
`CaseMoveEffects` writes after the commit. `match` plus `where` reproduce `WorkflowTemplateLoader::getActiveTemplate()`
for a case without a pin: the case type's active definition on the case's route.
A case on the default route carries no `variant`, but its template does: every
template stores `variant: "standaard"` (`DefaultRoute::VARIANT_DEFAULT`).
OpenRegister's "empty matches empty" rule would therefore find no template for
any such case (measured in task 1.2: 0 of 19 seeded cases). `matchIfEmpty`
(openregister#13112, `lifecycle-edges-match-if-empty`) reads the case's empty
variant as `standaard`, without a data migration.

`authorization` is not mapped. dossiq's `allowedRoles` and `routingRule` name
case-type roles, not Nextcloud groups, so they are checked inside the guard
(D-2), where they are checked today.

## D-2 One guard: `CaseEdgeGuard`

OpenRegister calls `check(array $object, string $action, string $userId)` with
the edge id as `$action`. The guard:

1. reads the edge from the case's own template (`WorkflowTemplateLoader::getTransitionForCase()`);
2. runs what `StatusTransitionService::assertTransitionAllowed()` and
   `OfferedTransitions` run today, in the same order: `TransitionAuthorizer`
   (roles, routing rule), `TransitionPreconditions` (`requiresSettled`),
   `FourEyesRule` (`notPerformedBy`), the typed guards through `GuardRegistry`,
   `CapacityGuard`;
3. answers a denying `GuardResult` with the first refusal's reason, worded as
   today, or an allowing one.

Why one guard and not one per guard type: `requires` is one tag per edge, and a
dossiq edge carries a list of typed guards with their own configuration. A guard
per type would need OpenRegister to read dossiq's guard list, which is the app's
vocabulary, not the platform's.

Withheld versus refused (REQ-TRD-01): OpenRegister's `availableActions()` lists
an edge as `blocked` when its guard denies. The case page keeps rendering a
withheld move with its reason, now from the guard's message. The offered-moves
read (`OfferedTransitions`) stays the panel's source until a task proves
`availableActions()` carries the same reasons and explanations; then it is
repointed.

## D-3 Before the save a stamp, after it the effects

OpenRegister runs a transition's `actions[]` on `ObjectUpdatingEvent`, BEFORE
the object is persisted, and lets an action change the payload. That is right
for what dossiq writes onto the case as part of the move, and wrong for what it
does because of the move: a mail sent for a save that then fails is a mail about
a move that never happened. So the engine's after-move work splits in two
(revised 6 December 2026, after reading `LifecycleActionListener`).

**`CaseMoveStamp`**, an OpenRegister lifecycle action (`ContextLifecycleActionInterface`),
named in `defaults.actions`. On the payload, before the save, it does what
`StatusTransitionService::writeMove()` does today: `CaseMoveLedger::close()`
(result type, end date and archival future when the target closes the case,
REQ-STE-12, -13) and `CaseDeclarations::stamp()`.

**`CaseMoveEffects`**, a dossiq listener on OpenRegister's
`ObjectTransitionedEvent`, which `TransitionEngine` dispatches after the move is
committed, carrying the edge id, from, to and the actor. For a case it does what
`recordAndDispatch()` and `retime()` do today:

1. `CaseDeclarations::retime()` (stop the old status's clock, start the new one's);
2. writes the case status record (`CaseMoveLedger::record()`), with the performer,
   the comment and the flow node when a flow moved the case;
3. dispatches the new status's checklist actions first, then the edge's
   `automaticActions`, through `CaseMoveLedger::dispatch()`;
4. writes the dispatch results back onto the record (`writeBack()`), which is
   where the partial outcome REQ-STE-14 reports lives. The controllers read it
   back after `transition()` returns, since a listener cannot change the
   engine's response.

A plain save that changes the status along an edge, without `TransitionEngine`,
fires no `ObjectTransitionedEvent`. dossiq makes no such save (D-4 routes every
move through `transition()`); task 2.3 measures whether a client can, and if so
the same listener also hears OpenRegister's post-save update event and records
the move by matching the edge on from and to.

## D-4 Callers

| Caller | Today | After |
| --- | --- | --- |
| `StatusTransitionController` | `StatusTransitionService::execute()` | OpenRegister `TransitionEngine::transition()` |
| `CaseLifecycleController` | `execute()` / `executeFreeForm()` | `TransitionEngine::transition()`; free-form see D-6 |
| `TransitionCasesAction` (bulk) | per case `execute()` | per case `TransitionEngine::transition()`, refusing per case (REQ-STE-41) |
| `CaseTools` (MCP) | `getAvailableTransitions()` / `execute()` | `availableActions()` / `transition()` |
| `OutcomeCascade`, `DecisionService`, `DsoCaseService`, `CaseFieldWriter` | `execute()` | `transition()` as the system where they move a case on its own |

## D-5 What OpenRegister adds (`lifecycle-edges-pin-and-defaults`)

- `edges.pin`: the name of an object property holding a definition id. When the
  object carries a value there, the definition with that id is the definition,
  and `match`/`where` are not read. A pin that names no readable definition is
  refused as `lifecycle-edges-no-definition`, never a silent fallback: a case
  on version 3 must not move along version 4's routes.

  dossiq's loader falls back to the active route when the pinned id is gone.
  That fallback is dropped on purpose: OpenRegister refuses, and the case page
  shows the refusal. Task 1.2 measures that no live case pins a missing template.
- `edges.defaults`: an object of edge keys (`label`, `authorization`, `requires`,
  `actions`) to values used when an edge does not set that key itself. Validated
  like the keys it fills.

## D-6 The administrator's free-form move

`executeFreeForm()` lets an administrator set any status of the case type, with
no edge. Under the edges mode a write off the edge list is refused. The
conservative path: the free-form endpoint writes as the system through
OpenRegister's `SystemApproval` when that skips the edge check, after dossiq has
checked the caller is an administrator and the target is one of the case type's
statuses (`assertHandSettable`, unchanged). If `SystemApproval` does not skip
the edge check, the free-form move stays on dossiq's code path for this change
and is listed as the one path ADR-005 still names.

Measured 6 December 2026 (task 4.3): neither holds. `SystemApproval` skips
OpenRegister's permission checks only, inside `transitionAsSystem()`, which
needs a declared action; and under the edges mode OpenRegister's save check
refuses dossiq's own free-form write too. The free-form move therefore needs an
OpenRegister addition: an explicit move off the edges, made as the system for
an app that has checked the caller itself, recorded as such in the audit trail.
Until it exists, 4.1 waits.

OpenRegister built it on 6 December 2026 (change `lifecycle-move-off-the-edges`,
openregister#13188): `LifecycleOffEdgeMoveInterface::moveOffTheEdges($objectId,
$toState, $app, $reason)` writes only the lifecycle field as the system for the
app, refuses a state the lifecycle does not know (a constant `initial`, a key of
`states`, or a `from`/`to` of the object's resolved edges) with
`lifecycle-off-edge-refused`, runs no guard, action or `ObjectTransitionedEvent`,
and marks the audit row `offEdge` with the app and the reason. So under the
edges mode `executeFreeForm()` becomes: `assertHandSettable` (unchanged), a plain
save of the stamped fields with the status unchanged, then
`moveOffTheEdges(caseId, toStatus, 'dossiq', <reason naming the administrator>)`,
then dossiq's own record, retime and checklist dispatch as today (no event fires,
so `CaseMoveEffects` does not run for it). A status of the case type that no edge
and no `states` key names is refused by OpenRegister; the case schema's projected
`states` block (`CaseStateFieldRuleProjector`) names the statuses that carry
field rules only, so 4.4 measures which seeded statuses are reachable. Under the
`provider` mode the contract refuses every status (the lifecycle declares none),
so the switch to it lands with 4.1, not before.

## D-7 Order of work

1. Build `CaseEdgeGuard`, `CaseMoveStamp` and `CaseMoveEffects` and make `CaseActionProvider`
   call them, so the provider path proves they behave as the engine did, with
   the provider still in place.
2. OpenRegister ships `pin` and `defaults`.
3. Switch the block to `edges`; repoint the callers.
4. Delete the engine and the provider; ADR-005 drops their paths.

Each step is its own PR and leaves development green.

## Risks

- A case that matches no template, or two, cannot move. Measured before the
  switch (task 1.2), and OpenRegister's refusal names the cause.
- A list page asks for available actions per case. OpenRegister memoises one
  definition per (schema, match values); pinned cases on the same version share
  one lookup.

## D-8 Moves a flow or an automatic action makes

`SetStatusHandler` (the `setStatus` automatic action, and the flow node
`DossiqTxSetStatusNode` over the same handler) moves a case to a status named by
role or name, resolved in the case's own case type. Under the edges mode that
write is checked against the edge list like any other. The handler picks the
edge out of the current status whose `toStatus` is the resolved target and
performs it through `TransitionEngine::transition()` as the system. With no such
edge it refuses with the edge mode's own refusal, as a handler would be refused;
it does not fall back to a free write. A shipped flow that relied on moving a
case off its routes is a template fault the refusal now names.

## Inventory (task 1.1, 6 December 2026, development 22bd055b)

Callers of `StatusTransitionService` / `StatusTransitionServiceInterface`:

| Caller | Methods called | Target |
| --- | --- | --- |
| `Controller/StatusTransitionController` | `getAvailableTransitions`, `execute`, `executeFreeForm`, `replay` | `availableActions`, `transition`; free-form D-6; `replay` (status history) moves to `CaseMoveLedger`, which already holds it |
| `Controller/CaseLifecycleController` | `isAdmin` | `TransitionAuthorizer::isAdmin()` (the engine only forwards to it) |
| `BulkAction/TransitionCasesAction` | `getAvailableTransitions`, `execute` | `availableActions`, `transition` per case |
| `Service/Mcp/CaseTools` | `getAvailableTransitions`, `executeAsked` | `availableActions`, `transition` |
| `Service/Relation/OutcomeCascade` | `execute` | `transition` as the system |
| `Service/Objection/DecisionService` | `execute` | `transition` as the system |
| `Lifecycle/CaseActionProvider` | `getAvailableTransitions`, `execute` | removed with the provider |
| `Lifecycle/LifecycleRegistrar` | builds the provider | registers `CaseEdgeGuard`, `CaseMoveStamp` and the `CaseMoveEffects` listener instead |
| `Service/ContractBindings` | binds the interface | binding removed |

Only comments name the engine in `DsoCaseService`, `CaseFieldWriter`,
`ProcessMiningService`, `CaseTypeStore`, `ZrcSubResourceRules` and
`WorkflowTemplateLoader`; their docblocks are repointed in 5.1.

Classes that go with the engine (5.1): `StatusTransitionService`,
`Kernel/Contracts/StatusTransitionServiceInterface`, `Lifecycle/CaseActionProvider`,
`Service/Transitions/TransitionStep` (only the engine uses it). `TransitionAsk`
stays while `StatusMoveEntry` (timeline) reads it.

Classes the guard and the action reuse, so they stay: `GuardRegistry` and its
guards, `TransitionAuthorizer`, `TransitionSpecReader`, `TransitionPreconditions`,
`TransitionDeclarations`, `CaseDeclarations`, `FourEyesRule`, `CapacityGuard`,
`OfferedTransitions` (the panel's reasons, D-2), `CaseMoveLedger`,
`SideEffectDispatcher` and the action handlers, `ProcessOwnedStatusRule`,
`TransitionLabel`, `CaseActionList` (its payment-first rule moves into the guard).

## D-9 What a refusal answers

Today a refused move answers in two typed shapes that the case page and the bulk
action read: a `RefusedException` (a rule name, a sentence, 403 or 422) and a
`GuardFailedException` (409 with the list of failed guards, each with its type
and message). OpenRegister's guard contract carries one message, and its refusal
is a 422 with that message. Routing the move through `transition()` alone would
flatten both shapes, and the case page would lose the per-guard list
(REQ-STE-11, REQ-TRD-01).

So `CaseEdgeGuard` gets a second, richer entry point beside `check()`:
`refusal(case, edgeId, userId)`, which runs the same checks and returns the
first refusal as a typed value (rule, sentence, HTTP status, failed guards) or
null. `check()` is `refusal()` reduced to a message. The controllers, the bulk
action and the MCP tools call `refusal()` first and answer in today's shapes;
only when it returns null do they call `transition()`, where OpenRegister runs
`check()` again as the rule that also holds for every other writer. The
pre-flight is the courtesy, the guard in the save path is the rule, the same
split the engine already makes between offering and performing.

Consequence for task 2.4: wiring the guard into `StatusTransitionService`'s
pre-move check must keep the typed exceptions, so it goes through `refusal()`,
not `check()`.
