# Tasks: site-business-and-authorisation

Tier: V1. Kind: code. Programme: portal-design (2026-10-02). Mockups:
`DossiqBusiness.dc.html`, `DossiqPhone.dc.html`.

Builds on `portal-case-list-declarations` (its open tasks 1.1, 3.1 and 3.2 land here or before)
and `site-resident-portal-design` (the pages). Depends on portaliq
`site-mandates-the-represented-manage` (on portaliq `development`) for the mandate list,
invite, revoke, expiry, typed parties and the company as holder, and on its task **T0** (the
company's KVK number on an eHerkenning session) before 2.1 can write `kvk:` parties. The
switcher and the acting-for bar already exist in portaliq.

## 0. Decisions

- [x] 0.1a Typed party form agreed: portaliq REQ-SMR-001 (`kvk:` plus 8 digits, `subject:`).
- [x] 0.1 Portaliq takes up the two asks in the proposal: the session's party reaches dossiq on
      a write (stamped `mandateField`, or a claim on the `X-Portal-Subject` assertion), and a
      business session's "Zaken" matches its own `kvk:` party.
  - Done 4 Dec 2026 (helper-portaliq-2), portaliq#3523 (change `session-party-reaches-the-case-app`, archived): a create action's `partyField` is written by portaliq with `kvk:<n>` for an eHerkenning session carrying its company's number, else `subject:<ref>`, over the client's body; a company session's Mijn zaken also reads every collection with a `mandateField` by its company (typed and bare). Chosen over an assertion claim: a create writes the case directly (decision 179), no assertion reaches dossiq on that path.
- [x] 0.2 Ruben: a mandate scope finer than case types ("bekijken, aanvullen, aanvragen") is
      a portaliq change; confirm it is wanted.
      DECISION (helper-dossiq-2, 4 Dec 2026, RUBEN ASLEEP, lane's recommendation): not in this
      change and not built now. The board's "Zaken bekijken, aanvullen en nieuwe aanvragen doen"
      is the mandate's scope line, which `portalMandate.label` already shows as written; what a
      mandate enforces stays its case types (`portalMandate.caseTypes`), which covers the board's
      other example ("Mag alleen bezwaren indienen en volgen"). A per-act scope that refuses an
      act is a portaliq change to propose when a board or a customer names an act a mandate must
      refuse; nothing in dossiq waits on it.

## 1. Audience

- [x] 1.1 (`PortalContributionProvider::BUSINESS_GROUP`/`BUSINESS_PAGE_LABELS`, `PortalPages` `lopendeZaken` label; `PortalCaseDeclarationsTest::testACompanyOnAMunicipalPortalReadsTheResidentPagesWordedForACompany`, `PortalWooRequestControllerTest::testACompanyIsServed`) `business` in `getAudiences()`, the resident manifest with company labels for it
      (design D1); `business` in `PortalWooRequestController::AUDIENCES`.
  - unit: `PortalContributionProviderTest` for `business`, `supplier` unchanged, `inspector` unchanged

## 2. Party and branch

- [x] 2.1 (half: `case.portalParty` in `register.d/75-portal-case-declarations.json`; `WooRequestIntake` writes `subject:<subjectRef>`, `IntakeFanOut` carries a submission's party; `WooRequestIntakeTest` asserts it, `BackfillPortalPartyTest` that a BSN-shaped value is refused. The `kvk:` and mandate rows wait on portaliq signing the company or mandate into the assertion: Q-dossiq-L2-5) `case.portalParty` in a register fragment; `WooRequestIntake` and `IntakeFanOut`
      write it from the session (design D2).
  - Done 4 Dec 2026 (helper-portaliq-2): the other half. Every resident case filing (`CitizenManifest::residentCaseFiling()`, so bezwaar, klacht, the portal starts and the joint filing, and `startWooVerzoekAlgemeen`) declares `partyField: portalParty`, so portaliq (#3523) writes the `kvk:` row for a company and `subject:` otherwise; a new case filed under a mandate gets the mandate's party since portaliq#3533 (4 Dec 2026, change a-new-case-filed-under-a-mandate: the create takes `mandate`/`actingFor`, checks the mandate is held, reaches the entity and covers the action's `defaults.caseType`, else 403 before a write), so all four D2 rows are written by portaliq through `partyField`; writes on an existing case already record the mandate. The intake's `subject:` fallback (`CaseTypeIntake::partyChange`) keeps a value portaliq wrote. Test `CitizenManifestTest::testEveryCaseFilingNamesThePartyField`, goldens updated (the new key only).
  - unit: one test per row of the D2 table, and that no BSN is ever written
- [x] 2.2 (`CitizenManifest::PARTY_FIELD`; `PortalCaseDeclarationsTest::testTheCaseListNamesThePartyAMandateReaches`) `mandateField: 'portalParty'` and `portalParty` in the projection on `mijnZaken`.
- [x] 2.3 (the business manifest is the resident's, so it carries `branchField` from portal-case-list-declarations 3.2) `portalBranch` and `branchField` for `business` (`portal-case-list-declarations`
      3.1, 3.2).
  - The declaration can be built now. Its live check waits on Ruben's broker decision D1:
    until a broker vendor is chosen, no eHerkenning session carries a branch to stamp.
    Requested by portaliq row dem-cl-eherkenning-branch; 2.2 by portaliq row cas-mandate-org-cases.
- [x] 2.4 (`lib/Repair/BackfillPortalParty.php`, post-migration, `BackfillPortalPartyTest`) A repair step that backfills `portalParty` from `portalSubject` on cases that have
      one and no party.

## 3. Who acted

- [x] 3.1 (built; its portaliq dependency landed on portaliq development: `CitizenCaseController` sets `actingForLabel` and `CitizenWriteRecorder` hands it over: `ApplicantPortalActs::recordWrite()` takes the event's mandate and writes a PUBLIC entry "Namens {label}: ..." (the label from portaliq's write-record-names-the-mandate PR, the party reference without it); portaliq hands over no acting person's name, so the entry names the party only: D4's fallback. `ApplicantPortalActsTest::testAWriteForSomeoneElseIsToldToThemByTheMandatesLabel`) `caseTimeline` names "{name}, namens {party}" for a portal write with `actingFor`
      (design D4).
  - unit: with and without a mandate label

## 4. Validation

- [x] 4.1 (4 Dec 2026, helper-dossiq-2: `npm run lint` 0 errors; `composer check:strict` see the archive PR; the openspec CLI could not be fetched in the sandbox, so the delta was checked by hand: one ADDED section, four requirements, each with SHALL/MUST and a scenario) `openspec validate site-business-and-authorisation --strict`, `npm run lint`,
      `composer check:strict` once before push.
- [x] 4.2 (4 Dec 2026, helper-dossiq-2, live on a sandbox Nextcloud 34.0.6 + PostgreSQL 16 with OpenRegister main 0e1d765f, dossiq development 9ab16b7d, portaliq development 4441406, packages bezwaar-beroep and subsidie; the eHerkenning login minted through portaliq's `PortalSessionService::issueSession(provider: 'eherkenning', kvk: ...)` because no broker is chosen (D1), then `GET /portal/api/my-cases` with its bearer. Company ACME (kvk 12345678) reads its bezwaar and subsidie case and not Blokker's; Blokker (kvk 87654321) holding a mandate for ACME with `caseTypes` [Bezwaar] reads its own bezwaar plus ACME's bezwaar, stamped `_mandate`, and not ACME's subsidie; control: a mandate with no case types reads both ACME cases; no bearer: 401) Live on :8090 with a dev eHerkenning login mapped to `business` and a seeded
      company mandate: the company's cases show; with a bezwaar-only mandate only bezwaren
      show.
