# Tasks: inspection-checklists-onto-task

Opened 10 Oct 2026 by build lane L5 for `dossiq-duplication-to-abstractions`
task 3.2. The five steps of `tenancy-onto-openregister-organisation`, one
checkbox each.

Step 3 was decided on 10 Oct 2026 (decision 175); the change now carries its
delta specs and validates strictly.

## The five steps

- [x] 1 **Pin.** Every reader and writer of the seven schemas has a test that
      fails when its behaviour changes:
      `tests/Unit/Service/ChecklistServiceTest.php`,
      `tests/Unit/Service/InspectionChecklistServiceTest.php`,
      `tests/Unit/Controller/InspectionChecklistControllerTest.php`,
      `tests/Unit/Listener/ChecklistRunImmutabilityListenerTest.php` and, for
      the portal's collections and its `submitChecklistRun` write,
      `testInspectorContributionShape` plus the field-drift test in
      `tests/Unit/Portal/PortalContributionProviderTest.php`. The mobile store
      `src/store/modules/inspection.js` (stack A) and the template seed
      `lib/Repair/Vth/VthChecklistSeeder.php` (stack B) had none. Added 10 Oct
      2026: `tests/vitest/inspectionStore.spec.js` and
      `tests/Unit/Repair/Vth/VthChecklistSeederTest.php`. Mutation-checked:
      dropping the `nvt` term from the result rule reddened one store test of
      eight, and reading the slug from the body instead of `@self` reddened
      one seeder test of six.
- [x] 2 **Map.** Done 10 Oct 2026, written up in the proposal under "What the
      map found". Three stacks, seven schemas. The run maps onto `Task`; the
      template and its typed items do not. Five decisions came out of it
      (3a to 3e).
- [x] 3 **Decide.** Decision 175 (Q-dossiq-L5-3, option 1). Written into the
      proposal, `design.md` (D1 to D7) and three delta specs.
- [x] 4 **Move.** Three pull requests, in this order (design D7). All four sub-tasks merged; 4.4 live 7/7 on 3 Dec 2026.
  - [x] 4.1 Template fold. Item `id`, `weight`, `parent` and template
        `legacyRef` on `inspectionChecklistTemplate` (1.1.0, both registers,
        digests recorded); repair step `FoldInspectionChecklistTemplates`
        (post-migration, exempt from install with its reason) with
        `tests/Unit/Repair/FoldInspectionChecklistTemplatesTest.php`; the
        mapping in `lib/Service/Inspection/InspectionTemplateMapper.php`
        (`tests/Unit/Service/Inspection/InspectionTemplateMapperTest.php`);
        `InspectionChecklistService` reads and writes the template schema and
        keeps the settings editor's flat shape, so `ChecklistsTab.vue` is
        unchanged (two new cases in `InspectionChecklistServiceTest`); the
        store reads `inspectionChecklistTemplate`, flattening sections
        (`tests/vitest/inspectionStore.spec.js`), and `src/store/store.js`
        registers the type: the panel's template read threw "not registered"
        before. The store's own template writes had no caller and are gone.
  - [x] 4.2 Runs onto Task. `lib/Service/Inspection/InspectionRunService.php`
        creates one `inspection` task (template, version, snapshot,
        metadata `location`/`capturedOffline`/`capturedAt`/`inspection`;
        `syncState` is not stored) and completes it with responses, evidence
        and the outcome; a run that breaks the photo or required gate writes
        nothing. `InspectionAnswers` normalises stack A, C and native answers
        onto ja/nee/nvt and holds the one outcome rule. Both VTH result
        endpoints go through it (`InspectionChecklistController`; the old
        `submitResult`/`getResultsForCase` and their helpers are gone from
        `InspectionChecklistService`). The store submits and reads through
        those endpoints and the panel names items by `id`. Repair step
        `CarryInspectionRunsOntoTasks` imports every `inspectieRapport`,
        `inspectionChecklistRun` and `inspectionResult` once, keyed on
        `metadata.legacyRef` (mapping in `InspectionRunCarryOver`). Tests:
        `InspectionRunServiceTest`, `InspectionAnswersTest`,
        `InspectionRunCarryOverTest`, `CarryInspectionRunsOntoTasksTest`,
        the updated controller test and `inspectionStore.spec.js`; e2e: two
        new tests in `tests/e2e/vth-inspection-result-authz.spec.ts`, whose
        fixture now seeds a template (written, live pass per decision 139).
  - [x] 4.2b The offline field-inspection leaf (nextcloud-vue builtin,
        configured in `src/main.js`) replays results as object creates on
        `checklistResult` and reads `inspectionChecklist` with a flat
        `items[].questionId` shape. It needs a nextcloud-vue change (decision
        156: build it there): read items from template sections, and replay a
        finished checklist to a configured endpoint (dossiq's
        `POST /api/vth/cases/{id}/inspection-result`) instead of an object
        create. Then repoint `referenceSchema` and drop `checklistResult`.
        Done 17 Nov 2026: the nextcloud-vue half had shipped (2.181.0:
        `sectionsField`, `item*Field`, `itemTypeMap`, `photoRequired*`,
        `resultEndpoint`). dossiq's mapping is
        `src/utils/fieldInspectionConfig.js`: templates from
        `inspectionChecklistTemplate` sections keyed by item `id`, and a
        finished run replayed as one POST to
        `/api/cases/{caseRef}/checklist-results` (`checklistId`, `inspection`,
        `items[]` of `itemId`/`value`/`photos`), so it lands as a completed
        inspection task through the same gates; `checklistResult` is no
        longer written. Repair step `RepointFieldInspectionTemplates` points a
        planned `fieldInspection` that still names an older checklist at the
        template folded from it; `CarryInspectionRunsOntoTasks` now also
        carries the `checklistResult` rows the leaf queued before, onto the
        case and inspector of their planned inspection. Tests:
        `tests/vitest/fieldInspectionConfig.spec.js` (runs the mapping
        through the leaf's own template reader and submission builder),
        `mainBoot.spec.js`, `RepointFieldInspectionTemplatesTest`, and new
        cases in `InspectionRunCarryOverTest` and
        `CarryInspectionRunsOntoTasksTest`. The `if_no` photo gate depends on
        the answer, which the leaf cannot express, so the server's gate
        decides it on replay. Not run on a device yet (4.4).
  - [x] 4.3 Portal inspector on OpenRegister's portal task seam: external
        runs as `performerType: external` tasks; a dossiq endpoint action
        completes one after checking the stored party reference. Done 17 Nov
        2026: `POST /api/cases/{id}/checklist-runs/external`
        (`ExternalInspectionRunController`, case mutation guard first) creates
        an open `inspection` task with `performerType: external`, assignee
        `party:<inspectorRef>`, the frozen template and
        `metadata.completeVia = {app: dossiq, action: completeChecklistTask}`,
        so OpenRegister refuses any other completion and portaliq's task list
        opens dossiq's form. The inspector contribution declares the endpoint
        action `completeChecklistTask` (`taskField: taskId`);
        `POST /api/portal/inspectie/checklist` (`PortalInspectionController`,
        assertion and `inspector` audience first) lands in
        `ExternalInspectionRunService::complete()`, which compares the task's
        stored kind, performer type and party reference with the assertion's
        subject (404 otherwise), checks the answers against the snapshot (422)
        and completes through `PortalTaskService::complete(viaApp: dossiq)`.
        File ids a portal party names are dropped from its answers, so an item
        whose photo gate needs a photo is refused until the portal action
        carries uploads. Tests: `ExternalInspectionRunServiceTest`,
        `ExternalInspectionRunControllerTest`, `PortalInspectionControllerTest`,
        the inspector case of `PortalContributionProviderTest`. The
        collections and `submitChecklistRun` retire in step 5. One answer per
        item (30 Nov 2026): the task also carries `metadata.checklist`
        (`{field: responses, items: [{itemId, label, kind, required,
        choices?, helpText?}]}`, `ChecklistTaskItems`, kinds yes_no_na,
        number, choice, text; weights and photo gates stay in dossiq), which
        portaliq draws as one answer per item (portaliq change
        a-task-opens-the-app-action-that-completes-it 2.1). Tests:
        `ChecklistTaskItemsTest`, `ExternalInspectionRunServiceTest`.
  - [x] 4.4 Live pass (decision 139).
    - 29 Nov 2026, sandbox (NC 34.0.6, PostgreSQL 16, OpenRegister main 232b9774, dossiq development, VTH 1.4.1): `vth-inspection-result-authz.spec.ts` 5/7, then 7/7 after two app reds fixed in this PR: the template was read under the submitter's rights (the case's assignee outside every group got 422 "Unknown checklist template"), and `TaskService::complete(...)` no longer exists in OpenRegister (now `completeWithAnswer()` with a `TaskAnswer`). Not ticked: the offline leaf has not run on a device yet, and `packages/vth.spec.ts` "an administrator finds the six VTH case types, both handhaving routes and the checklists" is red before its checklist half: the case type page no longer names its flows by title (Versions shows the workflow descriptions only), which belongs to vth-workflow-templates.
    - 3 Dec 2026 (helper-dossiq-2), sandbox (NC 34.0.6, PostgreSQL 16, php -S, OpenRegister main c9ebbcb5, dossiq development 6a86e196 on nextcloud-vue 2.311.0, VTH 1.4.1, seeded by `tests/e2e/ci-seed.sh`): `vth-inspection-result-authz.spec.ts` 7/7. The device half is settled by where the inspector actually works offline. The field-inspection leaf registered in `src/main.js` is reachable from no dossiq screen: the case sidebar runs with `useRegistry=false` (`src/App.vue`) and no page places an `integration` widget for `field-inspection`. So there is no device run of it to make. The inspector's offline path is the Field inspection page's checklist-run widget with `keepOffline` (`src/manifest.d/72-field-inspection.json`, nextcloud-vue#2705, released in 2.302.0). It ran live with the connection cut on 3 Dec: an answer kept on the device, the run's response written on reconnect (capability-rows-say-the-whole-capability 1.24, row 16.2). `packages/vth.spec.ts`'s red half (flows named by title on the case type page) belongs to vth-workflow-templates, not here. For step 5: the leaf's registration and `fieldInspectionConfig.js` can go with the schemas it retires, since no screen mounts it.
- [x] 5 **Remove.** One release after step 4. Retire the six schemas and `checklistResult`, the
      immutability listener, the stack C template paths and the portal
      collections. The test for "gone" is the one in the umbrella's task 5.2:
      no slug as a string a store is asked for in `lib`, `src` or `appinfo`.
  - 3 Dec 2026 (helper-dossiq-2): not yet. Design D7: the six schemas' rows go when the schemas are undeclared, so the
    carry-over (`CarryInspectionRunsOntoTasks`, `FoldInspectionChecklistTemplates`, `RepointFieldInspectionTemplates`)
    must have run on every instance first. The first published release that carries step 4 on the beta channel is
    v0.4.77-beta.20261203125619 (3 Dec; the previous beta is v0.4.53, 15 Oct, before step 4), and the stable channel
    is still v0.4.0. Step 5 becomes due once a beta after v0.4.77 has shipped.
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, dossiq development 1ced3477, OpenRegister main 9b45fde8, zuiddrecht example set, 94 cases): the carry-over ran: `CarryInspectionRunsOntoTasks` 3 carried, 0 failed; `FoldInspectionChecklistTemplates` 0 left for a person; `RepointFieldInspectionTemplates` 3 already on a template, 0 left. The six inspection schemas and checklistResult hold 0 rows. The removal is handed back to a cloud lane.
  - 7 Dec 2026 (helper-filinq-1, overflow, development 1f360363): not a removal alone yet. Three readers still ask a store for the retiring slugs, so undeclaring the schemas breaks them: (1) `src/manifest.json` CaseDetail widget `case-inspection-checklist` (type `checklist-run`) reads `inspectionChecklistRun` by `case`, and `src/manifest.d/72-field-inspection.json` (board DqInspection) places the run in its middle device frame; (2) page `LhsRecommendationDetail` resolves two side-column fields and its source widget against `inspectieRapport`, and deep links 41-43 name `inspectieRapport`, `inspectionChecklistRun`, `inspectionResult`; (3) the zuiddrecht example set (`zuiddrecht.json`, `zuiddrecht.d/64-inspection-conflict.json`) still seeds `inspectionChecklistRun`/`inspectieRapport` rows, which is why the laptop's carry-over found 3 to carry. Before step 5: the case widget and the field-inspection frame read the `inspection` Task (its `responses` and `metadata`) instead of the run, against board DqInspection; the LHS page reads the task; the example set seeds inspection tasks. Then the six schemas, `checklistResult`, `ChecklistRunImmutabilityListener`, the stack C paths, the portal's `inspectieRapporten`/`checklistRuns`/`submitChecklistRun`, the deep links and the carry-over repair steps go in one PR.
  - 26 Dec 2026 (rc-4, story dossiq#10450): reader (3) is done. The zuiddrecht example set seeds no `inspectieRapport` or `inspectionChecklistRun` row. Jamal's Molenweg 4 report is the completed `inspection` task `inspectie-molenweg-4` (answers in `responses`, location in `metadata`, `legacyRef` `inspectieRapport/inspectierapport-molenweg-4`). A half-answered run (Esra's terrace run, Pieter's fire-safety run) is not seeded: the device holds it (design D3), so the set no longer shows one. The Molenweg 4 advice no longer names an inspection, because an object cannot quote a task of the same fragment; its violation card shows the latest inspection run of its case (`ViolationFacts`). The outbox rows and the conflict record name `task` as their target. The field-inspection frame (board DqInspection) still reads a run on the device for Pieter, which stays reader (1) above.
  - 16 Dec 2026 (b-learniq, lease help-dossiq-inspection-checklists-onto-task): two of the three readers moved off the run schemas, step 5 itself still open.
    (1) The case page's `case-inspection-checklist` reads the template the case type names (`inspectionChecklistTemplate`,
    `id` = `@context.caseType.inspectionChecklist`) and, with nextcloud-vue's `answersOnFinish` (nextcloud-vue#3245,
    change checklist-run-sends-answers-on-finish), holds every answer until Finish, which posts them all to
    `POST /api/cases/{id}/checklist-results` with `checklistId`: the run becomes one completed task, as D2-D4 say. Items are
    named by `order`; `InspectionAnswers::keyedTo()` moves them onto the template's item key (`id`, else `order`), and the
    answer shape `{questionId, value, note, location}` is read beside the older ones. No photos yet in this mode, so an
    item whose photo rule needs one is refused with its reason (as the portal inspector's run).
    (2) The LHS advice page's violation card (`GET /api/lhs/recommendations/{id}/violation`, `ViolationFacts`) reads the
    run the advice names through `InspectionRunService::runOfCase()` (task uuid, or the older inspectieRapport uuid it was
    carried from via `legacyRef`), and only falls back to the report schema for a report never carried; the fallback goes
    with the removal. Its two side-card "Inspection" rows still resolve `inspectieRapport` and go with the removal PR.
    Still before the removal: the Field inspection page's middle frame (DqInspection) and its sync frame (`syncQueue` /
    `conflictRecord` naming `inspectionChecklistRun`) and the zuiddrecht set's in-progress runs, whose half-answered state
    has no server record in the task model (D3: the device holds it); the side-card rows; the deep links; then the
    schemas, the listener, the stack C paths and the portal collections in one PR.
  - 26 Dec 2026 (ag-7): step 5 split into dossiq#10449 (the LHS advice page), #10450 (the zuiddrecht example set) and #10451 (the removal). The Field inspection page is gone from main, so the DqInspection frames are no longer a reader. dossiq#10449: the two side-card "Inspection" rows of `LhsRecommendationDetail` that resolved `inspectieRapport` are gone; the violation card shows the inspection through the violation endpoint, which reads the task (`tests/vitest/lhsAdviceInspection.spec.js`). Left before the removal: the example set (#10450). The three deep links go with the removal, since rows not yet carried over still need them.
  - 29 Dec 2026 (ag-8, story dossiq#10451): removed. Step 4 shipped on the beta channel (v0.5.0-beta.2 and later), so the six schemas and `checklistResult` are undeclared in both registers and the offline fragment, with the mock register's seed rows and their schema version digests. `ChecklistRunImmutabilityListener` and its registrations, the portal's `inspectieRapporten`, `checklistRuns` and `submitChecklistRun`, the three deep links, dossiq's field-inspection leaf mapping (`fieldInspectionConfig.js`), the settings keys of the report, checklist and run schemas, the violation card's report fallback and the three carry-over repair steps with their helpers are gone. No slug of a retired schema is asked of a store in `lib`, `src` or `appinfo`; the template mapper keeps reading `legacyRef` strings.
