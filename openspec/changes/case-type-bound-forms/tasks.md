# Tasks: case-type-bound-forms

- [x] 1.1 `BoundFormsCheck::boundForms()`: every foreign form bound to the type, judged or not.
  - `tests/Unit/Service/Intake/BoundFormsCheckAssessTest.php`
- [x] 1.2 `GET /api/case-types/{id}/bound-forms`, read-guarded, rows with a line, `fits` and `problem`.
  - `tests/Unit/Service/CaseType/CaseTypePhaseCardsTest.php`
  - `tests/Unit/Controller/CaseTypePhaseCardsControllerTest.php`
- [x] 2.1 The Forms that open this case type card on the Fields tab.
  - `tests/vitest/caseTypeBoundFormsCard.spec.js`
- [x] 2.2 Dutch and English strings; `openapi.json`.
- [ ] 3.1 Live: a portaliq form bound to a case type shows with its mapping state, and a required field without a mapping shows `required-unmapped` (needs portaliq; live lane).
