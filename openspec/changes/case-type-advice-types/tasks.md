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
- [ ] 4.1 Live: a case type with a mandatory Brandveiligheid advice; a received case carries the request, and the step to Besluit is refused until it is answered (live lane).
  - Half done, 7 Dec 2026 (NC 34 + PostgreSQL 16, OpenRegister main 46816570, dossiq development f6016f14): Omgevingsvergunning given Brandveiligheid (mandatory, Brandweer, P4W) and Welstandstoets (optional, P3W); a case created through the object API queued one MandatoryAdviceJob, and cron placed ADV-2026-0001 Brandveiligheid for the Brandweer, mandatory, due 2027-01-04, open, and no Welstandstoets. The card shows both rows (Verplicht/Optioneel pills, Brandweer, 4/3 weken). Open: the refusal of the step to Besluit. In this sandbox decidesk is not installed, so `createConsultation` stops at raising the advice decision ("Decision service unavailable") after saving the row, before it places the obligation that holds the step; the job logs it. Needs an instance with the decision app.
  - Second pass, same day, decidiq development 49315da installed: the receipt placed ADV-2026-0001 Brandveiligheid without error and, through it, an open `advice` obligation (title Brandveiligheid, placed on Brandweer, due 2027-01-04, source the consultation). The step In behandeling -> Besluitvorming was still allowed: the shipped Omgevingsvergunning flow declares no `requiresSettled: [{kind: obligationOpen, obligationKind: advice}]` on that transition, and adding it to the workflowTemplate object through the object API did not change what the engine evaluated (the offered moves read the template the case resolves through its loader, which this pass did not trace). So the request and its obligation are verified; the refusal is the transition's declaration (status-transition-engine), to be checked on a case type that declares it.
