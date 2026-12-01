# case-management Delta: buildiq-pages-get-routes

## ADDED Requirements

### Requirement: A page added in buildiq opens in dossiq

A page an administrator adds to dossiq in buildiq edit mode SHALL get a route once the saved edits have loaded, with the same permission check as a bundled page. A link to that page opened before the edits have loaded SHALL wait for them and then open the page, not the dashboard. Without buildiq, or when the edits fail to load, dossiq SHALL keep the routes of its bundled pages.

#### Scenario: A deep link to an added page
@e2e exclude needs buildiq and a released nextcloud-vue with syncManifestRoutes; covered by tests/vitest/buildiqPagesGetRoutes.spec.js and the library's router tests

- **GIVEN** an administrator added a page "Bedrijven in behandeling" at `/company-queue` in buildiq edit mode
- **WHEN** a handler opens `/apps/dossiq/company-queue` in a new tab
- **THEN** that page opens, not the dashboard

#### Scenario: An added admin page keeps its permission
@e2e exclude covered by tests/vitest/buildiqPagesGetRoutes.spec.js

- **GIVEN** the added page declares `permission: admin`
- **WHEN** a handler who is not an administrator opens its address
- **THEN** `permissionGuard` sends them to the dashboard, as for a bundled admin page
