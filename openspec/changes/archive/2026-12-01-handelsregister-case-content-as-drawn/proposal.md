---
kind: config
---

# Proposal: handelsregister-case-content-as-drawn

## Why

The board comparison of 1 Dec 2026 (lane DQ item 2) found three configuration gaps on the KvK case pages:

- **Eenmanszaak (DqCaseSoleProprietorship):** the case showed "Vereist veld ontbreekt: datumInschrijving / Identiteitsbewijs" while the board has the KVK-nummer issued at the counter and "Inschrijving bevestigen" ready. The board also says the counter keeps no copy of the ID ("kopie ID wordt niet bewaard, alleen de controle"), so a required ID document can never be met. And the step chip counted seven statuses where the board draws five steps.
- **Jaarrekening (DqCaseAnnualAccounts):** the board draws five steps (Termijn bewaken, Deponering missed, Te laat gesignaleerd, Signaal aan het OM current, Afgesloten); the package had four. The "Wat nu?" card read "Daarna: naar stap 3, besluit", a decision that does not exist: late filing is no decision of KVK and has no bezwaar.

## What changes (configuration only, plus one palette name)

1. Counter registrations (eenmanszaak, samenwerkingsverband) guard "Inschrijving bevestigen" on `datumIdentiteitscontrole` instead of an `Identiteitsbewijs` document.
2. The waits on the applicant in the shared registration lifecycle (`Afspraak gepland`, `Wacht op aanvulling`) are side statuses (`offPath`), so the step count matches the boards: stap 4 van 5 for a counter registration, n van 4 otherwise.
3. Jaarrekening: a new status `Te laat gesignaleerd` (the automatic late mark), `Te laat` becomes "reminded, signal being prepared", `Ontvangen` moves to step 2 with role `review`. Five steps as drawn; header buttons unchanged. Its own `nextStep.stages` ("Wat nu? Signaal aan het OM verzenden", "Geen besluit van KVK, dus geen bezwaar").
4. Example set `kvk`: HR-2026-0412 carries `datumInschrijving` (number issued today at the counter); HR-2026-0349 walks Wacht op deponering, Te laat gesignaleerd, Te laat.
5. `StatusTypePalette`: `Te laat gesignaleerd` is red (the generator refuses a status name without a board colour).

Generic mechanisms used, none added: `offPath`, `nextStep.stagesFrom`, `requiredField` guards, step progress.

## Decisions to confirm

- Status names stay as shipped (Beoordeling for the board's step "Inschrijving"): renaming changes status ids on installed instances. The step chip and dots match; the strip labels are the status names.
- Samenwerkingsverband follows the eenmanszaak (same counter, same rule on the ID copy).
