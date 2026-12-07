---
kind: code
---

# Proposal: case-type-advice-types

Board DqCaseType (Fasen en taken, version 4) draws "Adviezen bij dit zaaktype": a table of the advice requests a case type knows (Adviestype, Verplicht, Standaardadviseur, Standaardtermijn) with "Adviestype toevoegen", and the line "Een verplicht advies maakt dossiq aan zodra de zaak bestaat". live-dossiq-3's pixel run 2 (7 Dec 2026) reported the card missing. `case-type-phases-tab-cards` built the tab's other cards and left this one, because there was no model behind it.

`consultation-management` already requires it ("Consultation types MUST be configurable per case type": Brandveiligheid mandatory with the Brandweer for 4 weeks, Welstandstoets optional with the Welstandscommissie for 3 weeks; a mandatory one is auto-created when a case of the type is created). The second half also exists already: a consultation with `mandatory: true` places an obligation that refuses the step to the decision until the advice is in. What was missing was the list on the case type and the placing.

## What changes

1. `caseType.adviceTypes` (register fragment `93-case-type-advice-types.json`, caseType 1.72.0): each entry has `name`, `mandatory`, `advisoryBody` (a reference into the advisory body registry) and `defaultTerm` (an ISO 8601 period in weeks or days). The list sits on the case type, like `variants`, so it is copied and versioned with the type.
2. `MandatoryAdviceOnReceiptListener` queues `MandatoryAdviceJob` when a case is received: created as anything but a draft, or a draft sent (`ReceiptMoment`, decision 180). The job runs as the system and asks `MandatoryAdviceRequests` to place one consultation per mandatory advice type that is not on the case yet. The consultation goes to the default advisor, is due after the default term (or the instance's default term), and is marked `mandatory`. It is queued rather than placed in the save because placing a consultation raises its decidesk decision, which fails closed. Receiving a case must not fail with it.
3. The card on the Phases and tasks tab (`case-type-advice-types`): a table edited in place, the advisor picked from the registry, the term from a list of weeks.
4. Dutch and English strings.

Not in this change: the advisory body registry's admin card (`help-dossiq-admin-advisory-bodies`, another lane), and moving a consultation onto a task (`advice-onto-task`).
