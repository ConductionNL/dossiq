# Tasks

- [x] 1 `lib/SetupCheck/ApiConsumerUserCheck.php`, registered in `Application::register`: success when every consumer has an enabled user (or there are none), a warning naming each consumer without one, a warning when the consumers cannot be read.
  - Unit: `tests/Unit/SetupCheck/ApiConsumerUserCheckTest.php` 4 tests (enabled user, none, five kinds of missing user named in order, unreadable).
- [x] 2 Strings in en and nl (`l10n/source`), `npm run l10n:build`, `npm run test:l10n` OK.
- [x] 3 Requirement REQ-PAA-05 synced into `openspec/specs/public-api-access/spec.md`.
- [x] 4 Live on Nextcloud 34.0.6 + PostgreSQL 16.16 (OpenRegister main 8530699a, this branch): `occ setupchecks` passed "Dossiq API consumers" with only consumers linked to `admin` and to `portal-bot`; after adding a consumer without a user ("Zonder gebruiker") and one whose user is disabled ("Uitgezet") it warned, naming exactly those two. Full PHPUnit 20,980 OK (4 skipped).
