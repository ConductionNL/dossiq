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
    "where": { "isActive": true },
    "list": "transitions",
    "keys": { "id": "id", "from": "fromStatus", "to": "toStatus", "label": "label" },
    "defaults": {
      "requires": "OCA\\Dossiq\\Lifecycle\\CaseEdgeGuard",
      "actions": [{ "action": "OCA\\Dossiq\\Lifecycle\\CaseMoveEffects" }]
    }
  }
}
```

`initial` is unchanged. `pin` and `defaults` are the two OpenRegister additions
(D-5). `match` plus `where` reproduce `WorkflowTemplateLoader::getActiveTemplate()`
for a case without a pin: the case type's active definition on the case's route.
An absent `variant` on both sides means the default route, which OpenRegister's
"empty matches empty" rule already gives.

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

## D-3 One action: `CaseMoveEffects`

Registered as an OpenRegister lifecycle action. After the save it:

1. writes the case status record (`CaseMoveLedger`), with the performer, the
   comment and the flow node when a flow moved the case;
2. creates the new status's checklist tasks once (REQ-STE-01, -02);
3. dispatches the edge's `automaticActions` through `SideEffectDispatcher`;
4. returns the partial outcome REQ-STE-14 already reports when an action failed.

Closing (REQ-STE-12, -13: result, end date, archival future) stays where it is
today, in the save-path listeners on the case.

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

## D-7 Order of work

1. Build `CaseEdgeGuard` and `CaseMoveEffects` and make `CaseActionProvider`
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
| `Lifecycle/LifecycleRegistrar` | builds the provider | registers `CaseEdgeGuard` and `CaseMoveEffects` instead |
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
