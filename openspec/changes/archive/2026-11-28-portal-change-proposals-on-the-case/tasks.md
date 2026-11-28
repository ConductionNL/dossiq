# Tasks: portal-change-proposals-on-the-case

Tier: V1. Kind: config. Half: portaliq `change-proposal-queue`; dossiq row 2.21.

## 1. The resident's proposal

- [x] 1.1 (`CitizenManifest::proposeCaseChangeAction()`, `mijnZaken.rowActions`; `PortalCaseDeclarationsTest::testAResidentMayProposeOnlyWhatTheySupplied`. Board PtVoorstelBeoordelen also draws a proposed Woo period; the period lives inside `wooRequest`, which a top-level `proposable` list cannot name, so it is left out and flagged) `proposeCaseChange` in `citizenActions()` and its id in `mijnZaken.rowActions` (design D1).
  - unit: `PortalContributionProviderTest` asserts the action, `proposable` `['title', 'description']`, and the row action id

## 2. The handler's queue

- [x] 2.1 (`register.d/77-portaliq-change-proposals.json`; placed as the Proposals tab of the case panels, as board PtVoorstelBeoordelen draws it, not a grid panel: design D2 amended; `PortalCaseDeclarationsTest::testTheCaseDeclaresTheProposalQueue`, `LeafIntegrationDeclarationsTest`, vitest `siblingLeavesOnTheCase.spec.js`) `portaliq-change-proposal-queue` in `case.linkedTypes` through `lib/Settings/register.d/77-portaliq-change-proposals.json`, and the integration widget on `CaseDetail` (design D2).
  - unit: a schema test asserts the linked type; `npm run check:manifest`

## 3. Live check

- [x] 3.1 (done 28 Nov on a sandbox instance: NC 34.0.6, MariaDB, OpenRegister main, dossiq and portaliq development. A dev-login citizen session whose subject is the case's `portalSubject` lists the case on My cases and proposes the title "Wmo-melding: hulp bij het huishouden en boodschappen" (`POST /portal/api/proposals`, queued). The handler finds "Proposals (1)" under the case's Actions menu, reads Now/Proposed, presses Accept, and the case carries the new title (the page header shows it after a reload). The pass found the reviewer queue refusing everyone, admins included: portaliq's `PortalCaseAccessGuard::mayRead()` named the record in `filters.id`, which OpenRegister reads as a property filter. Fixed in portaliq (cloud/b-dossiq-dep-case-read-by-ids). Design D3: the served contribution carries the `proposeCaseChange` action; portaliq strips it from `mijnZaken.rowActions` by design (`RowActionResolver`: a propose-change has its own surface), and the site mounts the form on the case detail block from the action. The site page itself was not rendered (no portal site configured in the sandbox).) (live pass, decision 139; portaliq's leaves and site form are on portaliq development) With portaliq T05 and T06 landed: a resident proposes a new title from the portal, the handler sees it under "Voorgestelde wijzigingen" on the case and accepts it, and the case carries the new title. Record in the PR whether the portal showed the propose button (design D3).

## 4. Validation

- [x] 4.1 (28 Nov: `openspec validate --strict` valid; this closing PR changes no code, so lint and `composer check:strict` give the same results as development) `openspec validate portal-change-proposals-on-the-case --strict`, `npm run lint`, `composer check:strict` once before push.
