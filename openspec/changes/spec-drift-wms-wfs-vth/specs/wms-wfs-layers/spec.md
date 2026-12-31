## REMOVED Requirements

### Requirement: REQ-LAYER-03: GIS Proxy Endpoint
**Reason**: The bespoke GIS proxy route was removed with the move to OpenRegister's maps-overview surface (issue #112, ADR-022). No class under `lib/` implements it.
**Migration**: Base-layer configuration is declarative on OpenRegister's maps-overview surface.

### Requirement: REQ-001: WmsWfsController SHALL expose a per-layer WMS/WFS proxy action endpoint
**Reason**: `WmsWfsController` does not exist; its route was removed (issue #112).
**Migration**: None.

### Requirement: REQ-002: WmsWfsService SHALL resolve, validate, and proxy layers without direct outbound HTTP
**Reason**: `WmsWfsService` and `GisProxyService` do not exist.
**Migration**: None.

### Requirement: REQ-LAYER-04: GetCapabilities Parser
**Reason**: Nothing under `lib/` or `src/` fetches or parses a WMS or WFS GetCapabilities response; it depended on the retired GIS proxy.
**Migration**: None.

## MODIFIED Requirements

### Requirement: REQ-LAYER-01: Admin Layer Configuration
Administrators MUST be able to configure WMS, WFS and ArcGIS layers in the Dossiq admin settings. The form offers the `wmsLayer` schema's fields: title, type, URL, layer name, format, attribution, opacity, default visibility and active. The PDOK preset list, the connection test and drag-and-drop ordering (scenarios LAYER-01b to 01d) are not built and are retired, together with the zoom and base layer fields of LAYER-01a, which the schema does not have.

### Requirement: REQ-LAYER-02: Layer Display on Maps
Configured layers MUST be available as overlays on the map views. A WMS layer is drawn as image tiles of its layer name, and its stored opacity reaches the map. Clicking a WFS feature for a popup and highlight (LAYER-02b) is not built and is retired.

