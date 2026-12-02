# Design: buildiq-pages-get-routes

- `src/utils/manifestRoutes.js`: `manifestRouteOptions(component)` holds the options `routesFromManifest` already used, so a late page is decorated exactly like a bundled one (the permission meta is what `permissionGuard` reads; a late admin page must not skip it). `followManifestPages(router, manifest, landed, options, lib)` adds the routes once `landed` settles (a failed load counts) and installs nextcloud-vue's hold on unmatched navigations; it returns the sync function so `main.js` can call it again when the edited pages change.
- `src/main.js`: keeps the promise of `loadPersistedOverrides()` and passes it in; a `watch` on `editedManifest.pages` adds the routes of pages a Save brings.
- The library helpers are passed in rather than imported by name, so a release without them is a no-op instead of an import error, the pattern `registerMyTeamSource` already follows.
