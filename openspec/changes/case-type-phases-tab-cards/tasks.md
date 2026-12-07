# Tasks: case-type-phases-tab-cards

- [x] 1.1 `GET /api/case-types/{id}/handling`: the handling block of the effective case type through `CaseTypeHandling` (`CaseTypePhaseCardsController::handling`, `CaseTypePhaseCards::handlingFor`).
  - `tests/Unit/Service/CaseType/CaseTypePhaseCardsTest.php`
  - `tests/Unit/Controller/CaseTypePhaseCardsControllerTest.php`
- [x] 1.2 `GET /api/case-types/{id}/reusable-steps`: the type's reusable steps with a line and a usage count (`CaseTypePhaseCardsController::reusableSteps`, `CaseTypePhaseCards::reusableStepsFor`, `ReusableProcessStepService::usersOfSteps`).
  - `tests/Unit/Service/CaseType/CaseTypePhaseCardsTest.php`
  - `tests/Unit/Controller/CaseTypePhaseCardsControllerTest.php`
- [x] 2.1 Phases and tasks tab: the Handling, Reachable in the portal and Reusable steps cards, and the second Messages note (`src/menu-layout.simple.json`).
  - `tests/vitest/caseTypePhasesTabCards.spec.js`
- [x] 2.2 Dutch and English strings.
- [ ] 3.1 Live: the three cards on a seeded case type match board DqCaseType (pixel pass; live lane).
