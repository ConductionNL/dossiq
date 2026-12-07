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
- [x] 3.1 Live: the three cards on a seeded case type match board DqCaseType.
  - 7 Dec 2026, NC 34 + PostgreSQL 16, php -S, OpenRegister main 46816570, dossiq development f6016f14, user admin in nl, Omgevingsvergunning: Afhandeling (Behandelende groep, Valt toe aan "Niemand: de groep pakt op uit de wachtrij", Automatische berichten, Intakescherm with its note), Bereikbaar in het portaal (DigiD, eHerkenning, zaaknummer row "Beschikbaar zodra ..."), Herbruikbare stappen (empty text), and the two-sentence Berichten note, in board order under Berichten aan de aanvrager. Found live and fixed in the same PR: the automatic messages `status-changed` and `decision-made` (added to CaseTypeHandling::MESSAGES by instance-notice-texts) read as their codes; the map labels them and the vitest now reads the vocabulary from the class.
