# Tasks: drop-renamed-alias-routes

Decided 27 Dec 2026: removed in the next beta, after checking that no offline client still queues the old inspection-result address (it posts to `/api/cases/{caseRef}/checklist-results`).

- [x] 1 Remove every `*LegacyPath` route in `appinfo/routes.php` except `payoutCallback#callbackLegacyPath`, and the
      delegates they call.
- [x] 2 `RenamedRouteAliasesTest` asserts the old addresses are gone and the callback alias stays; drop the
      `tests/e2e/renamed-api-aliases.spec.ts` cases for removed aliases.
- [x] 3 Release note names the removed addresses and their generic replacements.
