# Tasks: step-progress

### Task 1: The case type flag
- **spec_ref**: `openspec/changes/archive/2026-11-30-step-progress/specs/step-progress/spec.md#requirement-a-case-type-turns-on-step-progress`
- **files**: `lib/Settings/register.d/99-case-type-step-progress.json`, `scripts/packages/handelsregister/kvklib.py`, `lib/Settings/packages/handelsregister-*/case-type.json`
- [x] Declare `caseType.stepProgress`; the KvK packages set it

### Task 2: Work queue column, case header, stage strip
- **spec_ref**: `openspec/changes/archive/2026-11-30-step-progress/specs/step-progress/spec.md#requirement-the-case-list-and-the-case-page-show-the-step-progress`
- **files**: `src/manifest.json`
- [x] Cases column `step`, CaseDetail `headerFields` steps chip, `case-stages` `missedWhenSkipped`
- [x] Test: `tests/vitest/manifestStepProgress.spec.js`
