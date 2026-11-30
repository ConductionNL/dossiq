## 1. Board

- [x] 1.1 Draw the beschikking chain on `DqCaseDecisions`: every beschikking in issue order with its
  number, "Geldt" or "Vervangen door B-2026-000124", and the actions "Wijzigingsbeschikking
  maken" and "Intrekkingsbeschikking maken" on a signed one. (UI waits for board DqCaseDecisions
  chain, decision 162)
  - Drawn: the published board DqCaseDecisions has the section "Beschikkingen van deze zaak" (issue
    order, "Vervangen door B2", "Geldt nu" with one action "Correctie starten", a "Concept" draft
    "gestart vanuit B3"). The board draws ONE action, so the case page offers the
    wijzigingsbeschikking; an intrekkingsbeschikking stays on the API (`decisionType: withdrawal`).

## 2. Case page

- [x] 2.1 Render the chain on the case page as the board shows it, reading the case's
  beschikkingen (`caseId`, `supersedes`, `supersededBy` are facetable). (UI waits for board
  DqCaseDecisions chain, decision 162)
  - Card `case-decision-chain` (record-list) on the Decisions tab after the decision letter
    (`src/menu-layout.simple.json`), read from `GET /api/cases/{id}/decision-letters`
    (`CaseDecisionLetterChainController::index` through `DecisionLetterChainReader`, case read access): `DecisionLetterChain` orders the case's
    beschikkingen and gives each its state (in force while signed and naming no successor, replaced,
    draft), the number that replaced it, its issue date, and for a draft correction the number it
    corrects. The route exists because the pill names the successor's NUMBER, which the stored
    `supersededBy` (an id) does not carry. Tests: `DecisionLetterChainTest`,
    `DecisionLetterChainReaderTest`, `BeschikkingRepositoryByCaseTest`, `CaseDecisionLetterChainControllerTest`.
    Named generically (decision 182, gate-119), not after the procedure.
- [x] 2.2 Wire the two actions to `POST /api/beschikkingen/{id}/successor` and show a refusal's
  sentence as it comes back. (UI waits for board DqCaseDecisions chain, decision 162)
  - The board's one action "Correctie starten" is the row action on the beschikking in force:
    `POST /api/beschikkingen/{id}/successor?decisionType=amendment`, then the list is read again; a
    refusal shows under the list.
- [x] 2.3 e2e: a case with a beschikking and two corrections lists all three in issue order with
  in force / replaced. (live pass, decision 139)
  - `tests/e2e/decision-letter-chain.spec.ts`, 3/3 green live on 29 Nov 2026 on an own sandbox
    (NC 34.0.6 on PostgreSQL 16, OpenRegister main, dossiq development): the route's order and
    states, the card's three rows with Replaced by <number> / In force now, Start a correction on the
    one in force only, and clicking it adds a draft "started from" that number while the original
    reads as replaced. The fixture makes the corrections through the successor route itself.
    The live run found that corrections made within one second sorted by number; `DecisionLetterChain`
    now breaks such ties on the chain (a correction follows what it corrects), with a unit test.
