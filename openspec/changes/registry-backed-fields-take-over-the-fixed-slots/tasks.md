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

## 7. Live

- [ ] 7.1 With integriq installed (no OpenRegister registry connected): pick a person, a company and an address on
      a new case; the case card shows the same as with dossiq's own lookups.
