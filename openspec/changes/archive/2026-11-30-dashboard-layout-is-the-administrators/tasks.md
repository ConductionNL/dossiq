# Tasks: dashboard-layout-is-the-administrators

- [x] 1. Delta spec: REMOVE REQ-DASH-030, MODIFY REQ-DASH-031 (offered to the administrator under the buildiq button) and REQ-DASH-029's adding step (decision 29 Nov 2026 21:45Z, option (a)).
- [x] 2. Retire `tests/e2e/a-dashboard-the-reader-arranges.spec.ts`.
- [x] 3. Dashboard `_userWidgetsNote` names the buildiq dialog as where the presets are offered; `tests/vitest/dashboardUserLayout.spec.js` pins that every preset carries the type and title the dialog adds it with.
- [x] 4. Library half: ConductionNL/nextcloud-vue#2525 (`buildiq-adds-page-presets`): the buildiq add-widget dialog draws `config.userWidgets` and adds a picked one as declared.
- [x] 5. Raise `@conduction/nextcloud-vue` to the first release that carries #2525 (after its merge and release).
  - 2.266.0 (published 29 Nov 2026): its `CnBuildiqEditButton` add-widget dialog reads `config.userWidgets[]`; 2.265.1 does not.
- [x] 6. Live: an administrator in buildiq edit mode adds "Cases you follow" to the Dashboard and a second handler sees it (live pass, decision 139).
  - 30 Nov 2026, NC 34 + PostgreSQL 16, OpenRegister main, buildiq and dossiq development: `tests/e2e/dashboard-layout-is-the-administrators.spec.ts` 1/1 green. It was red first, for two reasons. (a) dossiq passed no `persistManifestDelta` to CnAppRoot, so Save page sent no request and the widget was gone after a reload, for everyone. `src/services/persistedOverrides.js` now loads buildiq's app-override delta at boot (fail-soft, not awaited before the mount) and on Save PUTs the delta against a pristine copy of the built manifest, so earlier edits are kept (buildiq replaces the stored delta). The copy is needed because the editor edits the shown manifest in place, and that manifest shares objects with the built one. Pinned in `tests/vitest/persistedOverrides.spec.js`. (b) buildiq refused the delta with 422, because its shape check asked a widget's columns and the page layout for ids. Fixed in ConductionNL/buildiq#2029.
- [x] 7. Archive with the spec synced once 5 and 6 are done.
