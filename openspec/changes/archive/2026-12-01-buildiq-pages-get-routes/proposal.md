# Proposal: buildiq-pages-get-routes

## Why

KvK demo gap 4. An administrator can add a page to Dossiq in Buildiq edit mode (a KvK work queue, a company page). The page arrives with the saved edits (Buildiq's app-override delta), after Dossiq built its router from the bundled manifest (`src/main.js`). The page therefore had no route: its menu entry and any link to it ended on the catch-all, which sends the reader to the dashboard. Pipelinq avoids this by holding its mount until the edits load; Dossiq mounts first on purpose (speed rule), so it needs the routes added afterwards.

## What changes

- Once the saved edits land, every page of the edited manifest that has no route gets one, built with the same options as the bundled pages (`manifestRouteOptions`: the renderer, `props` for a parameterised path, `meta.permission` for `permissionGuard`). A Save in edit mode adds the routes of its new pages too.
- A hard load of such a page waits for the edits instead of falling to the catch-all, then opens the page.
- The mechanism is generic and lives in nextcloud-vue (`syncManifestRoutes`, `holdUnmatchedNavigation`, nextcloud-vue#2581). Dossiq reads them through its `ncVue` namespace, so on a library release without them nothing changes and the bundled routes stay.

## Out of scope

- Removing the route of a page an edit removed (the reader may be on it).
- Pipelinq's own route rebuild; it can move to the same helpers later.
