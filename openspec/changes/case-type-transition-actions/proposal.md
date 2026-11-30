# Proposal: case-type-transition-actions

## Why

KvK demo: boards DqZaakEenmanszaak and DqZaakJaarrekening put a case's decisive moves in the page header as buttons ("Aanvulling vragen", "Weigeren (Hrb 5)", and "Inschrijving bevestigen" as the primary button). Ruben decided (30 Nov) that case transitions on the case page are buttons declared as case-type header actions, and that stage clicks keep working too. Today a case type can only order and promote the header actions the page declares (`headerActions`, `primaryAction`). It cannot add a status move.

## What changes

- `caseType.transitionActions`: an optional list of `{ id, label, to | transition, reason?, icon?, successMessage? }`. `to` is the target status type id. The case page reads it through nextcloud-vue `transitionActionsFrom: "@context.caseType.transitionActions"`, which adds each entry as a header action of type `transition`, so the case type's `headerActions` and `primaryAction` can name its id.
- A button moves the case through OpenRegister's `/transition`, the stage-click path, so the flow's guards, the claim-before-acting check and the closing result (CaseActionList's `resultTypeId` input) apply unchanged. It shows only while its move is open, and is disabled with the guard's sentence while blocked.
- The case type editor's Case page card offers `transitionActions`.
- The seed check that the shipped case types name only declared header actions now also accepts an id the same case type declares in its `transitionActions`.

## Depends on

nextcloud-vue #2593 (type `transition`, `transitionActionsFrom`), released from `main`. Until Dossiq's lock carries that release the key is ignored and the header stays as it is.

## Out of scope

- The KvK case type packages that declare the buttons (follow-up through `scripts/packages/handelsregister/`).
