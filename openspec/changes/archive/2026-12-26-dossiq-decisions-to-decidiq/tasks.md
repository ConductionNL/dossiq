# Tasks — dossiq drops its own decision functionality

## Phase 1: Audit (done in this change)

- [x] Audit every decision-shaped item in lib/, lib/Settings and src/; classify A/B/C/BLOCKED with evidence (design.md sections 1-4).
- [x] Measure decidiq's capability per item against the running seam (design.md section 6).

## Phase 2: Category B, implemented now

- [x] Remove `src/components/tabs/CaseDecisionsTab.vue` and its `registry.js` + `customComponents.js` entries.
- [x] Remove `src/dialogs/VoorstelCreateDialog.vue`.
- [x] Mark the `decisionTable` schema and the DMN service/controller deprecated, retirement blocked on openregister `flow-decision-tables`.
- [x] Add `tests/Unit/Service/LocalDecisionAuthoringTest.php`: closed reason-bearing allowlists for decision-schema writers and `DecisionTableEvaluator` consumers; a new match fails.
- [x] Verify no e2e spec, vitest suite or manifest references the removed components (grep before removal; suites green after).

## Phase 3: Quality

- [x] eslint + vitest green after the UI removals.
- [x] PHP analyzers individually (phpcs, phpstan, psalm; phpmd per subdir) green on the touched files.
- [x] hydra gates `--scope-to-diff` with 0 FAIL on the diff.

## Phase 4: Blocked retirements (do NOT check these off here)

> **Re-verified 2026-09-10: the openregister half of the first bullet has
> LANDED, so that bullet is unblocked and merely unstarted.**
> `ConductionNL/openregister` `development` carries
> `lib/Service/Flow/Nodes/DecisionTableNode.php` and registers it in
> `lib/Listener/FlowNodeRegistrationListener.php` (constructor-injected as
> `$decisionTable`). Read out of the code rather than off the change's tasks
> file, which is also 14 of 14 ticked; the change simply has not been
> archived yet, which is why a listing of open changes still shows it.
> The retirement itself is nine deletions across a schema, a service, a
> controller with five routes, a handler, a flow node, a Vue tab, a command
> and a migrator, so it wants its own PR and its own e2e run.
> The SECOND bullet is unchanged and still blocked on decidiq.

- [x] Waiting on Q-dossiq-L6-4 (open, 10 Oct): OpenRegister's step carries the table inline and has no store for named tables, while the admin tab, `RetiredNodeTranslator` and the VTH LHS lookup still read stored rows. Retire the DMN stack (schema `decisionTable`, `DecisionTableService`, `DecisionTableController` + 5 `/api/decisions` routes, `EvaluateDecisionHandler`, `DossiqTxEvaluateDecisionNode`, `DecisionTablesTab.vue`, `MigrateLhsToDecisionTablesCommand`, `LhsMatrixDecisionTableMigrator`) and shrink the test's DMN allowlist to empty.
  - Re-read 5 Dec 2026 (dossiq-3, development a5b47ca6): the premise is gone. OpenRegister now stores named tables (`decision-tables` register, `DecisionTableStore`, openregister stored-decision-tables 1.1-1.4, step `tableRef`), and decision-tables-live-in-openregister (archived 20 Nov) moved dossiq onto it: `DecisionTableService`, `DecisionTableController` and its routes, `DecisionTablesTab.vue`, `EvaluateDecisionHandler` and `DossiqTxEvaluateDecisionNode` are gone; the admin tab, `RetiredNodeTranslator` (`tableRef`) and the LHS lookup go through `Dmn\StoredDecisionTables`. `MigrateLhsToDecisionTablesCommand` and `LhsMatrixDecisionTableMigrator` stay: they now write into OpenRegister's register, so they are the live LHS projection, not the old stack.
  - Left: the `decisionTable` schema (`register.d/95-dmn-decision-tables.json`, the `99-decision-advice.json` reference, `SchemaSlugMap`) and the repair `MoveDecisionTablesToOpenRegister` that reads it. It still holds the rows the repair could not move (decision-tables-live-in-openregister proposal: "retiring it is a later step"). Blocked on a drain: a person records that the repair reports nothing left on the live instances, then the schema and the repair go in one PR.
  - Moved out 26 Dec 2026 (bb-7): that last step is its own story, dossiq#10473, so this change can be archived. Everything else in this bullet is done.
- [x] (decidiq ships `woo-decision` in `DecisionTypeRegistry::DEFAULT_TYPES` since decision-types-as-configuration) add `woo-decision` to `DecisionIntegrationService::ALLOWED_TYPES` (and its pinned schema enum homes), then repoint `AssessedDecision`'s raise through the delegation seam; the assembly and Art. 5.1/5.2 guard stay.

## Phase 5: Ruben's calls (grey areas, design.md section 3)

Answered 10 Oct (Q-dossiq-L6-1, decision 159): keep all four as the design
proposes. Nothing is retired by these answers.

- [x] DECISION C-2: parafering runtime stays a local administrative-law record (keep for now). A move to decidiq's approval-route engine would be its own change in both apps.
- [x] DECISION C-3: DROP/LVBB publication mechanics stay in dossiq (REQ-DCDH-007 leaves side effects to the caller). `BesluitPublicatiePanel.vue` stays in place, unmounted.
- [x] DECISION C-1/C-4/C-8: the outcome stored on the case is case data, kept. `BesluitMaterialisationService` stays the only writer, as `LocalDecisionAuthoringTest` already pins.
- [x] DECISION C-9: the bvw templates keep seeding what stays local (the parafering steps and the publish action), since C-2 and C-3 keep both.
