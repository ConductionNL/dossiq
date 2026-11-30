# Tasks: case-type-transition-actions

### Task 1: A case type declares its transition buttons
- **spec_ref**: `openspec/changes/case-type-transition-actions/specs/case-page/spec.md#requirement-a-case-type-declares-its-transition-buttons`
- **files**: `lib/Settings/register.d/92-case-type-transition-actions.json`, `src/manifest.json`, `l10n/`
- [x] caseType declares `transitionActions` (caseType 1.55.0); test `tests/Unit/Settings/CaseTypeTransitionActionsTest.php`
- [x] CaseDetail reads `transitionActionsFrom: @context.caseType.transitionActions`; test `tests/vitest/caseTypeTransitionActions.spec.js`
- [x] Case page card includes `transitionActions`; test `tests/vitest/caseTypePicksItsTabs.spec.js`
- [x] The seed check accepts a case type's own transition ids; test `tests/vitest/caseTypeHeaderActionsSeed.spec.js`
- [x] Bump `@conduction/nextcloud-vue` to the release that carries nextcloud-vue #2593 (2.273.0, #7616)
- [ ] Live: an eenmanszaak case shows the buttons, a blocked one greyed out, the reason dialog, the claim-first refusal
