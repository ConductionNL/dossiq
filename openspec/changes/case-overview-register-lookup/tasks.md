# Tasks: case-overview-register-lookup

### Task 1: An overview section can look the case up in another register
- **spec_ref**: `openspec/changes/case-overview-register-lookup/specs/case-page/spec.md#requirement-an-overview-card-can-look-the-case-up-in-another-register`
- **files**: `src/utils/caseOverviewSections.js`, `src/views/cases/components/CaseOverviewSections.vue`
- [x] `lookupParamsOf` / `lookupPathOf` build the read; `resolveOverviewSections` takes the found objects per section
- [x] The component reads every lookup section when the case or the sections change and drops stale answers
- [x] Test: `tests/vitest/caseOverviewLookup.spec.js`

### Task 2: The sole proprietorship registration checks its visiting address
- **spec_ref**: `openspec/changes/case-overview-register-lookup/specs/case-page/spec.md#requirement-the-sole-proprietorship-registration-checks-its-visiting-address`
- **files**: `scripts/packages/handelsregister/{kvklib,inschrijving}.py`, `lib/Settings/packages/handelsregister-inschrijving/case-type.json`, `lib/Settings/example-sets/kvk.json`
- [x] Visiting address properties and the two lookup cards in the generator; package regenerated
- [x] HR-2026-0412 carries the bakery's address from the cast
- [ ] Live check on the KVK demo (NEEDS-LOCAL in log/KMB.md)
