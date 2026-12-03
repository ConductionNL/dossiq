# Tasks: portal-labels-read-in-the-portals-language

- [x] **T01**: `OverviewWords` page-label words and `sayWritten()`; `PortalPages::$words` read-only; `forResident()` and the manifest group use it
  - PHPUnit `PortalPagesTest::testTheCompanysLabelsReadInTheLanguageOfTheCall`, `tests/Unit/Portal` 260 OK
- [x] **T02**: `l10n/en.json`, `l10n/nl.json` (+ `nl.js`): seven keys, Dutch unchanged
- [x] **T03**: Live (NC34 + PostgreSQL 16, 2026-12-03): Mijn KVK in English shows "Open cases of your company"; Dutch unchanged
