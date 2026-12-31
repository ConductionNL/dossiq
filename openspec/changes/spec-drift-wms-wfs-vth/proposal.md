# Spec drift: the GIS proxy and the VTH seeder are retired

## Why
Two specs describe code that is not in the app. `wms-wfs-layers` describes the GIS proxy endpoint, `WmsWfsController`, `WmsWfsService` and `GisProxyService`; `vth-workflow-templates` describes the repair step `SeedVthWorkflowTemplates` and its catalogue directory. No file under `lib/`, `src/` or `tests/` names them. `appinfo/routes.php` records that the bespoke GIS proxy and WMS/WFS proxy routes were removed with the move to OpenRegister's maps-overview surface (issue #112, ADR-022), and the VTH case types and flows now ship as the `vth` package.

## What changes
- `wms-wfs-layers`: REQ-LAYER-03 (the proxy endpoint, scenarios 03a to 03d) and the retrofit requirements REQ-001 and REQ-002 (controller, service, 400, 404, upstream status, 512 px tile cap) are removed.
- `vth-workflow-templates`: the retrofit requirement REQ-001 (the `SeedVthWorkflowTemplates` repair step and its scenarios) is removed.

## Out of scope
The other scenarios of `wms-wfs-layers` (layer configuration, display, GetCapabilities parser) are not part of this story; the map layer drawing is proven by `tests/vitest/mapLayers.spec.js`.

Story: ConductionNL/dossiq#10839
