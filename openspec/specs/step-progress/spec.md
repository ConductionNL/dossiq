# step-progress Specification

**OpenSpec changes**: [step-progress](../../changes/archive/2026-11-30-step-progress/) _(archived 2026-11-30)_

## Purpose

Show where a case stands in its statuses, in the case list and on the case page, and mark a status it skipped.

## Requirements

### Requirement: A case type turns on step progress

A case type SHALL carry `stepProgress` (boolean, default false). With it a case of that type SHALL show its step chip in
the case header and SHALL draw a status it passed without reaching as missed in the stage strip and the step column.
Without it the case page SHALL look as before.

#### Scenario: A KvK annual-account case
@e2e exclude covered by tests/vitest/manifestStepProgress.spec.js::shows the steps chip in the case header only for a case type with stepProgress and tests/vitest/manifestStepProgress.spec.js::marks a skipped status missed in the stage strip where the case type says so and tests/vitest/manifestStepProgress.spec.js::turns it on for every case type of the handelsregister packages (vitest)

- **GIVEN** a case of a type from the handelsregister packages, which set `stepProgress: true`
- **WHEN** the case page opens
- **THEN** the header shows "Stap 4 van 5" and a skipped status is red with "Gemist" beside it

#### Scenario: Any other case type
@e2e exclude covered by tests/vitest/manifestStepProgress.spec.js::shows the steps chip in the case header only for a case type with stepProgress and tests/vitest/manifestCaseStatusBadge.spec.js::gives way to the step chip on a case type with stepProgress (vitest)

- **GIVEN** a case of a type without `stepProgress`
- **WHEN** the case page opens
- **THEN** the header shows no step chip and no status reads as missed

### Requirement: The case list and the case page show the step progress

The Cases list SHALL offer a `step` column (`widget: "steps"`, hidden by default, not sortable) that shows "Stap x van y"
and a dot per status, reading the case's blueprint. The case page SHALL declare a `steps` header chip gated on
`@context.caseType.stepProgress`, and its `case-stages` widget SHALL set `missedWhenSkipped` to
`caseType.stepProgress`.

#### Scenario: A list that shows the step
@e2e exclude covered in part by tests/vitest/manifestStepProgress.spec.js::offers a hidden, unsortable steps column on the Cases list, read per case (vitest): the Cases list offers the step column and reads it per case; the rendered "Stap x van y" text, its dots and the screen reader name are not drawn in a browser
@e2e exclude covered by tests/vitest/manifestStepProgress.spec.js::offers a hidden, unsortable steps column on the Cases list, read per case (vitest); the dots and the step's name for a screen reader are drawn by nextcloud-vue's steps widget

- **GIVEN** a saved view whose `columns` include `step`
- **WHEN** the work queue renders
- **THEN** each case shows "Stap x van y" with its dots, and a screen reader hears the step's name
