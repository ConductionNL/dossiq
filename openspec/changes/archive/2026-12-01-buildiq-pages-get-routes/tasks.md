# Tasks: buildiq-pages-get-routes

### Task 1: Pages added in buildiq get routes
- **spec_ref**: `openspec/changes/buildiq-pages-get-routes/specs/case-management/spec.md#requirement-a-page-added-in-buildiq-opens-in-dossiq`
- **files**: `src/utils/manifestRoutes.js`, `src/main.js`
- [x] `manifestRouteOptions` shared by bundled and late routes
- [x] `followManifestPages` adds the routes once the saved edits land and holds an unmatched deep link until then
- [x] `main.js` wires it, and adds the routes of pages a Save brings
- [x] Test: `tests/vitest/buildiqPagesGetRoutes.spec.js`
- [x] Live: add a page in buildiq edit mode, open its address in a new tab (needs nextcloud-vue with #2581 released and the lock bumped)
  - 1 Dec 2026 (or-builder-3; NC 34.0.6 + MariaDB, OpenRegister main 23b20142, dossiq development 432d0f82 on
    nextcloud-vue 2.274.0, buildiq development): the page was added through buildiq's app-override endpoint
    (`PUT /apps/buildiq/api/app-overrides/dossiq`, the call edit mode's Save makes), not through the edit-mode
    screen. A fresh tab on `/apps/dossiq/company-queue` opened "Bedrijven in behandeling" for an administrator and
    for a handler (about 3 s on php -S); with the override cleared the same address fell to the dashboard. The
    second scenario failed: with `permission: admin` a handler's tab froze instead of going to the dashboard,
    because the library's hold guard kept sending the navigation `permissionGuard` turned away back to the page.
    Fixed in nextcloud-vue#2615 and re-checked live with it patched in (handler to the dashboard, administrator on
    the page). Left: raise nextcloud-vue to the release carrying #2615, then the edit-mode screen once.
  - 1 Dec 2026 (live-dossiq-1; NC 34.0.6 + PostgreSQL 16, php -S, OpenRegister main 454a5102, buildiq development
    aa2e1e0, dossiq development e22046ab with nextcloud-vue raised to 2.284.1, which carries #2581 and #2615): through
    the edit-mode screen as an administrator, buildiq menu > Edit page > Edit pages… > Add page > Done, reopen, the new
    row's Page settings: title "Live check page", route /live-check > Done (PUT app-overrides/dossiq 200). A fresh tab on
    /apps/dossiq/live-check opened the page (tab title "Live check page - Dossiq", the empty custom page), as did a
    navigation in the same tab. Control: with the override cleared the same address fell to My work. The handler and
    permission scenario was checked on 1 Dec morning (above) with #2615 patched in, now released.
  - Seen on the way, nextcloud-vue, not this change: in the Edit pages dialog a new page's row appears only after the
    dialog is reopened (CnEditPagesModal pushes onto `working.pages`; the save carries it).
