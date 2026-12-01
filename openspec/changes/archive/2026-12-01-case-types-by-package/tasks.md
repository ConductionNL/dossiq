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
- [x] 3.2 Live: with handelsregister-inschrijving, -mutaties, -kwaliteit and bezwaar-beroep installed, the page shows their sections with 5, 9 and 7 case types.
  - 1 Dec 2026, sandbox (NC 34.0.6 from git, PostgreSQL 16, php -S, OpenRegister main 7faaa7fa, dossiq development 46fc7359, nextcloud-vue 2.274.0; packages handelsregister-inschrijving/-mutaties/-kwaliteit and bezwaar-beroep installed with `occ dossiq:package:install`; signed in as a non-admin in dossiq-medewerkers).
    - Red first: the page read 20 rows a page and a section counts the rows on its page, so page 1 showed only "Eigen zaaktypen" and the KvK case types fell on pages 2 and 3.
    - Fix: `CaseTypes` reads the whole catalogue on one page (`pagination.limit` 200, both structures); test `tests/vitest/caseTypesByPackageReadsTheCatalogue.spec.js`.
    - Green after the fix: sections "Handelsregister: inschrijven" (5 zaaktypen · versie 1.0.0), "Handelsregister: kwaliteit, handhaving en producten" (7), "Handelsregister: mutaties" (9) and Bezwaar en beroep (1), own case types last; every registration row shows its steps and the fee € 85,15.
    - Note: the package summaries come in English under a Dutch interface (the packages ship one summary); each row reads its steps and fee in its own request (2 per row).
