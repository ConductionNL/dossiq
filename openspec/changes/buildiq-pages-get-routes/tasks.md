# Tasks: buildiq-pages-get-routes

### Task 1: Pages added in buildiq get routes
- **spec_ref**: `openspec/changes/buildiq-pages-get-routes/specs/case-management/spec.md#requirement-a-page-added-in-buildiq-opens-in-dossiq`
- **files**: `src/utils/manifestRoutes.js`, `src/main.js`
- [x] `manifestRouteOptions` shared by bundled and late routes
- [x] `followManifestPages` adds the routes once the saved edits land and holds an unmatched deep link until then
- [x] `main.js` wires it, and adds the routes of pages a Save brings
- [x] Test: `tests/vitest/buildiqPagesGetRoutes.spec.js`
- [ ] Live: add a page in buildiq edit mode, open its address in a new tab (needs nextcloud-vue with #2581 released and the lock bumped)
