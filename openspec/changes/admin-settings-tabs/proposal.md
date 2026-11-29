# Proposal: admin-settings-tabs

## Summary

Adoption of the fleet change `admin-settings-tabs` (hydra#797, ADR-004 Settings) in dossiq. dossiq's admin page is already one `CnAdminSettingsShell` with underline, lazy tabs (`general`, `system`, `integrations`, `mail`, `map-layers`, the package tabs, `substitution`, `advanced`), so the work is "props only" (hydra `openspec/changes/admin-settings-tabs/tasks.md`, row 2):

- The shell keeps the open tab in the address fragment (`tabInFragment`, nextcloud-vue 2.259.0, nextcloud-vue#2487). `tabStorageKey` stays as the fallback when the fragment names no tab.
- An address in the old form (`?tab=<id>`, optionally followed by `#section-<x>`) still opens that tab: the settings entry rewrites it to `#<id>` before the page mounts, and scrolls to the section the old address named once its tab has drawn. The manifest, `connections.json` and the in-page links keep working unchanged.
- The separate `EmailSettings` panel (an empty form registered only to delegate the mailbox keys) is folded into the page's own delegation: `AdminSettings::getAuthorizedAppConfig()` now hands out the mailbox keys of the `mail` tab, and `appinfo/info.xml` registers one admin panel.

The tabs and their ids stay as the boards draw them (DqInstellingenAlgemeen, DqBeheerinstellingen, DqBeheerGeavanceerd, DqVthInstellingen).

## Scope

`package.json`/lock, `src/settings.js`, `src/utils/adminTabFragment.js`, `src/views/settings/AdminRoot.vue`, `lib/Settings/AdminSettings.php`, `lib/Settings/EmailSettings.php` (removed), `templates/settings/email.php` (removed), `appinfo/info.xml`, tests. No schema change, no data change.
