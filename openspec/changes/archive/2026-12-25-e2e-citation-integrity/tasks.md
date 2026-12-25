# Tasks: repair the misleading e2e citations, worst first

**Ruled 2026-09-11 by Ruben: repair all 149, not only the safety-relevant ones.** The audit offered a safety-first subset as the cheaper option and it was declined, so groups 1 through 5 are all in scope. Group order still holds, because it orders by what a false proof costs.

**This change measured; the repair is running against it.** Each row below names citations by their `audit.csv` line, so the fix can be checked against the verdict that produced it.

## Execution, started 2026-09-11

Group 1 went out in three parallel streams, split by file so that no two touch the same spec file:

- `spec-coverage/deelzaak-support.spec.ts` and `spec-coverage/document-zaakdossier.spec.ts` (10 citations, rows 1.4 to 1.8 and 1.13)
- `spec-coverage/handler-vervanging-waarneming.spec.ts` and `spec-coverage/admin-settings.spec.ts` (8 citations, rows 1.1, 1.2, 1.3 and 1.12)
- the six scattered singletons (rows 1.9 to 1.11 and the `case-hours-leaf` line in 3.4)

Group 5's anchor defect went out beside them, as a change to the gate rather than to this repo. See the note under group 5.

Ordering is by what a false proof costs, not by how easy the fix is. Group 1 holds citations that read as evidence that a protection works. A reviewer who sees `@e2e …#self-substitution-is-rejected` on a green suite concludes the validation holds; nothing in the suite says it does. Group 2 holds the rest of the smoke, group 3 the partials, group 4 the broken anchors, group 5 the structural defects that let all of it through.

Two rules apply throughout.

**Make it true or take it down. Never leave a third state.** A citation whose test cannot be made to prove its scenario belongs either on a new test that does, or on the spec as a reason-bearing `@e2e exclude`. It does not belong on a page-load test with a comment explaining why.

**Watch every repaired test fail before calling it repaired.** Break the requirement, confirm the test reddens, restore. A guard test that has never been seen red is the defect this audit measured, one layer up.

## 1. Safety-relevant false proofs (23 citations: 12 smoke, 11 partial)

These say a refusal, a permission or a guard is proven. None of them prove one.

- [x] 1.1 `admin-settings#regular-users-cannot-access-admin-settings`. The scenario names a regular non-admin user and requires HTTP 403. The test probes anonymous (`storageState: undefined`) and asserts `not.toBe(200)`. Rewrite against an authenticated non-admin principal and assert 403 exactly. An anonymous 401 proves nothing about a logged-in user, which is the case the scenario is about. Keep an anonymous probe as a second test if it is wanted, but it does not carry this anchor.
      **Proven live 2026-11-25** (sandbox Nextcloud 34 + MariaDB, OpenRegister main, dossiq development, seeded by
      `tests/e2e/ci-seed.sh`). The rewrite from #2476 (a signed-in `e2euser`, named by whoami, with a
      `/settings/user` 200 control, asserting 403 exactly) passes. Watched red: with the dossiq admin setting
      delegated to a group holding `e2euser` (`occ admin-delegation:add 'OCA\Dossiq\Settings\AdminSettings' <group>`)
      it fails with `Expected: 403, Received: 200`; delegation removed after. The sibling
      `#admin-settings-page-is-accessible` test in the same file looked for a "Case Type Management" heading on the
      first tab and was red on a page that does what the scenario asks: AdminRoot.vue is tabbed, and both sections the
      scenario names ("Case type management", "ZGW API connection") sit on the Advanced tab. It now names the page
      by its title, opens Advanced and asserts both sections; renaming the section in the served bundle turns it red.
- [x] 1.2 `handler-vervanging-waarneming#self-substitution-is-rejected`. Submit a substitution naming the same user as absentee and substitute. Assert the validation error and that no `substitution` object was created. The current test opens the form and reads its labels.
      **Proven live 2026-11-25** (same sandbox as 1.1). The test from #2476 posts the same user as absentee and
      substitute, asserts the 400 naming the rule and that no substitution row was written; green. Watched red with
      the equality check in `SubstitutionValidator::assertIdentities()` disabled: `Expected: 400, Received: 201`.
- [x] 1.3 `handler-vervanging-waarneming#bulk-reassignment-is-coordinator-only`. Probe with a user who does not hold the coordinator role and assert the refusal. Asserting the button is visible to an authorised user is the wrong half of the scenario.
      **Proven live 2026-11-25.** The execute half probed `/api/reassignments/execute`, a route #2832 removed: it
      answered 404 to everyone, so the 403 assertion was red on a correct build and would have stayed meaningless on a
      broken one. Since #2832 the execute is `POST /api/substitutions/release-caseload` (with a written reason), and
      the test now probes that route; the preview half, the nothing-moved check and the coordinator control are
      unchanged. Green; watched red with `SubstitutionController::coordinatorRefusal()`'s coordinator check disabled
      (`Expected: 403, Received: 500`, the release itself then failed for the seeded user).
      FOUND, not fixed here: `src/modals/BulkReassignModal.vue` still executes through
      `substitutionApi.executeReassignment()`, which posts to the removed `/api/reassignments/execute`, so the
      coordinator's bulk reassign in the substitution admin answers 404. Its replacement asks for a written reason and
      commits the previewed bulk job through OpenRegister's commit route (D-6), which is UI work for its own change.
- [x] 1.4 `deelzaak-support`, three refusals on one test: `#sub-case-of-sub-case-is-prohibited`, `#sub-case-creation-blocked-when-parent-case-is-closed`, `#sub-case-creation-blocked-when-parent-has-no-sub-case-types`. Each needs its own fixture (a sub-case, a closed case, a parent with no sub-case types) and an assertion that the Create sub-case control is absent. The present test treats "button absent" as one acceptable outcome of a happy path and returns, so a wrongly visible button passes.
      **Proven live 2026-11-25.** The three refusals each have their own fixture and test (#2489 and later): an
      empty `subCaseTypes` allow-list, a closed parent and a parent that is itself a sub-case are refused by
      `POST /api/deelzaken/validate` and show no Create control. All three green; all three red with
      `SubCaseService::parentRefusal()` answering no reason ("must be refused by the server"). Before they could run,
      every leg of the file was red on two suite defects, fixed here: (1) sub-cases were seeded with a non-initial
      status, which OpenRegister main refuses at create (422 "A new object starts in ..."), so the child is now
      created in its initial state and then moved to the run's status; (2) the sub-cases section is on the Related
      tab, which REQ-CDV-16 folds into the strip's overflow menu, and the shared `openCaseTab` helper looked for a
      `.cn-tabs__more` button the strip no longer draws (it is an NcActions toggle labelled Actions), so it now
      accepts both.
      Fixed in the app on the way: the full profile's `case-sub-cases` Status column printed the status id,
      truncated ("689fcd5c..."), not its name; it now uses the `statusTypeName` formatter the simple profile and the
      other case lists already use.
      The trail legs (`#sub-case-shows-its-parent-in-the-trail`, `#top-level-case-has-no-parent-in-the-trail`; the
      anchors followed the renamed scenarios) looked for the parent's title in the Related section and for a
      `nav[aria-label="breadcrumb"]` no page renders, so the top-level leg passed on any page. Both now read the trail
      under the title crumb by crumb; green, and red with the trail's parent crumb broken in the served bundle.
      `#create-sub-case-from-parent-case-detail` was red: the dialog said "No allowed sub-case types" for an allowed
      parent because the list widget forwards the createAction's `parentCase: "@objectId"` unresolved, and the modal
      read a case called `@objectId`. Fixed in the modal (#6964, it takes the case on screen for an unresolved
      token); green live after the fix.
      Flaky, group 2: `#sub-case-counts-batch-loaded-per-page` saw 3 count requests in one of three runs (limit 2).
- [x] 1.5 `deelzaak-support#case-without-sub-case-type-support-hides-section`. The assertion is `expect(hasTable || hasEmpty).toBeTruthy()`, which requires the section to render. The requirement is that it must not. Invert it against a case type without sub-case support. The spec body says the feature is unimplemented, in which case the honest repair is `@e2e exclude` on the scenario with that reason, not a test.
      **Settled:** the scenario carries a reason-bearing `@e2e exclude` (the section renders on every case and
      shows its empty state; no conditional visibility exists to hide it), which is the repair this row names when
      the feature is not built. Nothing cites it any more.
- [x] 1.6 `deelzaak-support#delete-parent-case-with-sub-cases-shows-warning` and `#delete-case-without-sub-cases-proceeds-normally`. The orphan warning is asserted inside `if ((await warning.count()) > 0)`, so a missing warning passes; the sibling auto-dismisses dialogs and falls back to the no-500 check. Seed both fixtures, assert the two dialogs differ, and assert `parentCase` is nulled on the orphans.
      **Settled:** both delete scenarios left `openspec/specs/deelzaak-support/spec.md` with the archival rule (a case
      is not deleted, cases-are-archival-no-delete), and their tests went with them; nothing cites them.
- [x] 1.7 `document-zaakdossier`, four citations on unconditionally fixme'd tests: `#req-zak-005a` (dialog must not close before required fields), `#req-zak-005c` (executable uploads blocked by extension and magic bytes), `#req-zak-006b` (restore disabled on definitief), `#req-zak-008c` (per-document bulk result). The tests are blocked on a seeded case fixture (#764). Until that fixture exists, these anchors are claims nothing backs: move them to `@e2e exclude` naming #764, or land the fixture. The upload guard is the one to land first.
  - Done 2026-11-29 (help-dossiq-3), live on NC 34.0.6 + MariaDB, OpenRegister main: `#req-zak-005c` (executable refused by extension and by magic bytes, 422 and nothing in the register) and `#req-zak-008c` (per-document bulk result, the register agrees) run unfixme'd and pass. `#req-zak-006b` lives in `document-version-restore-final.spec.ts` (row 1.8). `#req-zak-005a` sat on a test asserting the retired flow (a dialog before upload), the opposite of the rewritten scenario, and was red against the app; it now asserts the scenario: the dropped file is stored and listed with no dialog open, its record carries the derived title, and the row's Document properties opens the dialog on that record filled in. Green twice; seen red with the record's title altered as the browser reads it.
- [x] 1.8 `document-zaakdossier#req-zak-006b` again, its second home in `case-documents.spec.ts`. The `toBeDisabled()` check sits in a loop over `restore.count()`, so a panel with zero Restore buttons is green. Assert the button exists before asserting it is disabled.
      **Checked 2026-11-29:** `tests/e2e/case-documents.spec.ts` is no longer in the tree (gone since about 11 Nov), so the loop this row names is gone with it, and REQ-ZAK-006b is now cited by no test at all. The spec's REQ-ZAK-006a exclude and the note in `spec-coverage/document-zaakdossier.spec.ts` still point at that file and its `seedVersionedDocument`. Left open: the scenario needs a new home that seeds a `definitief` document with two versions and asserts the Herstellen buttons exist and are disabled.
      **Tried live 2026-11-29, two findings:** (1) an app bug: the `case-files` leaf opens VersionHistoryPanel with `fileId` alone, so `document.status` was always empty and Restore was never disabled on a final document. Fixed: the panel reads the document from the case's dossier listing by `fileId` (vitest `versionHistoryPanel.spec.js`, red on the old panel). (2) A blocker for the e2e: OpenRegister keeps object folders in the `openregister` system user's home (`home::openregister`, no share to the reader), so `PROPFIND /remote.php/dav/versions/<reader>/versions/<fileId>` answers no versions to the signed-in user and the panel shows "No previous versions" for every dossier file, even after a second write made a version (oc_files_versions holds it). A spec written for this (seed a case, write a file twice through the object files API, PATCH status final, open Versions from the Files row) gets as far as the panel and stops at the empty list. The e2e home waits on the versions being readable by the case's reader; that is an OpenRegister/dossiq storage question, not a test fix.
      **Unblocked 2026-11-29 (decision 29 Nov, option a):** dossiq now reads a case file's versions through its own route, `GET /api/cases/{caseId}/files/{fileId}/versions` (case read access, the file in the case's folder, the restriction guard), asking the versions backend as the file's owner; download and restore go through the same route (restore needs the case's mutation access and the write checks). VersionHistoryPanel calls it instead of the PROPFIND. The e2e home for this row can now be written against that route; the row stays open until it is.
      **Done 2026-11-29 (help-dossiq-3):** new home `tests/e2e/document-version-restore-final.spec.ts`: a case file written three times through OpenRegister's object files API (the reader's DAV has no path to the folder), marked final through `/api/informatieobjecten/bulk/status`, then Versions from the Files row; it counts two version rows and two Restore buttons before asserting each is disabled with "Final documents cannot be modified", and Download stays offered. Writing it found the route answering 503 on every instance: `FileVersionReader` asked the app container `has(IVersionManager)`, which is false for another app's service though `get()` resolves it; it now asks `get()` (unit test red on the old guard). Live (NC 34.0.6 + MariaDB, OpenRegister main): green; seen red with the dossier rows reported as draft to the browser (Restore enabled).
- [x] 1.9 `first-time-setup` REQ-SETUP-PRO-001. The test asserts the wizard's step list does **not** contain `seed` while the cited requirement mandates a `seed` step. This is the only anti-coverage in the set: implementing the cited requirement turns the test red. Settle which of the two is current, then fix the other. Do not fix the test without reading the spec.
      **Settled 2026-09-12 (#2584).** The requirement was the stale half. Measured against
      `src/manifest.json`: the wizard ships `welcome`, `demo-data`, `load-demo-data`,
      `register-check` (a run-action, not config-fields), `dwangsom-secret` and `done`. The
      scenario below it already carried a reason-bearing exclude asking for exactly this
      rewrite. REQ-SETUP-PRO-002 was checked and needed no change: `SetupController::runAction()`
      still answers `seed` and still calls `seedBezwaarBeroepData()`. The step went, the action
      stayed.
- [x] 1.10 `case-types` cycle refusal. The test saves the cyclical parent successfully and asserts only that blueprint traversal terminates. The scenario requires the save to fail with a message naming the cycle. Assert the refusal and the message.
      **Proven live 2026-11-29** (sandbox Nextcloud 34 + MariaDB, OpenRegister main, dossiq development): the scenario's home is now `tests/e2e/case-type-parent-chain.spec.ts` (`setting a parent that descends from the type is refused on save, naming the loop`: the Edit dialog stays open on the refusal, shows `<parent> -> <child> -> <parent>`, no machine code, nothing stored), with the API path in `case-type-authoring-extras.spec.ts`. Both green; with `CaseTypeParentCycleListener::handle()` short-circuited on the instance both went red (the dialog never named the loop; the API save stored the parent), and green again once restored.
- [x] 1.11 `friendly-case-create-form#req-fcf-003`. The test accepts the answer on `case.properties` OR as a `caseProperty` row, so the "never as properties of the case itself" clause cannot fail. If both stores really are live during a transition, the requirement is wrong and should say so; if not, assert the single store.
  - Done: `case-create-form.spec.ts` "files a case with its case type answers" reads the one live store, the case's own `properties` array, and asserts no `caseProperty` row and no dynamic key for this run's case (`f7c9f87c` moved the declaration to `mode: array`; the scenario `#answers-are-stored-on-the-case-not-as-a-dynamic-key` says so). Seen red: live on NC 34 + MariaDB with the answers stripped from the case POST in the browser, "the case type answer should have been written into the case's own `properties` array" (Received 0); green again without the break. The dialog helper now opens the page header's action by testid (the navigation carries a second "New case" button, and the role-and-name match refused in strict mode).
- [x] 1.12 `handler-vervanging-waarneming#scope-limited-substitution-only-routes-matching-items`, `#all-actions-under-a-substitution-are-queryable`, `#timeline-shows-the-substituted-capacity`, `#preview-before-execution`. Four more on the same file, all page-load or affordance-present assertions. This file is the densest cluster in the audit: 9 of 9 citations non-verified, three of its five tests falling back to `test.skip` when a heading fails to appear. Rewrite the file against seeded substitutions or exclude its scenarios with reasons.
      **Proven live 2026-11-25.** All three cited tests (#2476's rewrite against seeded substitutions) are green, each
      watched red under a mutation of the code it guards: the caseTypes scope check in
      `SubstitutedWorkResolver::caseInScope()` answering true (the out-of-scope case is routed), the action list sorted
      newest first in `SubstitutionAuditService::actionsOn()` (order differs), and the coordinator preview answering no
      cases (`Received array: []`). `#timeline-shows-the-substituted-capacity` is a reason-bearing `@e2e exclude` on
      the spec (no call site writes the capacity stamp yet).
      Seen in the same file, outside group 1: `#handler-registers-their-own-substitution` is red on OpenRegister main,
      which refuses a non-admin create on a schema with no authorization block (`User 'E2E Ordinary User' does not have
      permission to 'create' objects in schema 'Substitution'`, served as a 500). Which group may register a
      substitution is an access-control decision, left to Ruben (COORDINATOR-QUEUE).
- [x] 1.13 `document-zaakdossier#req-zak-004a` and `#req-zak-004b` on `cases index renders so a case dossier tab can be opened`. The opening example. The test loads `/cases` and asserts no 500. Neither anchor belongs on it.
      **Settled 2026-11-25.** Both scenarios are reason-bearing `@e2e exclude`s on the spec since the grouped dossier
      view was retired (2026-09-13); the two anchors came off the cases-index smoke test, which stays uncited.
      Seen live in the same file while checking 1.7 (not ticked): `#req-zak-005a` is red because the metadata
      dialog (`.dossier-metadata-dialog`) never appears after a file is chosen, and `#req-zak-008a` is red because the
      dossier ZIP holds only `manifest.csv` and none of the uploaded documents; 005c and 008c are green.

## 2. Remaining smoke (23 citations)

Same repair, lower cost of being wrong. Most cluster on the same tests as group 1, so they come along with those fixes.

- [x] 2.1 The nine unconditionally fixme'd citations: `case-management` REQ-CM-27 and `#scenario-cm-06a-case-info-panel`, `case-email-integration#composer-is-the-leaf-nc-mail…`, `deelzaak-support#case-list-shows-sub-case-count`, `#case-without-sub-cases-has-no-badge`, `#sub-case-counts-batch-loaded-per-page`, `bezwaar-beroep-workflow#…bezwaar-index-shows-only-bezwaar-cases…`, plus `document-zaakdossier#req-zak-004c` and `#req-zak-006a`. A `test.fixme(true, …)` body never runs. Gate-19 already reports this class, so the honest move is to convert each to a spec-side `@e2e exclude` naming its blocking issue until the fixture lands.
  - Done 2026-11-29 (help-dossiq-3): none of the nine sits on a fixme'd body any more. Gone from every test: REQ-CM-27, `composer-is-the-leaf…`, `bezwaar-index-shows-only-bezwaar…`, `#req-zak-004c` and `#req-zak-006a` (the last two are reason-bearing `@e2e exclude`s on the spec; 006b's home is row 1.8). On real tests: `#scenario-cm-06a-case-info-panel` (`workflows/cases-crud.spec.ts`) and the three deelzaak badge citations (`deelzaak-support::…` on "the case list shows a sub-case badge, and only on a parent"). Live (NC 34.0.6 + MariaDB, OpenRegister main) both run, and both are red on real differences, not rot: the info panel shows number, type, priority, confidentiality and registration date but not the title (which is in the page header), and the Cases list's default columns leave out Sub-cases, so no badge and no counts request. Both are for the board pass (DqCase, DqCases). The cm-06a row click now goes to the row's link (`cn-row-link`), which intercepted a click on the title text.
- [x] 2.2 The remaining `document-zaakdossier` smoke: `#req-zak-005b` (per-file progress), `#req-zak-008a` (ZIP manifest and per-type folders). Same seeded-fixture dependency as 1.7.
  - Done 2026-11-29 (help-dossiq-3): `#req-zak-005b` is a reason-bearing `@e2e exclude` on the spec (the files browser shows the per-file progress; shared metadata is asserted under `document-projection`) and no smoke cites it any more. `#req-zak-008a` is the real test "the dossier ZIP carries a manifest row per document and one folder per type"; live it was red, the archive held only `manifest.csv`, because `ZipManifestBuilder` looked every file up in a folder named after its record (the ZGW convention) while a document on the case names its file by `fileId` in the case's folder. It now reads by `fileId` first (unit `testADocumentOnTheCaseIsReadFromItsFileById`, red without the fix), and the e2e passes (NC 34.0.6 + MariaDB, OpenRegister main).
- [x] 2.3 `my-work#scenario-card-and-table-view`, `my-work` (anchorless, `work-navigation.spec.ts`), `add-work-queue#the-queue-holds-unassigned-open-cases`, `gis-integration#cases-on-map-view-renders-the-map-dashboard`, `dashboard#scenario-dash-v1-006a-board-columns-reflect-status-types`, `dashboard#scenario-you-complete-a-task-from-the-row`, `deelzaak-support#top-level-case-has-no-breadcrumb`. Each asserts a shell, a heading or an absent 500. Each needs the one assertion its scenario actually names.
  - Done 2026-11-29 (help-dossiq-3), item by item, live on NC 34.0.6 + MariaDB, OpenRegister main:
    - `my-work#scenario-card-and-table-view` (`pages.spec.ts`): asserts the card/table toggle state and the five table columns. Its sort check read "Urgency" against the line "Now: by urgency."; `expectSort` now matches the label without regard to case. It then stops on a real difference: the table view has no Identifier column (Title, Case type, Status, Deadline), logged for the board pass.
    - `my-work` anchorless in `work-navigation.spec.ts`: that file is gone.
    - `add-work-queue#the-queue-holds-unassigned-open-cases` (`queue.spec.ts`): asserts every row unassigned and open, and fewer rows than `/cases`. Its answer recorder matched `/api/objects/` while OpenRegister serves `/api/v1/objects/`, so it saw no list; now green.
    - `gis-integration#cases-on-map-view-renders-the-map-dashboard`: re-anchored on `#the-case-map-renders-the-cases-index-in-map-view`. Its fixture route had the same `/api/v1/` miss, and it counted only paths while the map draws a point as a pin; it now waits for "2 with an address" and counts one pin and one path. Green twice; seen red with the unlocated case given a location.
    - `dashboard#scenario-dash-v1-006a-board-columns-reflect-status-types` (`workflows/case-lifecycle.spec.ts`): seeds four status types and asserts three columns in order with their counts; green.
    - `dashboard#scenario-you-complete-a-task-from-the-row`: no test cites it; the scenario is a reason-bearing `@e2e exclude`.
    - `deelzaak-support#top-level-case-has-no-breadcrumb`: the scenario is now "Top-level case has no parent in the trail", cited on its describe block, and the test asserts the trail reads exactly All cases / the case's number; green.
- [x] 2.4 `pdok-consumer#…openconnector-absent-surfaces-warning…` and `#…all-six-functions-are-exported…`. The first asserts a mocked 404 echoes its own status. The second asserts two seeded address rows read back and never inspects the shim's exports. A test that asserts its own mock is a tautology; rewrite both to call the shim.
  - Done 2026-11-29 (help-dossiq-3), by the "take it down" branch: there is no shim to call any more. `src/services/pdokService.js` is gone and the spec now requires it gone ("No direct api.pdok.nl reference remains"); the address field is the library's CnAddressSearch. Both citations are already off `spec-coverage/pdok-via-openconnector.spec.ts`, whose tests stay uncited as service-worker and no-api.pdok.nl guards, and `#…all-six-functions-are-exported…` no longer exists in the spec. Left honest, not covered: the scenario "openconnector absent surfaces warning without blocking form" carries neither a citation nor an `@e2e exclude`, so gate-19 reports it uncovered; its home is a dialog with a CnAddressSearch field and the proxy answering 404. The test file's comments still name `tests/vitest/pdokService.spec.js`, which is gone with the shim.

## 3. Remaining partials (70 citations)

The 81 partials less the 11 already in group 1. Right surface, wrong assertion. Cheaper to repair than group 1 because the fixture and the navigation already work; usually one assertion is missing.

- [x] 3.1 Work `audit.csv` filtered to `verdict=partial` and `safety_relevant=no`, file by file, and add the assertion the justification column names. The justification is written to be actionable: "asserts the tab is visible, never reads the count badge the requirement specifies" names the missing line.
      **Re-measured 2026-11-30 on development 851e78d3** (each 2026-09-11 `partial`, `safety_relevant=no` row checked for whether its test still carries the citation): of 70, 35 tests were renamed in a rewrite, 24 citations moved onto another test, 11 still cited. Of those 11, `queue#an-empty-queue-says-so` and `my-work#scenario-card-and-table-view` were already repaired, and three were fixed in this pass: `case-hours-via-humaniq-leaf#no-cross-app-register-query-survives` is now asserted by a manifest search (mutation-checked both ways), and the timer test and `cases-crud` "a seeded case appears as a row" stopped citing scenarios another test proves. The other six are anchorless and credit nothing (5.2). Left open: the 59 renamed or moved rows are counted, not re-read one by one against their new test.
      **Re-read 2026-11-30 (help-dossiq-1), the 30 tests that still carry an anchored citation from those rows**, each against its scenario's THEN/AND: 7 verified, 18 partial, 5 wrong. Fixed and run live (NC 34 + MariaDB, OR main): `case-objects` row now asserts object type and description; the deelzaak roll-up citations moved from the describe block onto the 1/2 and 0/2 tests that seed each shape; `pages.spec.ts` stops citing the vanished `my-work#scenario-card-and-table-view`; `ui-pages` doorlooptijd now asserts its widget grid, and the dashboard (level-1) and doorlooptijd ("Lead time") scenarios are amended to the board and manifest the tests already followed. The two `avg-verwerkingenlogging` citations into `openspec/changes/**` are 6.3's. **Still partial, the worklist for this task:** case-hours tile (figures never compared to a booking; humaniq-only half), case-parties `parties-visible-on-the-case` (role type, exact end date, `#case-roles` in view) and both `assign-a-case-to-a-team` (Team facet count of one), handler-vervanging x3 (notifications to substitute/absentee; own work unchanged, end date in the mark, show/hide toggle).
      **Pass 2026-11-30 (help-stackiq-1), run live (NC 34 + MariaDB, OR main, dossiq development), mutation-checked:** queue `the-queue-narrows-by-case-type` now also asserts the screen (the waiting case of the picked type is drawn; every drawn row is a row of the narrowed answer), and its scenario names the toolbar chips of board DqTeamQueue instead of the retired folder sidebar (queue.spec 4/4); case-map OVERVIEW-01a now draws a routed Point as one marker and a Polygon as one shape, the unlocated case as neither (workflow-operations.spec 6/6). Clustering and auto-fit stay unclaimed in that test. `task-management#view-the-global-task-list` x3: a new test seeds a second page of tasks and asserts the pager, a page of at most `limit` rows and Next asking the inbox for `offset=limit` with other rows drawn; the three tests had gone red on development (column headers now carry their filter button, State/Due/Assignee read Status/Deadline/Case handler, the due cell is a date, the Subject cell adds the case number, the search placeholder and the My tasks lens were renamed, and the nav's global New case was counted as the list's Add) and are green again (task-management.spec 2/2, pages.spec Tasks 2/2). kcc settings pair: one test now drives all four controls the scenario names through one Save and reads each back, so its single citation proves the scenario (kcc-werkplek-zaaksysteem-bridge.spec 1/1). `assign-a-case-to-a-team`, first test: red on a fresh instance, because the `simple` structure profile (the default) draws the case's fields as the Overview's Case details card, not the `case-core` section, and the Team editor is now a group picker; `openCasePanel('data')` accepts either section and the test picks the team by name (case-parties team block 4/4). Still partial: the facet THEN (the rendered Team filter list with its count) stays uncited. Found on the way, red on development before and after: 16 tests in case-detail-kpis-and-tabs, case-identity and case-parties assume the `full` profile's strip (five tabs with Parties, the identity row, the right column); they need the profile set in their setup or the simple board's strip. case-type-create-form two-columns pair: the prose test now asserts each prose field runs from the first column's left edge to the second column's right edge (mutation-checked: 100 px short is red), and the whole file, red on development because the `cn-cta-primary` test id is no longer drawn, opens the dialog by its "New case type" label (5/5). kanban DASH-V1-006f: a new test opens the card menu with its focusable menu button (no `M`), picks the target with the keyboard, has the engine's refusal staged at the transition POST, and asserts the card back in Ontvangen, the stored status unchanged and the refusal said on the board; the board says it in its `role="alert"` line in the engine's words, not a toast, so 006f and 006g now say that (kanban spec 3/3).
      **Pass 2026-11-30 (helper-dossiq-1), run live (NC 34 + MariaDB, OR main, dossiq development), mutation-checked:** case-parties `parties-visible-on-the-case` now asserts the representative's own end date in the pill (a 15 Nov link reads "Nov 15" and goes red) and the tab reached as its own `case-party-roles` section (the spec's stale `case-roles` id amended); the whole file sets `menu_structure=full` for its run and restores it, so it is green on a fresh instance (case-parties.spec 14/14, dossiq#7614). handler-vervanging `handler-registers-their-own-substitution` now asserts the waarnemer's notification about that registration, naming the absentee (OpenRegister's `created` trigger skipped: red), running the queued AnnotationNotificationDispatchJob through occ rather than waiting on cron (11/11). **Still partial:** the coordinator scenario's "both Jan and Marieke notified" (no rule notifies the absentee: only `substitutionRegisteredForSubstitute` exists, a schema change), the waarnemer queue mark's end date (the row reads "Covering for e2euser", board DqAssignedToMe draws "Voor Esra Demir, tot 2 nov": an app change), its show/hide filter and own-work-unchanged clauses, case-parties Team facet count, case-hours tile (humaniq).
      **Pass 2026-12-03 (helper-dossiq-2), run live (NC 34.0.6 + PostgreSQL 16, php -S, OpenRegister main c9ebbcb5, dossiq development, seeded by `ci-seed.sh`):** two items of the worklist above are closed. case-parties `assign-a-case-to-a-team`, the Team facet count of one: asserted since 1 Dec on the rendered filter list and the payload, now mutation-checked: `case.assignedGroup.facetable: false` imported (case 1.75.1) turns "the Team facet must list the team with a count of one" red, restored and re-imported it is green (case-parties Team tests 4/4). handler-vervanging, the waarnemer queue mark's end date: the row reads "For E2E Ordinary User, until Dec 17" as board DqAssignedToMe draws "Voor Esra Demir, tot 2 nov", and both queue tests assert the name and the day (dossiq#7965; 12/12). The coordinator scenario's "both Jan and Marieke notified" is closed as well: the `substitutionRegisteredForAbsentee` rule (62-handler-vervanging.json, `RegisteredOnBehalfRecipients`) now exists and the coordinator test asserts the absentee's "{deputy} stands in for you" notification, green in the same 12/12 run. **Still partial:** case-hours tile (figures never compared to a booking; humaniq).
      **Pass 2026-12-04 (helper-dossiq-1), the last item, the case-hours tile, run live (NC 34.0.6 + PostgreSQL 16, php -S, OpenRegister main 246a8e23, dossiq development 14844535, humaniq development 63a4e15 built and enabled, `DOSSIQ_E2E_HUMANIQ=1`), mutation-checked:** the journey half described the card as it was before humaniq's week-per-person redesign (`hours-per-person-week`, archived 30 Oct): its hooks `hq-hours-total`, `hq-hours-own` and the booking dialog no longer exist, so the half could not have passed since, and nothing ran it. Rewritten to the card humaniq draws (board DqCase "Uren registreren"): beforeAll books 1.25 hours on the fresh case through the objects API, and the card test asserts the week line reads exactly 1.25 and the caller's single person row 1.25 (no booking: red, "the week line must read the 1.25 hours booked on this case"); the booking test books 2.5 through the card's inline form with every read and write filtered on `dossiq:case` + this case (humaniq's week route now counts as a read) and the week rising by 2.5; the timer test starts it from the form and stops it after a reload. case-hours-leaf.spec 4/4. The scenario `hours-render-on-a-case-with-humaniq-installed` is modified in this change's delta to the card as drawn. Nothing partial is left in this task.
- [x] 3.2 Take the four densest files first, since they hold the concentration: `case-parties.spec.ts` (8 of 18 non-verified), `dashboard-tiles.spec.ts` (8 of 16), `case-task-pane.spec.ts` (4 of 12), `case-type-edit-and-setup.spec.ts` (14 of 15).
      **Done, re-measured 2026-11-30 on development 851e78d3.** Of the partial rows in these files, `case-parties.spec.ts` (8) and `case-task-pane.spec.ts` (4) cite nothing partial any more: the Parties/Add-party and TaskDetailView citations moved onto tests that store and follow the link, and the Team rows were rewritten to store the team and read the Team column. `dashboard-tiles.spec.ts` never had a partial row: its 8 non-verified were 7 dangling (4.3, done) and 1 smoke. What remains in `case-type-edit-and-setup.spec.ts` is anchorless `first-time-setup` citations, which credit nothing and are 5.2's.
- [x] 3.3 While in each file, remove the `if ((await x.count()) > 0)` guards around assertions that are meant to be unconditional. They are why a test is green on an empty fixture, and they are the mechanism behind most of this bucket.
      **Done, read 2026-11-30.** None of the four files holds an `if ((await x.count()) > 0)` guard. The three left in the suite (`a-saved-view-is-not-a-place`, `case-views-manage`, `kanban-board-keyboard-status-transition`) pick a navigation path or an input element, and every branch still asserts.
- [x] 3.4 `case-hours-leaf.spec.ts#the-leaf-reads-the-right-case` deserves its own line: it books 2.5 hours and asserts the headline rose by 2.5, which an unfiltered leaf showing every case's hours does too. Assert the `domainObjectRef` filter, not the delta. Note also that this whole branch registers only under `DOSSIQ_E2E_HUMANIQ=1`, which nothing in the repo or CI sets, so these citations currently rest on tests that never run in CI at all.
      **Done, read 2026-11-30.** "the leaf reads and books against this case" collects every read carrying `domainObjectRef` before navigating and asserts `dossiq:case` and this case's uuid on each, before the delta; mutation-checked 2026-09-11 (comment in the file). The CI gap stands as written: the journey half still registers only under `DOSSIQ_E2E_HUMANIQ=1`.

      **Pass 2026-12-01 (or-builder-3), run live (NC 34.0.6 + MariaDB, OR main 23b20142, dossiq development 0b435fde + this branch, notifications app), mutation-checked:** handler-vervanging `coordinator-registers-a-substitution-on-behalf-of-an-absent-handler` now asserts the absentee's notification, naming the waarnemer ("both Jan and Marieke notified"): the `substitution` schema (1.0.3) carries a second rule, `substitutionRegisteredForAbsentee`, whose `expression` recipient `RegisteredOnBehalfRecipients` names the absentee only when `createdBy` is someone else (a self-registration reaches the substitute alone, checked live in the notification history). with the resolver answering nobody the test is red. A new test on Assigned to me (`waarnemer-sees-substituted-work-in-my-work`) asserts the rest of that scenario: the waarnemer's own case is there, the covered case is added with "For e2euser, until <day>", the out-of-scope case is not, and removing the stand-in chip hides the covered case and leaves the own one (red with CoveredWork answering nothing). The `/my-queue` mark's end date is dossiq#7653 with nextcloud-vue#2613 (its e2e line moves after the nc-vue raise). handler-vervanging.spec 12/12. case-parties `assign-a-case-to-a-team`: the facet THEN is cited again, because the filter sidebar now lists the live buckets (nextcloud-vue 2.273): the test asserts the sidebar's Team facet reads the team with a count of one over the two marked cases (red when both carry the team), case-parties.spec 14/14. **Still partial:** the `/my-queue` mark's end date (until that raise), case-hours tile (humaniq).

      **Pass 2026-12-02 (helper-dossiq-1), run live (NC 34.0.6 + MariaDB, OR main c7e43a03, dossiq development 9989f5fb, nextcloud-vue 2.287), mutation-checked:** the raise landed (dossiq#7653 sends `coveredForName` and `coveredUntil`, nextcloud-vue#2613 draws "For {person}, until {date}"), so handler-vervanging `waarnemer-sees-substituted-work-in-my-work` on `/my-queue` now asserts the cover's last day in the mark as well as whose it is: the seeded substitution ends `isoDay(14)` and the row must read "For e2euser, until" with that day of the month (it read "For e2euser, until Dec 16"; pointed at day 15 it is red). handler-vervanging.spec 12/12. **Still partial:** case-hours tile (humaniq's half; humaniq is wound down).

## 4. Dangling anchors (33 citations)

Mechanical, and the cheapest wins in the set. Fix the pointer, do not rewrite the test.

- [x] 4.1 `case-communication.spec.ts`, 6 citations into `openspec/changes/contact-moments/specs/kcc-werkplek-zaaksysteem-bridge/spec.md`, which does not exist. The change was archived or renamed. These are strong tests with real stored-object assertions; repoint them at the canonical `openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md` anchors and check each lands on the requirement the test proves.
      **Done, read 2026-11-17 on development.** All nine `@e2e` lines in `case-communication.spec.ts` cite the canonical `openspec/specs/kcc-werkplek-zaaksysteem-bridge/spec.md`; nothing in `tests/e2e/` cites `openspec/changes/contact-moments/` any more.
- [x] 4.2 `case-type-edit-and-setup.spec.ts` and `case-types-tabs.spec.ts`, 9 citations at `#TASK-CT-13` and `#TASK-CT-08-SMOKE` in two archived `tasks.md` files. A task id is not a scenario and `tasks.md` is not a spec, so these were never valid citations even before the archive moved them. Find the scenario each test proves in `openspec/specs/case-types/spec.md` and cite that.
      **Done, read 2026-11-17 on development.** No `@e2e` line cites `#TASK-CT-13` or `#TASK-CT-08-SMOKE`: the six in `case-type-edit-and-setup.spec.ts` were withdrawn on 2026-09-12 with the reason in the file, and `case-types-tabs.spec.ts` no longer exists. The seven-tab scenarios CT-15a to CT-15g remain uncited, as that comment says.
- [x] 4.3 `dashboard-tiles.spec.ts` and `pages.spec.ts`, 8 citations at `dashboard#kpi-tiles-render-on-a-fresh-load`, `#one-work-table-with-days-left-and-row-actions`, `#view-all-keeps-the-tiles-filter`, `#the-case-type-list-on-new-case-is-sorted-and-filtered` and `signalering-widgets#one-deadlines-table-replaces-…`. Each names a **requirement** heading, not a scenario. Gate-19 slugs scenarios only. Repoint each at the scenario under that requirement.
      **Done, read 2026-11-17 on development.** None of the five requirement-heading anchors is cited anywhere in `tests/e2e/`.
- [x] 4.4 `integrations-and-flows.spec.ts`, 7 citations into four spec directories that do not exist (`avg-processing-surface`, `ai-oversight-surface`, `admin-settings-surface`, `automatic-actions-surface`). The live copies sit under `openspec/changes/page-topology-cleanup/specs/`, which gate-19 cannot parse either. Decide whether those capabilities are canonical yet; until they are, the honest citation form is the one the gate can read.
  - Done: the seven citations point at the live copies, `openspec/changes/page-topology-cleanup/specs/{avg-processing,ai-oversight,admin-settings,automatic-actions}-surface/spec.md`, and each cited scenario heading is there (`Procest hosts no processing-activities page`, `Procest hosts no AI-oversight pages`, `No duplicate configuration entries`, `Flows are authored in the app`). Not canonical yet: page-topology-cleanup is open (D2.1, D2.2 with lane L6), so by 6.3 they stay on the change and are re-pointed when it archives. Live: the file's 8 tests pass (NC 34 + MariaDB, dossiq development b1b9dad2).
      **Still open, read 2026-11-17.** `page-topology-cleanup` is an open change and its four capabilities have no canonical scenario to repoint to (`openspec/specs/avg-processing-surface/spec.md` now exists but holds the erasure scenarios, not `Procest hosts no processing activities page`). Under 6.3 these seven stay until that change is archived.
- [x] 4.5 The singletons: `pdok-consumer#scenario-suggest-call-reaches-openconnector-instead-of-api-pdok-nl`, `case-management#create-a-case`, `subsidieregeling-is-a-casetype/proposal.md`. A `proposal.md` is not a citable target at all.
      **Done, read 2026-11-17 on development.** The PDOK test carries no citation, deliberately, with the reason in `pdok-via-openconnector.spec.ts`; `case-management#create-a-case` and `subsidieregeling-is-a-casetype/proposal.md` are cited nowhere in `tests/e2e/`.

## 5. The structural defects that let this through

Without these, the same 149 come back. Each is a hydra-side or convention-side decision, not a dossiq test fix, so they are listed last and separately.

- [x] 5.1 **42 citations use a GitHub anchor the gate cannot read.** `#scenario-req-zak-004b-…` resolves when a human clicks it and credits zero in gate-19, whose slug has no `scenario-` prefix. Zero of the 42 are credited today. Either normalise the prefix in the gate, or rewrite all 42. A defect that is correct by the human check and wrong by the machine check will keep recurring until one of the two moves.
      **Re-measured 2026-09-12 against the CURRENT gate: 37 citations use the prefix and 25 of
      them are credited.** `.github#753` taught `covering_ref` to accept GitHub's `scenario-`
      form, so most of this task is already closed upstream and only 12 remain, which fail for
      other reasons. 🔴 Do NOT re-measure with the `.github` submodule checked out in this
      workspace: it is 64 commits behind, has no `github_anchor_ref`, and `extract-citations.py`
      falls back to a pre-#753 shim silently, so it will confirm the original number and send
      someone to fix what is already fixed. Extraction recipe is in
      `remeasurement-2026-09-12-current-gate.md`.

      **Ruled 2026-09-11: the gate moves, not the citations.** Confirmed
      against `document-zaakdossier/spec.md:179`, whose heading is
      `#### Scenario: REQ-ZAK-004b Empty dossier shows upload CTA with
      drag-and-drop zone`. GitHub slugifies the whole heading and keeps the
      leading word; `_SCENARIO_RE` in `check_e2e_coverage.py` captures only
      the text after `Scenario:` and slugifies that. The two differ by
      exactly the prefix.

      Rewriting the 42 would fix dossiq and leave the trap armed for every
      other repo, because copying the anchor out of the rendered spec is the
      natural gesture and it will keep producing this form. Teaching the gate
      to accept both is also the safe direction: it can only turn a
      non-credit into a credit, never a pass into a block. Out for review as
      a change to `.github`.
      **Closed 2026-12-03 (helper-dossiq-2), measured with gate-19 from `.github` main** (`hydra-gates/scripts/lib/check_e2e_coverage.py`, the recipe in `remeasurement-2026-09-12-current-gate.md`): every `scenario-`-prefixed citation into a canonical spec is credited, 125 of 125, so the prefix no longer costs anything. On the way: 24 citations still named an ARCHIVED change's delta spec or tasks.md (social-domain-consent-and-safeguards, archived today; woo-case-screens-and-objections, archived 30 Nov; portal-conversation-live-pass's tasks.md) and credited nothing; they now name the canonical spec the archive merged them into (one anchor fixed on the way: `another-reviewers-assessment`, the gate drops the apostrophe as GitHub does). Whole tree: 686 to 710 citations credited, 563 to 587 distinct scenarios.
- [x] 5.2 **79 citations carry no anchor.** `@e2e openspec/specs/<x>/spec.md` with no `#` names a file, not a requirement, and credits nothing. Propose that gate-19 reject an anchorless citation rather than ignore it, since ignoring it is what makes it survive review.
      **Re-measured 2026-11-29 (help-dossiq-3): 14 left, 13 of them on purpose.** `property-definition-management::a-shared-attribute-appears-on-every-type` is anchored (its test opens the Properties tab of two case types and asserts the shared row and its Shared badge, which is the whole scenario). Nine of the other thirteen carry a comment naming the clause their test does not reach (case-list-lenses x3, case-type-authoring-extras x4, case-requester x2) or the scenario that is cited elsewhere for the person's path; integrations-and-flows x2 and case-detail-kpis-and-tabs x2 prove pages no single scenario describes. They stay anchorless until each missing assertion is added and run live (group 3). What remains of this task is the gate half (gate-19 rejecting an anchorless citation), a change to `ConductionNL/.github`.
      **Gate half built 2026-12-06 (dossiq-1): `ConductionNL/.github#1029`.** Gate 19 now prints every anchorless directive as an advisory `[gate-19] WARN <file>:<line>`, never counted into the verdict. It warns rather than rejects because 13 of the 14 are anchorless on purpose (DECISION dossiq-1 in COORDINATOR-QUEUE.md). On this tree it reports exactly the 14 above. Tick this task once #1029 is merged.
      **Closed 2026-12-07 (helper-dossiq-4):** #1029 is merged into `.github` main (f7e375e). Gate 19 from that main on dossiq development f0b9016 prints 14 anchorless WARNs, none counted into the verdict: the 13 above plus `tests/e2e/always-available-declared-action.spec.ts` (#8453, 6 Dec), which now carries the comment naming why it is anchorless (REQ-TASK-041 does not describe a declared action running; that is OpenRegister's object-actions-declared-and-run).
- [x] 5.3 **23 citations point into `openspec/changes/**`.** Delta specs, `tasks.md`, `proposal.md`. The gate parses only `openspec/specs/`. Archiving a change silently breaks every one of them, which is how group 4 was created. Either teach the gate to resolve change-local specs, or require citations to name the canonical spec.
      **Pass 2026-11-29 (help-dossiq-3), measured with gate-19 from `.github` main.** The gate half is
      closed upstream: `change_spec_files()` / `is_change_spec_path()` parse the delta spec of every OPEN
      change, so a citation into a live change credits today (85 `@e2e` lines do). What broke was the
      archive move: 28 `@e2e` citations named a change that was archived or renamed (`case-views-shared-with-a-team`,
      `lists-let-the-reader-choose-columns`, `staff-lists-show-drafts-on-request`, `woo-requests-gather-documents-from-sources`,
      `parties-and-contact-moments-consume-pipelinq`, `task-dependencies-and-the-next-planned-action`, among others) and credited
      nothing. Each is repointed to `openspec/specs/<cap>/spec.md#<slug>`, the slug taken from gate-19's own
      `parse_spec_scenarios()`; the `scenario-` GitHub prefix is dropped where it was carried. Covered 528 -> 546 of 5938, no scenario
      lost credit, the 12 exclude-versus-citation contradictions unchanged. The 73 `@spec` tags in `tests/e2e/` that named an
      archived or missing change are repointed the same way (a scenario slug where the scenario exists, the heading's GitHub
      anchor where a requirement is named, the spec file alone where the anchor is gone); no `@e2e` was added for them, since
      a `@spec` is not a coverage claim. Left: `lists-let-the-reader-choose-columns.spec.ts` cites
      `#requirement-a-reader-chooses-which-columns-a-list-shows-req-csl-col-01`, a requirement, not a scenario; which scenario its
      test proves needs a read of the test (group 3 work). Citations into open changes are re-pointed when each change archives
      (6.3).
- [x] 5.4 **26 citations claim a scenario the spec itself marks `@e2e exclude`.** Two statements contradict, nothing detects it, and the gate silently discards the test's claim. Add a check that flags a scenario carrying both.
      **Detector proposed 2026-09-12 in `.github#764`, advisory not blocking.** gate-19 now names
      each scenario carrying both an exclusion and a live citation, and asks for a decision
      rather than guessing which half is wrong. Measured on this app: 28 scenarios, across 8
      files, led by `case-lifecycle-on-the-page.spec.ts` and `checklist-per-status.spec.ts`.
      Both directions occur: `vth-inspection-result-authz.spec.ts` is a STALE EXCLUSION, since
      the test was repaired to assert 201 and read the result back, while the opposite case is
      what exclusions exist for. Settling the 28 is still this task.
      **Pass 2026-11-29 (help-dossiq-3), 72 -> 12**, measured with gate-19 from `.github` main on development: nine specs carried a blanket `@e2e exclude` under `## Purpose` ("V1", "covered by PHPUnit", "not yet built") that every running test in the file contradicted (status-transition-engine, inspection-checklists, role-based-step-routing, vth-workflow-templates, enforcement-lhs, vth-case-type-seed, visual-workflow-editor, milestone-tracking, zaaktype-versioning). They are down; the scenarios no test cites now read as uncovered, which is what they are. In status-transition-engine the five guard-evaluation and automatic-action scenarios got their own exclusion naming the unit tests, and the server-side guard scenario lost a stale one (its test posts to the API and asserts 409). Eight scenario exclusions came off where the citing test was written for that scenario (berichtenbox refusal, the two risk-assessment ones, the milestone cycle, the area fallback, the three Woo term ones). Left, each needing a read of the test before choosing: case-email `a-case-the-caller-may-not-read-is-refused` (the test is anonymous, the scenario a signed-in reader without access), case-money penalty payout, case-search refused filter, case-share preview, initiator-display both (the card was removed 12 Sep, so a "no block" test is vacuous), my-work row-fields, related-case-linking both (cited by a search test that proves neither), termijn-pause-extension, termijnbewaking both. Also suspect, no longer flagged: `milestone-tracking::the-hearing-moves-and-the-timeline-follows` is cited by "a milestone declares the item it waits for, and it is stored".
      **Pass 2026-11-29 (help-dossiq-3, second run), 12 -> 4.** Read each test against its scenario. Seven citations came off because the test proves less than the scenario: case-email `a-case-the-caller-may-not-read-is-refused` (anonymous caller, not a signed-in handler without access), initiator-display both (the card is gone, so "no card" is vacuous), my-work `row-fields` (identifier and title of six fields), related-case-linking both (the test drives the dialog's search; neither refusal is asked of the API), termijn-pause-extension `the-request-names-who-asked` (opens the page only). Each left a comment naming why it is not cited. One exclusion came off: case-money-is-configuration `the-penalty-payout-reaches-finance-with-its-case`, whose test posts the payout and reads shillinq's payable back with the case in `linkedObjects`. Left: case-search `a-refused-filter-is-not-an-empty-result` and case-share `the-preview-carries-no-case-internals` prove one half each (the refusal shows but the field is not named and the empty state is not asserted absent; no internal key reaches the holder but uuid, name and published date are not asserted present), so each needs its missing assertion run live before the exclusion can go; termijnbewaking-schemas both sit in `every-term-on-the-working-calendar.spec.ts`, which the e2e lane holds (lease `e2e-dossiq-every-term-on-the-working-calendar`).
      **Pass 2026-11-30 (help-dossiq-1), 4 -> 0, run live** (NC 34 + MariaDB, OR main, dossiq development 8b98862c; the three files 15/15 green). termijnbewaking-schemas: both exclusions came off. `every-term-on-the-working-calendar.spec.ts` was red on the 29 Nov sweep and is green since #7276. It proves both THENs through the real endpoints, and the remainder test now also asserts a weekday instead of only "not Tweede Paasdag". case-share `the-preview-carries-no-case-internals`: the citation came off and the exclusion stays. The test now asserts the GIVEN (the handler's read carries owner and organisation), the four internals absent, and id and name kept. OpenRegister leaves `published` out of `@self` while it is null, and no route here publishes a case, so the date half stays with the unit fixture. case-search `a-refused-filter-is-not-an-empty-result`: the citation came off and the exclusion stays. The test now asserts the empty-result state absent, with a control that draws it for an empty answer. 🔴 **Product gap found:** the refusal never names the field. nextcloud-vue `readRelatedRefusal` names one only when the message carries its definition id, and none of OpenRegister's `_element` refusals (ArrayElementFilter) does, so the notice reads "One of the field filters was refused". CnIndexPage also draws its generic "An error occurred / Try again later" panel under the notice. Contradictions measured with gate-19 from `.github` main: 0.
- [x] 5.5 **Reconcile the counts.** 330 citations resolve onto 180 distinct scenarios. Citation count is not coverage and reads 1.8x high. If a citation count appears on any dashboard, replace it with the distinct-scenario count.
      **Done 2026-11-30.** Current count, with gate-19 from `.github` main on development: 796 `@e2e` citations, 667 credited onto **549 distinct scenarios** (1.2x, down from 1.8x). No dashboard, README or doc in this repo shows a citation count (grep over `*.md`, `*.json`, `*.yml`, `src/` outside this change and the archive). The distinct-scenario figure is the one to quote.
- [x] 5.6 **Re-run this audit after the repair.** Done 2026-09-12, pinned to `4a4fdb1e`. See `remeasurement-2026-09-12.md` for the report, `audit-2026-09-12.csv` for the rows and `worklist-2026-09-12.md` for what is left. The 2026-09-11 file is kept as `audit-2026-09-11.csv`.

      Verified 236 of 316, against 181 of 330. Gate-credited 202 of 316, against
      156 of 330. Non-verified citations fell from 149 to 80.

      **Dispatch the next wave from `worklist-2026-09-12.md`, never from the old
      CSV.** Filtering `audit-2026-09-11.csv` on `verdict != verified` still
      returns 149 rows and 69 of them are repaired. Groups 1 through 4 above are
      superseded by that worklist; the items in group 5 that are still open are
      5.2, 5.3 and 5.4, and 5.4 got worse rather than better (26 contradictions
      then, 31 now).

      Two cautions the report states in full. 64 citations are verified now
      and were not verified before, and 48 of those 64 did not exist before,
      so the headline overstates how much of the old debt was paid. And half of the gate-credit
      gain is the gate: on the 2026-09-11 tree the current gate already credits
      184 of 330 without a line of dossiq changing.

## Re-measured 2026-10-10 (lane L11), and the archive-path repair

Same extractor, current gate (`.github` `origin/main` extracted to a scratch dir, not the
vendored 1.17 copy, which lacks `spec_files` and `covering_ref`), `development` @`3a715bb7c`:
**613 citations, 357 credited onto 300 distinct scenarios.** The suite has doubled since 09-12
and the dominant defect moved: **220 citations point into `openspec/changes/**`**, 146 of them
at a file that no longer exists because its change was archived. That is task 5.3's prediction
come true at scale.

- [x] 6.1 Repoint every citation into an archived or vanished change at the canonical
      `openspec/specs/<capability>/spec.md#<slug>` when the canonical spec carries that
      scenario (133 citations, 30 files; comment lines only, no test body touched). After:
      **490 credited onto 395 distinct scenarios** (+95 scenarios), 13 citations still at a
      vanished file. 13 of the 133 now land on a scenario the spec marks `@e2e exclude`, which
      gate-19 reports as a contradiction to settle under 5.4 rather than hiding it.
- [x] 6.2 The 29 archive-path citations whose slug the canonical spec does not carry. Read on
      2026-10-10, and they are not one defect but two:
      - **The archive dropped the requirement.** Four archives of 18 to 20 September folded
        nothing into `openspec/specs/`: `hours-onto-humaniq-leaf` (REQ-HRS-001..004; the
        capability `case-hours-via-humaniq-leaf` has no canonical spec at all),
        `a-dashboard-the-reader-arranges` (REQ-DASH-023/024), `case-type-fields-filter-the-case-list`
        (REQ-CTF-01..04; `case-search-and-lists` cites CTF-01/02 in prose but holds other
        scenarios) and `columns-follow-the-case-type` (REQ-CM-70..72). 15 citations rest on
        them. The fix is to fold those deltas in, and it is blocked on one collision: the open
        change `widgets-my-open-cases-on-the-start-page` (lane L3) reuses **REQ-DASH-023 and
        REQ-DASH-024** for different requirements, so folding the archived pair first would give
        the dashboard spec two requirements per id. Fold after L3 renumbers or lands.
        **Folded 2026-10-10 (lane L11).** L3's change was not renumbered after all: its open
        PR #3557 already archives it, folds it into `openspec/specs/dashboard/spec.md` as
        REQ-DASH-023/024 and cites those ids from `lib/Dashboard/*`. So the archived pair moved
        instead: it is folded as **REQ-DASH-030 and REQ-DASH-031**, with a comment naming the old
        ids, and the three prose references to the old REQ-DASH-024 (manifest
        `_userWidgetsNote`, the e2e comment, `my-teams-queue`) now say 031. The other three
        drops are folded too: `case-search-via-or-unified-search` (REQ-CTF-01..04),
        `case-management` (REQ-CM-70..72) and a new canonical `case-hours-via-humaniq-leaf`
        (REQ-HRS-001..004). Every citation into those four archives (59 lines in 13 files, the
        15 `@e2e` among them) now points at the canonical spec; anchors are unchanged, because the
        scenario headings were copied verbatim.
      - **The citation names a requirement or nothing.** `intake-triage-and-refusal.spec.ts`
        (13) cites `requirement-*` anchors, and `lifecycle-acts-on-the-case.spec.ts` (8) cites
        the spec with no anchor. Both requirements are in the canonical specs; each citation
        needs the scenario under that requirement that its test actually proves. **Done for
        20 of the 21** (read against each test's assertions; four tests prove two scenarios and
        cite both). The one left, `the declaration says the scheme resolves on this instance`,
        proves no scenario under REQ-TRIAGE-02 (it is not the fail-closed scenario), so it keeps
        its dead pointer until someone writes that test or the scenario it proves.
        **Last one taken down 2026-11-29 (help-dossiq-3):** the pointer is off the test, with a comment saying what it proves (the positive side of "an unresolvable scheme fails closed"); the test stays uncited.
- [x] 6.4 Archive integrity, measured while doing 6.2: of the archived changes, 112 carry 719
      ADDED or MODIFIED requirement headings that do not appear verbatim in the canonical spec
      of the same capability. That count is an upper bound, since later changes legitimately
      rename, move or remove requirements, so it is not a defect count. It is the place to
      look, and the four above are confirmed drops. A check in `opsx-archive` that refuses to
      archive while an ADDED heading is absent from the target spec would stop new ones.
      Done 2026-10-10 for the four confirmed drops (folded under 6.2 above). The remaining
      upper bound is not a worklist: each heading there was renamed, moved or removed by a later
      change until someone shows otherwise. The `opsx-archive` refusal is a hydra skill change,
      not a dossiq task.
- [x] 6.3 The 58 citations into changes that are still open stay as they are until their change
      is archived; the archive step of that change carries the repoint (its lane owns the file).
      - Catch-up 7 Dec 2026 (app lane dossiq-p1, development): the archive steps did not carry
        the repoint. Citations in `lib/`, `src/`, `tests/` and `appinfo/` into a change folder that
        no longer exists under `openspec/changes/` but has exactly one dated copy under `archive/`:
        223 changes, 2,575 citations, 954 files, comment lines only. Each now points at the
        canonical `openspec/specs/<capability>/spec.md#<slug>` where that spec carries the cited
        heading (2,392, the 6.1 rule), else at the archived copy; every rewritten target exists.
        Verified: php -l on the 750 PHP files, vitest 1100 files / 8,231 tests.
        Left, not guessed: 9 change names with two dated archive copies
        (`vth-module`, `workflow-engine-enhancement`, `deelzaak-support`, `consultation-management`, `case-email-integration`, `woo-case-type`, `doorlooptijd-dashboard`, `complaint-management`, `gis-integration`), and 18 names with no copy in this repo
        (`form-destination-validator`, `reviewer-owns-their-decisions`, `special-right-to-manage-grants`, `case-types-in-my-menu`, `run-scoped-object-locking`, `object-archive-state`, `mdm-merge-engine`, `local-changes-to-app-shipped-configuration`, `generated-identifier`, `flow-business-timers`, `access-by-link-not-by-account`, `remote-conditions-read-once-per-record`, `redaction-four-eyes-setting`, `quick-actions-per-case-type`, `flow-typed-principals`, `case-record-import`, `add-addresses-register`, `a-task-may-wait-on-another-task`), most of them another app's change cited without
        its repo name. The rule stands for the changes still open: archive and repoint together,
        as `competitor-parity-2026-09` did (dossiq#8886).
      - Catch-up 10 Dec 2026 (helper-dossiq-1, development): same rule, for the changes archived
        since without their repoint, plus older stragglers the 7 Dec pass left as prose. 32
        citations in 15 files (comments, the catch-return-null allowlist history, info.xml
        comments): 2 to the canonical spec (`portal-contribution`, `case-type-navigation`), 30 to the
        single dated archive copy; every target exists. Register JSON under `lib/Settings/` is left
        alone (shipped schema text, changes only with a register bump). Verified: php -l on the PHP
        files, the allowlist and info.xml parse, vitest integrationsPage 33/33.

> 5 Dec (or-04): `.openspec.yaml` said `skip_specs: true` while the change carries a delta (specs/case-hours-via-humaniq-leaf, REQ-HRS-001 as the card humaniq draws, 4 Dec, newer than the canonical spec of 10 Oct), so validate failed and archive would skip it. The flag is removed: `openspec validate --strict` passes and an archive dry run on a copy applies (~ 1). 5.2 and 6.3 stay open.

> 25 Dec 2026 (cc-7, dossiq#10362): archived. 6.3 is closed as a standing rule, not a one-off task: every change that is archived repoints the citations into it in the same step (opsx-archive), and the 7 and 10 Dec catch-ups cleared the backlog. The last two archive-path citations were repointed in dossiq#10394. The MODIFIED REQ-HRS-001 is synced into `openspec/specs/case-hours-via-humaniq-leaf/spec.md`; its `@e2e exclude` note on the third scenario is kept.
