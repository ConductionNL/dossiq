# Tasks: dashboard-layout-is-the-administrators

- [x] 1. Delta spec: REMOVE REQ-DASH-030, MODIFY REQ-DASH-031 (offered to the administrator under the buildiq button) and REQ-DASH-029's adding step (decision 29 Nov 2026 21:45Z, option (a)).
- [x] 2. Retire `tests/e2e/a-dashboard-the-reader-arranges.spec.ts`.
- [x] 3. Dashboard `_userWidgetsNote` names the buildiq dialog as where the presets are offered; `tests/vitest/dashboardUserLayout.spec.js` pins that every preset carries the type and title the dialog adds it with.
- [x] 4. Library half: ConductionNL/nextcloud-vue#2525 (`buildiq-adds-page-presets`): the buildiq add-widget dialog draws `config.userWidgets` and adds a picked one as declared.
- [x] 5. Raise `@conduction/nextcloud-vue` to the first release that carries #2525 (after its merge and release).
  - 2.266.0 (published 29 Nov 2026): its `CnBuildiqEditButton` add-widget dialog reads `config.userWidgets[]`; 2.265.1 does not.
- [ ] 6. Live: an administrator in buildiq edit mode adds "Cases you follow" to the Dashboard and a second handler sees it (live pass, decision 139).
- [ ] 7. Archive with the spec synced once 5 and 6 are done.
