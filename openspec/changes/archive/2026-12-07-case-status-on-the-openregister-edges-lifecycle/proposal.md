# A case's status moves on OpenRegister's edges lifecycle

## Why

A case's status still moves through dossiq's own engine. The `case` schema's
`x-openregister-lifecycle` block names `provider: CaseActionProvider`, and that
provider hands every move to `StatusTransitionService` (797 lines) and the
`lib/Service/Transitions/` cluster around it. OpenRegister can only trust what
the provider says; it cannot promise its save path enforces the case type's
routes.

`StatusTransitionService` and `BulkStatusTransitionService` are the last paths
on ADR-005's sunset list (`gate-23-exceptions-retired` task 3.1, due before
2027-01-31). When ADR-005 expires, gate 23 counts them again and development
turns red without a code change.

OpenRegister now has the mode this needs: `edges`, archived on 6 December 2026
as `lifecycle-edges-read-from-a-definition-object` (openregister#12804 to
#12827). It reads a route list from a related definition object and runs every
edge as an ordinary transition: authorization, `requires` guard, `actions[]`,
the save-path listeners and the audit row. A case type's published
`workflowTemplate` is exactly such a definition.

## What changes

- The `case` schema's lifecycle block switches from `provider` to `edges` over
  `workflowTemplate`: `list: transitions`, `from: fromStatus`, `to: toStatus`,
  `label: label`.
- dossiq's per-edge checks become ONE OpenRegister guard,
  `OCA\Dossiq\Lifecycle\CaseEdgeGuard`. It reads the edge by its id from the
  case's own template and runs what `StatusTransitionService` runs today before a
  move: roles and routing rule, `requiresSettled`, `notPerformedBy`, the typed
  guards (checklist, required field, required document, role, capacity, ...).
- dossiq's work around the move splits by when it may happen (design D-3): an
  OpenRegister lifecycle action, `OCA\Dossiq\Lifecycle\CaseMoveStamp`, writes
  onto the case before the save (result, end date, archival future, the
  status's declared stamps); a listener on OpenRegister's
  `ObjectTransitionedEvent`, `CaseMoveEffects`, does the rest after the commit:
  the status clock, the case status record, the checklist tasks of the new
  status and the edge's `automaticActions` through the existing
  `SideEffectDispatcher`, with the partial outcome REQ-STE-14 already promises.
- `StatusTransitionController`, `CaseLifecycleController`, the bulk action and
  the MCP case tools call OpenRegister's `TransitionEngine` instead of
  `StatusTransitionService`.
- `StatusTransitionService`, `StatusTransitionServiceInterface`,
  `CaseActionProvider` and the classes only they use are deleted, and ADR-005
  drops their paths.

## What OpenRegister must add first

Two gaps in the edges mode, both small, both generic. They are one OpenRegister
change, `lifecycle-edges-pin-and-defaults`:

1. **Pin.** A case names the exact template version it runs on
   (`case.workflowTemplate`); `WorkflowTemplateLoader::getTemplateForCase()`
   reads that pin first and only falls back to the case type's active default
   route. The edges block matches on data properties only. It needs an optional
   `pin`: an object property holding the definition's id, read before `match`.
2. **Defaults.** `requires` and `actions` are per-edge keys. dossiq's stored
   templates carry neither, and published templates are immutable. The block
   needs optional `defaults`: constant values for edge keys an edge does not set.

## What does not change

- The template shape. `transitions` stays a JSON-encoded string with
  `fromStatus`, `toStatus`, `guards`, `automaticActions` and the V1.3
  declarations. Authors change nothing.
- What a handler sees. The offered moves, their withheld reasons and
  explanations, and the refusals keep their wording (REQ-TRD-01 to -03,
  REQ-STE-11 to -14, REQ-STE-40 to -42).
- The voorstel, bezwaar and decision lifecycles, already on OpenRegister.

## Impact

- dossiq: `lib/Settings/dossiq_register.json` (case lifecycle block),
  `lib/Lifecycle/` (new guard and action, provider removed),
  `lib/Service/Transitions/` (callers repointed, engine-only classes removed),
  `lib/Controller/StatusTransitionController.php`,
  `lib/Controller/CaseLifecycleController.php`,
  `lib/BulkAction/TransitionCasesAction.php`, `lib/Service/Mcp/CaseTools.php`,
  `lib/Service/ContractBindings.php`, `docs/adr/` (ADR-005).
- OpenRegister: the `lifecycle-edges-pin-and-defaults` change above.
- Data: none migrated. A measurement on the live instances confirms each case
  resolves to exactly one template (task 1.2), because OpenRegister refuses a
  move when a case matches none or two.
