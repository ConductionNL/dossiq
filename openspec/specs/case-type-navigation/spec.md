# case-type-navigation Specification

## Purpose
Model objections, appeals and subsidies as case TYPES rather than standalone navigation areas: the "Cases" group carries one navigation child per case type, resolved from live OpenRegister data via a backend `/api/manifest` delta, and the Cases index offers a map view.

## Requirements

### Requirement: REQ-CTN-001 — One Navigation Child Per Case Type Via /api/manifest Delta

dossiq SHALL expose `GET /api/manifest` (authenticated, `#[NoAdminRequired]`) returning a `mergeStrategy: 'delta'` menu payload that adds one navigation child per `caseType` object the current user may see under the existing `CasesGroup`. Each child SHALL carry `id: 'ct-<uuid>'`, `label: <case-type name>`, `route: 'Cases'` and `query: { caseType: <uuid> }`, sorted deterministically by name. The frontend SHALL consume this delta through `useAppManifest('dossiq', builtManifest, { mergeStrategy: 'delta' })` so the resolved manifest — and thus the navigation — updates reactively when the delta lands.

#### Scenario: Case types appear as Cases children
@e2e exclude not asserted: the delta no longer adds menu children, it adds a view per pinned case type and an empty menu (see tests/Unit/Controller/ManifestControllerTest.php::testManifestReturnsAViewPerPinnedCaseTypeAndNoMenuEntries and the requirement "A pinned case type is a view of the case list"); this scenario describes the earlier menu and needs rewording in a separate change (phpunit)

- **GIVEN** the user may see two case types "Aanvraag" and "Bezwaar"
- **WHEN** the app shell loads and fetches `/api/manifest`
- **THEN** the `CasesGroup` menu group SHALL gain two children `ct-<uuid>` labelled "Aanvraag" and "Bezwaar"
- **AND** each child SHALL navigate to the `Cases` route with `query.caseType` set to its case-type uuid
- **AND** the children SHALL be ordered by name

#### Scenario: Delta never breaks the shell
@e2e exclude covered in part by tests/Unit/Controller/ManifestControllerTest.php::testManifestReturnsEmptyWhenNoObjectService and ::testManifestReturnsEmptyWhenNoCaseTypes (both answer 200 with `{ menu: [] }`) and tests/Unit/Service/MenuCaseTypesServiceTest.php::testNoCaseTypesWhenTheRegisterIsNotConfigured; an anonymous caller is answered 401 with an empty body (::testManifestAnonymousReturnsUnauthorized), not the no-op delta this scenario words (phpunit)

- **GIVEN** OpenRegister is unavailable, the register/schema is unconfigured, the user is anonymous, or no case types exist
- **WHEN** the app shell fetches `/api/manifest`
- **THEN** the endpoint SHALL return a no-op delta `{ "menu": [] }`
- **AND** the app navigation SHALL render from the built manifest unchanged

### Requirement: REQ-CTN-002 — Objections, Appeals And Subsidies Have No Dedicated Menu Group

dossiq SHALL NOT present dedicated navigation groups for objections/appeals or subsidies. The `BezwaarBeroepGroup` and `SubsidiesGroup` menu groups SHALL be removed, and the standalone `BezwaarDecisions` and `BezwaarAdviceRequests` workflow pages (page objects, menu entries and routes) SHALL be removed. The `Bezwaren`, `Beroepen` and `Subsidies` index pages SHALL remain routable for deep links and end-to-end tests, but SHALL NOT appear as dedicated menu leaves.

#### Scenario: No dedicated objection/appeal/subsidy menu group
@e2e exclude covered by tests/Unit/Architecture/RetiredMenuAndLogSurfacesTest.php::testNoDedicatedObjectionAppealOrSubsidyMenuEntryExists (phpunit)

- **GIVEN** the app shell has rendered its navigation
- **WHEN** an administrator inspects the menu
- **THEN** there SHALL be no "Objections & Appeals" or "Subsidies" menu group
- **AND** there SHALL be no "Objection decisions" or "Committee advice" menu item

#### Scenario: Retired index pages stay deep-linkable

- **GIVEN** the objection/appeal/subsidy menu leaves are gone
- **WHEN** a user navigates directly to `/bezwaren`, `/beroepen` or the subsidy index route
- **THEN** the index page SHALL still render (route retained for deep links)

### Requirement: REQ-CTN-003 — Cases Index Offers A Map View

The `Cases` index page SHALL offer a map view alongside table and cards (`viewModes: ["table","cards","map"]`), plotting the current filtered case rows on a map using the case `geometry` GeoJSON (`mapConfig` with `geoField: "geometry"`, `popupField: "title"`). A marker click SHALL behave like a case row click. The standalone `CaseMap` menu leaf SHALL be removed while its `/map` route stays reachable for deep links.

#### Scenario: Map is a Cases view mode

- **GIVEN** the user opens the Cases index
- **WHEN** the view-mode toggle is shown
- **THEN** a "Map" segment SHALL be offered next to Table and Cards
- **AND** selecting it SHALL plot the filtered cases on a map by their `geometry`

#### Scenario: Standalone Case Map menu retired

- **GIVEN** the Cases index now covers the map surface
- **WHEN** an administrator inspects the menu
- **THEN** there SHALL be no standalone "Map" menu leaf
- **AND** the `/map` route SHALL still be reachable by deep link

### Requirement: REQ-CTN-007 — A case type in my menu is named in the reader's language

The case type views a user pinned, and their entries under "Mijn weergaven" in
the menu, SHALL carry the case type's title as text in the reader's language. Because the
title is translatable and stored as a language map, the title SHALL be resolved to
the reader's language, then to Dutch, then to the first text the map holds. A case
type with no title SHALL be named by its id. A title SHALL never be shown as
"Array".

#### Scenario: A translatable title is read in the reader's language
@e2e exclude the language map is resolved server side and the instance seeds Dutch titles only; proven by tests/Unit/Service/MenuCaseTypesServiceTest.php::testATranslatableTitleIsReadInTheReadersLanguage

- **GIVEN** a case type whose title is `{"nl": "Kapvergunning", "en": "Tree felling permit"}`
- **WHEN** a reader whose language is English reads their pinned case type views
- **THEN** the case type SHALL be named "Tree felling permit"

#### Scenario: A title without the reader's language falls back to Dutch
@e2e exclude the language map is resolved server side; proven by tests/Unit/Service/MenuCaseTypesServiceTest.php::testATranslatableTitleIsReadInTheReadersLanguage

- **GIVEN** a case type whose title is `{"nl": "Woo-verzoek"}`
- **WHEN** a reader whose language is English reads their pinned case type views
- **THEN** the case type SHALL be named "Woo-verzoek"

### Requirement: A pinned case type is a view of the case list

The manifest delta SHALL add, for each case type a user pinned, a default view
of the Cases page filtering on that case type, and SHALL add no menu entry of
its own. The Woo request case type SHALL use the view the Cases page ships.

#### Scenario: A user pinned two case types
@e2e exclude covered by tests/Unit/Controller/ManifestControllerTest.php::testManifestReturnsAViewPerPinnedCaseTypeAndNoMenuEntries (a view per pinned case type, in order, and an empty menu delta) (phpunit)
- GIVEN a user who pinned Klacht and Bezwaar
- WHEN the app loads its manifest
- THEN the Cases page has the default views case-type-<Klacht> and case-type-<Bezwaar>
- AND the menu has no My case types heading

### Requirement: Pins are carried over to the menu views once

On upgrade, each user's pinned case types SHALL be added to their menu views,
in their order, after the views they added themselves, once per user, and the
stored pins SHALL be kept.

#### Scenario: A view taken out stays out
@e2e exclude covered by tests/Unit/Repair/PinCaseTypesAsViewsTest.php::testAViewTakenOutAfterwardsStaysOut (phpunit)
- GIVEN a user whose pins were carried over
- AND who took one of those views out of the menu
- WHEN the upgrade runs again
- THEN that view is not added again
