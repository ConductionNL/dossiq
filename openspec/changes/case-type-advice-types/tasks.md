# Tasks: case-type-advice-types

- [x] 1.1 `caseType.adviceTypes` in `lib/Settings/register.d/93-case-type-advice-types.json`.
  - `tests/vitest/caseTypeAdviceTypesCard.spec.js`
- [x] 2.1 `MandatoryAdviceRequests::placeFor`: one mandatory consultation per mandatory advice type not yet on the case, to the default advisor, due after the default term.
  - `tests/Unit/Service/Consultation/MandatoryAdviceRequestsTest.php`
- [x] 2.2 `MandatoryAdviceOnReceiptListener` on the created and the draft sent events, queueing `MandatoryAdviceJob`, which places as the system and logs a failure.
  - `tests/Unit/AppInfo/DraftIsNotReceivedRegistrationTest.php`
  - `tests/Unit/BackgroundJob/MandatoryAdviceJobTest.php`
- [x] 3.1 The Advice on this case type card on the Phases and tasks tab (`src/menu-layout.simple.json`).
  - `tests/vitest/caseTypeAdviceTypesCard.spec.js`
- [x] 3.2 Dutch and English strings.
- [x] 4.1 Live: a case type with a mandatory Brandveiligheid advice; a received case carries the request, and the step to Besluit is refused until it is answered (live lane). Live red found and fixed: answering the request (`POST /api/consultations/{id}/response`, and the case link's collect) left its obligation open, so the step stayed withheld after the advice was in; `ConsultationService::submitResponse` now meets it as `updateStatus` does.
  - `tests/e2e/case-type-advice-types.spec.ts` (NC 34 + PostgreSQL 16, OpenRegister main, decidiq development: 2/2)
  - `tests/Unit/Service/ConsultationServiceTest.php`
