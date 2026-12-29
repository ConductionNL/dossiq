# case-plan-read Specification

## Purpose
What dossiq does for case plan read. The requirements were first written by the change `r6-dossiq-titles-related-cases-requests` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-r6-dossiq-titles-related-cases-requests/`) and cover: The case page asks OpenRegister for a plan only when it can hold one.

## Requirements

### Requirement: The case page asks OpenRegister for a plan only when it can hold one

The case-plan panel SHALL read the case and its caseType before it reads the
plan. It SHALL NOT request `/apps/openregister/api/cases/{id}` for a case
whose caseType has a `handlingModel` other than `cmmn` (absent reads as
`bpmn`) and that carries no `casePlanState` blob. It SHALL still request it
when the caseType is CMMN, when the case carries a blob, or when the caseType
cannot be read, so an OpenRegister outage still shows as an error.

#### Scenario: A BPMN case
@e2e exclude covered in part by tests/vitest/casePlanReadWidget.spec.js::is a library plan widget that says what a case type without a plan reads (vitest): the widget is declared and carries the no-adaptive-plan text; that no request leaves for a BPMN case is the library plan widget's and OpenRegister's behaviour and is not run here
- **GIVEN** a case whose caseType has `handlingModel: bpmn` and no blob
- **WHEN** a handler opens the case
- **THEN** no request goes to `/apps/openregister/api/cases/{id}` and the panel says the case type has no adaptive plan

#### Scenario: A CMMN case
@e2e exclude covered in part by tests/vitest/casePlanReadWidget.spec.js::is placed in the layout, so the panel is not dark (vitest): the plan widget is placed on the case page; the plan read itself is the library widget over OpenRegister's /api/cases and is not run here
- **GIVEN** a case whose caseType has `handlingModel: cmmn`
- **WHEN** a handler opens the case
- **THEN** the panel reads the plan from OpenRegister

#### Scenario: The caseType cannot be read
@e2e exclude an OpenRegister outage is not reproducible on the shared e2e instance without harming neighbouring specs; the error with a retry is the library plan widget's behaviour, and dossiq holds no plan engine of its own (tests/vitest/casePlanReadWidget.spec.js::has no plan engine or plan component of its own in the registry)
- **GIVEN** a case whose caseType read fails and OpenRegister answers 500
- **WHEN** a handler opens the case
- **THEN** the panel shows the error with a retry, never an empty plan
