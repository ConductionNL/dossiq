# Tasks

- [x] 1 `lib/SetupCheck/ApiConsumerUserCheck.php`, registered in `Application::register`: success when every consumer has an enabled user (or there are none), a warning naming each consumer without one, a warning when the consumers cannot be read.
  - Unit: `tests/Unit/SetupCheck/ApiConsumerUserCheckTest.php` 4 tests (enabled user, none, five kinds of missing user named in order, unreadable).
- [x] 2 Strings in en and nl (`l10n/source`), `npm run l10n:build`, `npm run test:l10n` OK.
- [x] 3 Requirement REQ-PAA-05 synced into `openspec/specs/public-api-access/spec.md`.
