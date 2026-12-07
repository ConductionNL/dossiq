---
kind: code
---

# Proposal: case-type-phases-tab-cards

Board DqCaseType (Fasen en taken, version 4) draws four cards on the case type's Phases and tasks tab that the live tab lacks, and a second note under Messages to the applicant (live-dossiq-3 pixel run 2, 7 Dec 2026, APP RED "DqCaseType Fasen en taken"). Three of the four read data dossiq already has:

- **Afhandeling** (Handling): the handling block of `starter-content-and-templates` (`caseType.handling`: the default group, the default handler, the automatic messages and the intake screen), read through `CaseTypeHandling`, the one reader, so a case type that still keeps the legacy `defaultAssignee` shows that handler.
- **Bereikbaar in het portaal** (Reachable in the portal): `caseType.portalIdentityKind` (`portal-case-list-declarations`): an account (DigiD for a resident, eHerkenning for an organisation) always reaches a case; a case number with an e-mail address only when the type allows `reference`.
- **Herbruikbare stappen** (Reusable steps): `caseType.reusableSteps` (`starter-content-and-templates` 7.3), each step with its lead time and the case types that use it.
- The second note under Messages: a failed send still creates the case and the duty stays on the case as not met until it is sent or recorded otherwise.

The fourth card, **Adviezen bij dit zaaktype** (advice types per case type: mandatory or optional, default advisor, default term), has no model yet: the requirement exists in `consultation-management` ("Consultation types MUST be configurable per case type") but no case type property carries it and nothing creates a mandatory advice request when a case opens. It is out of this change and left to its own.

## What changes

1. `GET /api/case-types/{id}/handling` answers `CaseTypeHandling::block()` for the effective case type (`CaseTypePhaseCardsController`, `CaseTypePhaseCards`).
2. `GET /api/case-types/{id}/reusable-steps` answers the steps the type references, each with a line in the reader's language and how many case types use it; the users of all steps are read in one pass (`ReusableProcessStepService::usersOfSteps`).
3. Three cards on the Phases and tasks tab of the simple profile (`case-type-handling`, `case-type-portal-reach`, `case-type-reusable-steps`) and the second sentence in the Messages footnote (one toned note: a record list draws one).
4. Dutch and English strings.

Both endpoints read the case type with the caller's rights first; an unreadable type answers 404 like a missing one.
