# Tasks: registry-backed-fields-take-over-the-fixed-slots

Opened 9 Dec 2026 by lane dossiq-a4 for dossiq#3188 part 3 (parts 1 and 2:
dossiq#9238, nextcloud-vue#3396, dossiq#9242).

## 1. Pin

- [ ] 1.1 The requester picker's person and company sources have a test that
      fails when the emitted selection changes (`requester`,
      `initiatorType`, `initiatorSourceId`, `initiatorDisplayName`).
- [ ] 1.2 The location dialog's address search and save have a test that
      fails when the stored `case-location` fields change.
- [ ] 1.3 `POST /api/people/lookup` keeps its guard and audit record: a test
      that fails without them.

## 2. Ask integriq which providers it has

- [x] 2.1 A frontend service answers the provider ids from
      `GET /apps/integriq/api/property-sources`, once per page; a missing
      app, an error or an empty list answers none.
- [x] 2.2 Unit tests: provider listed, app missing, error, empty list.
      9 Dec (dossiq-a4): `src/services/propertySources.js`,
      `tests/vitest/propertySources.spec.js` 4 passed.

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

- [ ] 5.1 With `bag` listed, the dialog's address search uses integriq's
      `bag/suggest` and `bag/resolve`; the saved `case-location` row has the
      same fields as today, `source` naming integriq.
- [ ] 5.2 Without `bag`, `PdokLocatieserverService` stays the search.

## 6. Docs

- [ ] 6.1 The case type docs say a field can name a register and that the
      requester and location ask integriq when it is installed.
- [ ] 6.2 Depth-study rows A6, A7, A8 and B1 updated.

## 7. Live

- [ ] 7.1 With integriq installed: pick a person, a company and an address on
      a new case; the case card shows the same as with dossiq's own lookups.
