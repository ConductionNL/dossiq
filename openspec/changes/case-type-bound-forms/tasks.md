# Tasks: case-type-bound-forms

- [x] 1.1 `BoundFormsCheck::boundForms()`: every foreign form bound to the type, judged or not.
  - `tests/Unit/Service/Intake/BoundFormsCheckAssessTest.php`
- [x] 1.2 `GET /api/case-types/{id}/bound-forms`, read-guarded, rows with a line, `fits` and `problem`.
  - `tests/Unit/Service/CaseType/CaseTypePhaseCardsTest.php`
  - `tests/Unit/Controller/CaseTypePhaseCardsControllerTest.php`
- [x] 2.1 The Forms that open this case type card on the Fields tab.
  - `tests/vitest/caseTypeBoundFormsCard.spec.js`
- [x] 2.2 Dutch and English strings; `openapi.json`.
- [x] 3.1 Live: a portaliq form bound to a case type shows with its mapping state, and a required field without a mapping shows `required-unmapped` (needs portaliq; live lane).
  - 7 Dec 2026 (live-dossiq-1): NC 34.0.6 + PG 16, OpenRegister main, dossiq development e03559c0, portaliq, buildiq and decidiq development, menu_structure simple. A published case type with `intakeRequirements.requiredBeforeCreation: [description]` and two published buildiq registrationForms with `targetApp: portaliq` (signed-in, `isPublic: false`), each with a published portalFormBinding: one maps title and description, one maps title only. `GET /api/case-types/{id}/bound-forms` answers both rows, and the Fields tab card shows them: "buildiq · 2 fields mapped" with the pill Mapping fits, and "buildiq · This case type asks for "description" before a case exists, and no answer or fixed value of the intake form fills it." with the pill `required-unmapped`. The same forms marked public answer `destination-not-public`, because the case schema takes no anonymous create.
  - Found on the way, a portaliq red: the row is buildiq's announcement of the form, and portaliq's own announcement of the binding carries no fixed `caseType`. `DestinationMapping::referencedSlug()` reads the slug from the end of `$ref`, but the live case schema stores `"$ref": 43` (the schema id), so `typeProperty()` finds no property and the binding is not seen as bound to the case type. Handed off in builders-idle.md.
