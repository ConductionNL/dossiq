# Tasks: admin-settings-tabs

## 1. Build

- [x] 1.1 Raise `@conduction/nextcloud-vue` to ^2.259.0 (the first release with `CnAdminSettingsShell` `tabInFragment`).
- [x] 1.2 `AdminRoot.vue` passes `tabInFragment`; `tabStorageKey` stays as the fallback.
- [x] 1.3 The settings entry rewrites an old `?tab=<id>[#section-<x>]` address to `#<id>` before mount and scrolls to the named section (`src/utils/adminTabFragment.js`, vitest).
- [x] 1.4 `EmailSettings` folded into `AdminSettings` delegation: the mailbox keys move to `AdminSettings::getAuthorizedAppConfig()`, the empty panel and its template are removed, `info.xml` registers one admin panel (PHPUnit).

## 2. Verify

- [x] 2.1 e2e spec `tests/e2e/admin-settings-tabs.spec.ts` written: `#system` opens System, an old `?tab=advanced` address lands on `#advanced`, switching tabs writes the fragment.
- [x] 2.2 Playwright run of 2.1 on a live instance and axe on `#system` (live lane). Sandbox NC 34.0.6 + MariaDB, OpenRegister main, development 7423f610: 2 passed, 1 red (`an older ?tab= address`: the section was scrolled to before the ZGW connection table above it loaded, viewport ratio 0); `scrollToWhenDrawn` now keeps it in view while the page settles (vitest), then 9/9 passed (`--repeat-each=3`). axe (WCAG 2.0/2.1/2.2 A+AA tags) on `#system`: 0 violations, app scope and whole page.
- [ ] 2.3 The settings-floor speed check (decision 28 Nov: total <= core Sharing page + 150 ms, first content <= Sharing's first content + 150 ms, same run). RED on the sandbox reference stack (nginx, php-fpm 8.3 static 12 + opcache, MariaDB, APCu, Redis; 2 server cores; nc-vue measurePage, 7 warm loads, a real reload each time), two rounds: `#system` +542 / +437 ms over the Sharing floor (1032 / 1014 ms), first content 1220 / 1224 ms against 942 / 926; `#advanced` +718 / +738 ms, first content 1512 / 1340. One load reads `GET /api/settings` five times on `#system` and six on `#advanced` (`AdminRoot.loadRegisterConfiguration` plus one per `CnSettingsFieldsSection`, which shares reads only within a section), next to 15-17 other reads.
