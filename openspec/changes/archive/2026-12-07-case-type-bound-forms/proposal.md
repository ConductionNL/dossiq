---
kind: code
---

# Proposal: case-type-bound-forms

Board DqCaseTypeFields draws, under "Formulieren en ontvangst", the forms of other apps that open a case of the type, each with its owner, how many fields it maps and its state ("Koppeling klopt", or the finding code such as `required-unmapped`), plus what publishing does with a broken one. live-dossiq-3's pixel run 2 (7 Dec 2026) reported it missing. The card's own note said it "waits for an endpoint over IntakeFormBindingCheck".

The judging already exists: `BoundFormsCheck` asks OpenRegister for the forms submitting into the case schema (`FormDestinationDependentsEvent`) and judges the ones bound to the case type through `IntakeFormBindingCheck`. Publishing a case type uses it. It only kept the broken forms, because publishing only needs those.

## What changes

1. `BoundFormsCheck::boundForms()` lists every foreign form bound to the case type, fitting or not, with its mapped field count and its findings. The event dispatch moves into one private method that `assess()` shares.
2. `GET /api/case-types/{id}/bound-forms` (`CaseTypePhaseCardsController::boundForms`, `CaseTypePhaseCards::boundFormsFor`): one row per form with a line ("portaliq · 12 fields mapped", or the first finding), whether it fits, and the first finding's code. The case type is read with the caller's rights first. `CaseTypePhaseCards` now takes the bound-forms check in place of `CaseTypeHandlingInterface`, which it constructs itself because the reader holds no state.
3. The card `case-type-bound-forms` on the Fields tab, right under Forms and receipt. The pill reads "Mapping fits" (success) or the finding code (error), and a footnote says what publishing does with a broken form.
4. Dutch and English strings; the route in `openapi.json`.

The board shows the form's owning team ("eigenaar Team Vergunningen"). OpenRegister's `FormDependent` carries the author's user id, not a team, so the line names the owning app only.
