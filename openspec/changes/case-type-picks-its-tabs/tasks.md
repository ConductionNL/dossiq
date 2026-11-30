# Tasks: case-type-picks-its-tabs

### Task 1: A case type picks its tabs
- **spec_ref**: `openspec/changes/case-type-picks-its-tabs/specs/case-page/spec.md#requirement-a-case-type-picks-the-tabs-of-its-cases`
- **files**: `lib/Settings/register.d/91-case-type-tabs.json`, `src/manifest.json`, `src/menu-layout.simple.json`
- [x] caseType declares `tabs` (caseType 1.54.0); test `tests/Unit/Settings/CaseTypeTabsTest.php`
- [x] CaseDetail reads `tabsFrom: @context.caseType.tabs`
- [x] Every case panel tab carries an id; test `tests/vitest/caseTypePicksItsTabs.spec.js`

### Task 2: The case type editor offers the case page keys
- **spec_ref**: `openspec/changes/case-type-picks-its-tabs/specs/case-page/spec.md#requirement-the-case-type-editor-offers-the-case-page-keys`
- **files**: `src/manifest.json` (CaseTypeDetail), `src/menu-layout.simple.json`, `l10n/`
- [x] Case page card with `tabs`, `sideCards`, `headerActions`, `primaryAction`, in both structures
- [x] Test: `tests/vitest/caseTypePicksItsTabs.spec.js`
- [ ] Live: set `tabs` on a case type in the Case page card and open one of its cases
