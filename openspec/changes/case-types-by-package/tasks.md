# Tasks: case-types-by-package

## 1. Page
- [x] 1.1 `rowGroups` on `CaseTypes` in `src/manifest.json` and `src/menu-layout.simple.json`.
- [x] 1.2 Steps and Fee columns on both.
- [x] 1.3 l10n: en/nl keys, `l10n/nl.js` rebuilt.

## 2. Endpoint
- [x] 2.1 `PackageController::index` is `NoAdminRequired`; a non-admin gets id, title, summary and version only, decided before the catalogue is read.
- [x] 2.2 `PackageControllerTest::testANonAdminReadsOnlyTheNames`.

## 3. After the nextcloud-vue release
- [x] 3.1 Bump `@conduction/nextcloud-vue` once a release holds #2590 and #2595 (until then the Steps column and the sections do not render; the rest of the page is unchanged).
  - 2.273.0 holds both: the bump landed in #7616; the vendored manifest schema in `tests/schemas/` follows it (2.209.0).
- [ ] 3.2 Live: with handelsregister-inschrijving, -mutaties, -kwaliteit and bezwaar-beroep installed, the page shows their sections with 5, 9 and 7 case types.
