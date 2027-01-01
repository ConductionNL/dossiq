# case-plan-read Specification

## Purpose
What dossiq does for case plan read. The requirements were first written by the change `r6-dossiq-titles-related-cases-requests` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-r6-dossiq-titles-related-cases-requests/`) and cover: The case page asks OpenRegister for a plan only when it can hold one.

## Requirements

### Requirement: The case page shows the library plan widget and tells a missing plan

The `cmmn-case-plan` cell of the case page SHALL be the library `plan` widget. The widget SHALL ask OpenRegister for the
plan of the case and, when OpenRegister answers 404, SHALL show the text "This case type has no adaptive plan". The
CMMN runtime is retired (`retire-cmmn-caseplanstate`), so dossiq SHALL NOT read the caseType's `handlingModel` first.
An answer other than 200 or 404 SHALL show the error with a retry, never an empty plan.

#### Scenario: A case type without a plan
@e2e exclude covered in part by tests/vitest/casePlanReadWidget.spec.js::is a library plan widget that says what a case type without a plan reads (vitest): the widget is declared and carries the no-adaptive-plan text; the 404 answer itself is the library plan widget's and OpenRegister's behaviour and is not run here
- **GIVEN** a case whose case type has no adaptive plan and OpenRegister answers 404 for it
- **WHEN** a handler opens the case
- **THEN** the plan cell shows "This case type has no adaptive plan"

#### Scenario: A case with a plan
@e2e exclude covered in part by tests/vitest/casePlanReadWidget.spec.js::is placed in the layout, so the panel is not dark (vitest): the plan widget is placed on the case page; the plan read itself is the library widget over OpenRegister's /api/cases and is not run here
- **GIVEN** a case for which OpenRegister holds a plan
- **WHEN** a handler opens the case
- **THEN** the plan cell shows the stages, tasks and milestones OpenRegister answers

#### Scenario: OpenRegister fails
@e2e exclude an OpenRegister outage is not reproducible on the shared e2e instance without harming neighbouring specs; the error with a retry is the library plan widget's behaviour, and dossiq holds no plan engine of its own (tests/vitest/casePlanReadWidget.spec.js::has no plan engine or plan component of its own in the registry)
- **GIVEN** OpenRegister answers 500 for the plan
- **WHEN** a handler opens the case
- **THEN** the plan cell shows the error with a retry, never an empty plan
