# case-map-via-maps-leaf Specification

## Purpose
A handler sees where a case is without leaving the case page. The map comes from OpenRegister's
`maps` integration leaf and sits in the Locaties card on the Overzicht tab; dossiq keeps the
location data and draws no map of its own.
## Requirements
### Requirement: Case Detail Renders Its Location Through The OR Maps Leaf

The case detail page SHALL render the case's geographic location using OpenRegister's `maps`
integration leaf (ADR-019) instead of an in-app Leaflet component. Dossiq SHALL NOT register
its own map UI, tile source, or layer switcher. The map SHALL sit in a Locaties card in the
main column of the Overzicht tab, as board DqCase draws it: the heading Locaties, the count
("1 locatie"), the map with a pin per location, and the address under it.

@e2e exclude Map rendering (tiles, marker placement, empty/no-location state) is owned by OpenRegister's `maps` integration leaf (cross-app, ADR-019); the leaf tab surfaces via `@conduction/nextcloud-vue`'s builtin integration registry and fetches from the OR integrations endpoint. Without the OR maps leaf installed it cannot be exercised by a dossiq-only UI e2e. The dossiq-side change is the removal of the bespoke `CaseMap.vue`/Leaflet surface (a static no-parallel-UI check) plus the registry/manifest tab wiring (gate-22 manifest validation), not a dossiq UI surface.

#### Scenario: Case with a location shows the Locaties card
@e2e exclude covered in part by tests/Unit/Architecture/CaseMapComesFromTheMapsLeafTest.php (phpunit): the `case` schema whitelists the `maps` leaf and no in-app `CaseMap` or Leaflet component is left; the card and its marker are the leaf's and are not run here

- **GIVEN** a `case` object whose `location` geo property contains a valid GeoJSON Point
- **AND** the OR maps leaf is enabled and whitelisted on the `case` schema `configuration.linkedTypes`
- **WHEN** a handler opens the case detail page
- **THEN** the Locaties card SHALL be present in the main column of the Overzicht tab, not as a sidebar tab
- **AND** the leaf SHALL place a marker at the coordinates from the case `location` property
- **AND** no in-app `CaseMap.vue` / Leaflet component SHALL be mounted

#### Scenario: Case without a location degrades gracefully

- **GIVEN** a `case` object whose `location` property is empty
- **WHEN** a handler opens the case detail page
- **THEN** the maps leaf SHALL render its empty/no-location state
- **AND** the page SHALL NOT error

---

### Requirement: Geo Data Contract Stays In Dossiq's Register

The `case` schema SHALL retain its `location` geo-typed property as the single source of truth
for case coordinates. The maps leaf SHALL read this property; dossiq SHALL NOT introduce a
parallel location store or write map-UI state to its register.

@e2e exclude The `location` geo property declaration is an OpenRegister schema/config concern verified by schema validation + PHPUnit (`caseGeoService`), and the removal of the bespoke per-case `LocationTab.vue` is a static codebase check — neither is a dossiq-only browser UI surface. Editing `location` and seeing the marker update is driven by OR's object form + the cross-app maps leaf, which a dossiq-only e2e cannot mount without the OR maps leaf installed.

#### Scenario: Geo field remains a first-class case property

- **GIVEN** the `case` schema after this migration
- **WHEN** the schema is inspected
- **THEN** the `location` property SHALL still be present and `geo`-typed (GeoJSON)
- **AND** editing the case `location` through OR's object form SHALL update the marker the leaf renders

#### Scenario: The bespoke per-case map surface is removed
@e2e exclude covered by tests/Unit/Architecture/RemovedSurfacesStayRemovedTest.php::testTheBespokeCaseMapTabIsGone (phpunit)

- **GIVEN** the dossiq codebase after this migration
- **WHEN** `src/views/cases/components/` is inspected
- **THEN** the bespoke per-case `LocationTab.vue` (single-case Leaflet surface) SHALL NOT be present
- **AND** the case detail SHALL surface the maps leaf in the Locaties card instead

> NOTE (scope): RESOLVED (issue #112, change `migrate-cases-on-map-to-maps-overview-leaf`).
> The **multi-object** cases-on-map overview (then `CasesOnMapView` on `/map`; since
> 2026-10-19 the Cases index in map view, `/cases?_view=map`, with `/map` redirecting there)
> now consumes OpenRegister's page-level **maps-overview** surface (openregister
> PR #154) — RBAC-scoped marker points + a declarative base layer, rendered
> through the library's `CnMapWidget`. The bespoke Leaflet stack
> (`src/components/map/*`) and the WMS/WFS service classes (`WmsWfsService` /
> `WfsService` / `WfsExportService` / `GeoService` / `LocationService` /
> `MapLayerService` / `GisProxyService`) have been removed.

---

### Requirement: WMS/WFS And Layer Rendering Are Delegated To The Leaf

On the per-case map surface, WMS/WFS background layers, layer switching, and legend rendering SHALL
be the maps leaf's responsibility; the per-case detail SHALL NOT mount an in-app layer-switcher
component. (Dossiq's WMS/WFS service classes remain in place for the multi-object overview until
issue #112 lands — they are not invoked by the per-case maps-leaf tab.)

@e2e exclude Layer switching / WMS/WFS background rendering on the per-case surface is owned by the OR maps leaf (cross-app, ADR-019); the dossiq-side assertion ("dossiq issues no direct WMS/WFS HTTP request from its own service classes" on the per-case tab) is a static no-direct-call check covered by code review + PHPUnit, not a dossiq-only browser UI surface drivable without the OR maps leaf installed.

#### Scenario: Layer controls come from the leaf

- **GIVEN** the maps leaf rendered on a case detail page
- **WHEN** the user interacts with map layers
- **THEN** layer switching SHALL be provided by the leaf
- **AND** dossiq SHALL issue no direct WMS/WFS HTTP request from its own service classes

