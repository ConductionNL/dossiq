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
