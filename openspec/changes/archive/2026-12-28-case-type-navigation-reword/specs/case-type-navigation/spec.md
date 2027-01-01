## MODIFIED Requirements

### Requirement: REQ-CTN-001 — The /api/manifest Delta Never Breaks The Shell

dossiq SHALL expose `GET /api/manifest` (authenticated, `#[NoAdminRequired]`), consumed by the frontend through `useAppManifest('dossiq', builtManifest, { mergeStrategy: 'delta' })`. Its menu payload SHALL always be empty: the case types a user pinned reach the shell as views of the Cases page (see "A pinned case type is a view of the case list"), never as navigation children. When there is nothing to add, the endpoint SHALL answer a no-op delta, and an anonymous caller SHALL be refused.

#### Scenario: Delta never breaks the shell
@e2e exclude covered by tests/Unit/Controller/ManifestControllerTest.php::testManifestReturnsEmptyWhenNoObjectService, tests/Unit/Controller/ManifestControllerTest.php::testManifestReturnsEmptyWhenNoCaseTypes, tests/Unit/Controller/ManifestControllerTest.php::testManifestAddsNothingWhenNoViewIsNeeded and tests/Unit/Controller/ManifestControllerTest.php::testManifestAnonymousReturnsUnauthorized (phpunit): each failure path is a server answer the shell only merges

- **GIVEN** OpenRegister is unavailable, no case types exist, or the user pinned no case type that needs a view
- **WHEN** the app shell fetches `/api/manifest`
- **THEN** the endpoint SHALL return a no-op delta `{ "menu": [] }`
- **AND** the app navigation SHALL render from the built manifest unchanged
- **AND** an anonymous caller SHALL be answered 401 with an empty body

### Requirement: A pinned case type is a view of the case list

The manifest delta SHALL add, for each case type a user pinned, a default view
of the Cases page filtering on that case type, and SHALL add no menu entry of
its own. The Woo request case type SHALL use the view the Cases page ships.

#### Scenario: A user pinned two case types
@e2e exclude covered by tests/Unit/Controller/ManifestControllerTest.php::testManifestReturnsAViewPerPinnedCaseTypeAndNoMenuEntries (phpunit): the views are part of the server's manifest answer, which the shell merges as it is
- GIVEN a user who pinned Klacht and Bezwaar
- WHEN the app loads its manifest
- THEN the Cases page has the default views case-type-<Klacht> and case-type-<Bezwaar>
- AND the menu has no My case types heading

## REMOVED Requirements

### Requirement: REQ-CTN-001 scenario "Case types appear as Cases children"

**Reason**: the delta adds no navigation children any more; a pinned case type is a view of the Cases list.
**Migration**: none; "A user pinned two case types" describes the current behaviour.
