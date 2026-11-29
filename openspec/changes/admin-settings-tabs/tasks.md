# Tasks: admin-settings-tabs

## 1. Build

- [x] 1.1 Raise `@conduction/nextcloud-vue` to ^2.259.0 (the first release with `CnAdminSettingsShell` `tabInFragment`).
- [x] 1.2 `AdminRoot.vue` passes `tabInFragment`; `tabStorageKey` stays as the fallback.
- [x] 1.3 The settings entry rewrites an old `?tab=<id>[#section-<x>]` address to `#<id>` before mount and scrolls to the named section (`src/utils/adminTabFragment.js`, vitest).
- [x] 1.4 `EmailSettings` folded into `AdminSettings` delegation: the mailbox keys move to `AdminSettings::getAuthorizedAppConfig()`, the empty panel and its template are removed, `info.xml` registers one admin panel (PHPUnit).

## 2. Verify

- [x] 2.1 e2e spec `tests/e2e/admin-settings-tabs.spec.ts` written: `#system` opens System, an old `?tab=advanced` address lands on `#advanced`, switching tabs writes the fragment.
- [ ] 2.2 Playwright run of 2.1 on a live instance, axe on `#system`, the settings-floor speed check (live lane).
