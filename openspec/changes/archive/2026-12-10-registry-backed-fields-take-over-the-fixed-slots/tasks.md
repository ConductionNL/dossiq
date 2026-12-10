# Tasks: registry-backed-fields-take-over-the-fixed-slots

Opened 9 Dec 2026 by lane dossiq-a4 for dossiq#3188 part 3 (parts 1 and 2:
dossiq#9238, nextcloud-vue#3396, dossiq#9242).

## 1. Pin

- [x] 1.1 The requester picker's person and company sources have a test that
      fails when the emitted selection changes (`requester`,
      `initiatorType`, `initiatorSourceId`, `initiatorDisplayName`).
      Existing: `initiatorPickerModal.spec.js`, `requesterProjection.spec.js`.
- [x] 1.2 The location dialog's address search and save have a test that
      fails when the stored `case-location` fields change.
      Existing: `caseLocationRecordGolden.spec.js` (22 passed with 1.1, 9 Dec).
- [x] 1.3 `POST /api/people/lookup` keeps its guard and audit record: a test
      that fails without them. Existing: `PersonNumberLookupTest`,
      `PersonNumberLookupEdgeTest`; new: the guard refuses before integriq.

## 2. Ask integriq which providers it has

- [x] 2.1 Not needed. The requester switch is backend and asks integriq's
      resolver in-process (design decision 2), and the location search already
      goes through integriq (task 5). A frontend provider check was built
      (e139407d) and removed again in the same PR, so no dead code ships.

## 3. Requester, person

- [x] 3.1 When OpenRegister's BRP lookup is not connected,
      `PersonRegistryLookup` resolves through integriq's `brp` property
      source, after dossiq's BSN guard (design decision 2).
- [x] 3.2 The resolved record is mapped to the same selection as today.
- [x] 3.3 Without `brp`, the source is unchanged.
      9 Dec (dossiq-a4): `PersonRegistryLookup::registryAnswer`, two new
      `PersonRegistryLookupTest` cases (integriq answers; the guard still
      refuses first). People tests 42 OK.

## 4. Requester, company (KvK initiator)

- [x] 4.1 When OpenRegister's KvK lookup is not connected, `CompanyNumberLookup`
      asks integriq's `kvk` property source (design decision 2).
- [x] 4.2 Same stored `kvkCompany` row as today; without integriq, or when it
      cannot resolve, the notice that no registry is connected stands.
      9 Dec (dossiq-a4): `RegistryPropertySource` + tests (4), two new
      `CompanyNumberLookupTest` cases; catch allowlist entry (degradation),
      ceiling 234 to 235.

## 5. Case location

- [x] 5.1 Already true, no change: the dialog's `CnAddressSearch` asks
      `/apps/integriq/api/pdok` first (`appCandidates` integriq, then
      openconnector; ADR-022, browsers never call PDOK), `caseLocationApi`
      reads integriq's normalised `bagAddressId` and `parcel`, and the BAG
      check on save (`/api/locations/bag-check`) reads the BAG through
      integriq. 9 Dec (dossiq-a4), read in nextcloud-vue 2.312.0-dev and
      `src/services/caseLocationApi.js`.
- [x] 5.2 Without integriq, openconnector's proxy answers, else the dialog's
      typed-address fallback; unchanged.

## 6. Docs

- [x] 6.1 The docs say the requester lookups ask integriq when OpenRegister
      has no registry connected (`docs/Integrations/brp-and-kvk.md`, en + nl).
- [ ] 6.2 Depth-study rows A6, A7, A8 and B1 updated.
      Not found in this repo on 9 Dec (dossiq-a4); the study lives with the
      coordinator. Left open.
      Archived 10 Dec 2026 with 6.2 unticked: depth-study rows updated off-fleet
      by the laptop coordinator (coordinator DECISION 10 Dec 21:12:10Z).

## 7. Live

- [x] 7.1 With integriq installed (no OpenRegister registry connected): pick a person, a company and an address on
      a new case; the case card shows the same as with dossiq's own lookups.
      - Live 10 Dec 2026 (integriq-a5; NC 34.0.6 + PostgreSQL 16, OpenRegister main 9decc964, integriq development
        7e38667 + #4634, dossiq development 166ad5a9 + this PR; integriq sources `brp-haalcentraal` and `kvk` pointed at
        a local Haal Centraal / KvK Zoeken stand-in, real PDOK). Path A, OpenRegister's BRP/KvK leaf answering: New case,
        Requester Person 999992041 and Organisation 90123481. Path B, OpenRegister's `lookupByBsn`/`lookupByKvkNumber`
        answering `unavailable` (no registry connected): the same flow with 999991723 and 90123473. The stand-in logged
        OpenRegister's field list on A and integriq's `DEFAULT_FIELDS` on B, so each path really answered. Both paths
        store the same `brpPerson` keys (birth, citizenServiceNumber, displayName, name, residence, indicatieGeheim) and
        the same `kvkCompany` keys (kvkNumber, tradeName, address). Both case cards show the requester name with
        Person/Company, and initiatorType/SourceId/DisplayName are set alike. Address: Add location, PDOK through
        integriq, BAG address saved with its designation (`source: bag`, 201) on both cases.
      - Found and fixed on the way: (1) path B never ran. `RegistryPropertySource` gated on the app container's `has()`,
        which is false for a service another app registers (Nextcloud's DIContainer::has() does not look in other apps'
        containers), while `get()` resolves it. The gate is gone; unit test red before, green after. (2) Every location
        save was refused (400): PDOK's 8-decimal coordinates exceed OpenRegister's 6-decimal number column; the record
        now rounds to 6 decimals (about 10 cm). Vitest red before, green after. (3) integriq's PDOK lookup served the
        first stored address for any id, so a street was saved instead of the picked address (integriq#4634, merged).
