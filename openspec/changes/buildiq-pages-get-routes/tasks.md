# Tasks: buildiq-pages-get-routes

### Task 1: Pages added in buildiq get routes
- **spec_ref**: `openspec/changes/buildiq-pages-get-routes/specs/case-management/spec.md#requirement-a-page-added-in-buildiq-opens-in-dossiq`
- **files**: `src/utils/manifestRoutes.js`, `src/main.js`
- [x] `manifestRouteOptions` shared by bundled and late routes
- [x] `followManifestPages` adds the routes once the saved edits land and holds an unmatched deep link until then
- [x] `main.js` wires it, and adds the routes of pages a Save brings
- [x] Test: `tests/vitest/buildiqPagesGetRoutes.spec.js`
- [ ] Live: add a page in buildiq edit mode, open its address in a new tab (needs nextcloud-vue with #2581 released and the lock bumped)
  - 1 Dec 2026 (or-builder-3; NC 34.0.6 + MariaDB, OpenRegister main 23b20142, dossiq development 432d0f82 on
    nextcloud-vue 2.274.0, buildiq development): the page was added through buildiq's app-override endpoint
    (`PUT /apps/buildiq/api/app-overrides/dossiq`, the call edit mode's Save makes), not through the edit-mode
    screen. A fresh tab on `/apps/dossiq/company-queue` opened "Bedrijven in behandeling" for an administrator and
    for a handler (about 3 s on php -S); with the override cleared the same address fell to the dashboard. The
    second scenario failed: with `permission: admin` a handler's tab froze instead of going to the dashboard,
    because the library's hold guard kept sending the navigation `permissionGuard` turned away back to the page.
    Fixed in nextcloud-vue#2615 and re-checked live with it patched in (handler to the dashboard, administrator on
    the page). Left: raise nextcloud-vue to the release carrying #2615, then the edit-mode screen once.
