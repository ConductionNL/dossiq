# Tasks: drop-renamed-alias-routes

Blocked until a dossiq 1.0 release is planned.

- [ ] 1 Remove every `*LegacyPath` route in `appinfo/routes.php` except `payoutCallback#callbackLegacyPath`, and the
      delegates they call.
- [ ] 2 `RenamedRouteAliasesTest` asserts the old addresses are gone and the callback alias stays; drop the
      `tests/e2e/renamed-api-aliases.spec.ts` cases for removed aliases.
- [ ] 3 Release note names the removed addresses and their generic replacements.
