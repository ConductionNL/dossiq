---
status: done
---

# WMS/WFS Layer Support Specification

## Purpose

@e2e exclude Map layers need external OGC services, which CI does not reach; the scenarios below name what proves them without one.

Enable administrators to configure external WMS (Web Map Service) and WFS (Web Feature Service) layers that overlay on the case map. This allows municipalities to display their own geodata (bestemmingsplannen, kadastrale grenzen, milieucontouren) alongside case locations. A backend GIS proxy handles CORS restrictions for external services.

**Standards**: OGC WMS 1.3.0, OGC WFS 2.0.0, PDOK services, INSPIRE
**Feature tier**: V1

## Requirements

---

### REQ-LAYER-01: Admin Layer Configuration

Administrators MUST be able to configure WMS and WFS layers in the Dossiq admin settings.

**Feature tier**: V1

#### Scenario LAYER-01a: Add WMS layer

- GIVEN the admin navigates to the map layers page of the admin settings
- WHEN the admin adds a layer
- THEN the form MUST offer the `wmsLayer` fields: title, type (WMS/WFS/ArcGIS), URL, layer name, format, attribution, opacity, default visibility and active
- AND saving MUST create a `wmsLayer` object in OpenRegister

@e2e exclude the form is generated from the `wmsLayer` schema of `lib/Settings/dossiq_register.json` and has no test of its own yet (phpunit) ; `tests/Unit/Listener/MapLayerHostListenerTest.php` covers how a saved layer reaches the map

---

### REQ-LAYER-02: Layer Display on Maps

Configured layers MUST be available as overlays on all map views (case detail, overview, location picker).

**Feature tier**: V1

#### Scenario LAYER-02a: Toggle WMS overlay

- GIVEN the kadastrale kaart WMS layer is configured
- WHEN the user opens the layer switcher on any map view
- THEN "Kadastrale kaart" MUST appear in the overlay section
- AND toggling it on MUST display the WMS tiles overlaid on the base map
- AND toggling it off MUST hide the WMS tiles

@e2e exclude covered in part by tests/vitest/mapLayers.spec.js (vitest: a WMS layer is drawn as transparent image tiles of its layer name); the layer switcher itself belongs to the library map widget

#### Scenario LAYER-02c: Layer opacity control

- GIVEN a WMS overlay is visible
- WHEN the user adjusts the opacity slider in the layer switcher
- THEN the overlay opacity MUST update in real-time

@e2e exclude covered in part by tests/vitest/mapLayers.spec.js (vitest: a layer's stored opacity reaches the map definition); the slider belongs to the library map widget
