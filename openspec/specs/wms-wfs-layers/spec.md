---
status: done
---

# WMS/WFS Layer Support Specification

## Purpose

@e2e exclude WMS/WFS layer configuration is V1; GIS proxy and map layer scenarios require external OGC services not available in CI.

Enable administrators to configure external WMS (Web Map Service) and WFS (Web Feature Service) layers that overlay on the case map. This allows municipalities to display their own geodata (bestemmingsplannen, kadastrale grenzen, milieucontouren) alongside case locations. A backend GIS proxy handles CORS restrictions for external services.

**Standards**: OGC WMS 1.3.0, OGC WFS 2.0.0, PDOK services, INSPIRE
**Feature tier**: V1

## Requirements

---

### REQ-LAYER-01: Admin Layer Configuration

Administrators MUST be able to configure WMS and WFS layers in the Dossiq admin settings.

**Feature tier**: V1

#### Scenario LAYER-01a: Add WMS layer

- GIVEN the admin navigates to Dossiq > Instellingen > Kaartlagen
- WHEN the admin clicks "Kaartlaag toevoegen"
- THEN a form MUST appear with fields: title, type (WMS/WFS/tile/GeoJSON), URL, layer name(s), format, attribution, default visibility, base layer toggle, opacity, min/max zoom
- AND saving MUST create a MapLayer object in OpenRegister

#### Scenario LAYER-01b: PDOK preset layers

- GIVEN the admin opens the layer configuration
- WHEN the admin clicks "PDOK laag toevoegen"
- THEN a list of common PDOK layers MUST be available:
  - Kadastrale kaart (WMS)
  - BAG (WMS)
  - Bestemmingsplannen / Ruimtelijkeplannen.nl (WMS)
  - CBS Wijken en buurten (WFS)
  - AHN3 hoogtekaart (WMS)
  - Natura 2000 (WMS)
- AND selecting a preset MUST auto-fill the URL, layer name, format, and attribution

#### Scenario LAYER-01c: Test layer connection

- GIVEN the admin has entered a WMS URL
- WHEN the admin clicks "Verbinding testen"
- THEN the system MUST send a GetCapabilities request (via proxy)
- AND display the available layer names from the capabilities response
- AND show a success/error indicator

#### Scenario LAYER-01d: Layer ordering

- GIVEN multiple configured layers
- WHEN the admin reorders layers via drag-and-drop
- THEN the display order MUST update for all map views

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

#### Scenario LAYER-02b: WFS feature interaction

- GIVEN a CBS Wijken/buurten WFS layer is enabled
- WHEN the user clicks on a wijk polygon
- THEN a popup MUST show the feature properties (wijknaam, wijkcode, gemeente)
- AND the wijk boundary MUST be highlighted

#### Scenario LAYER-02c: Layer opacity control

- GIVEN a WMS overlay is visible
- WHEN the user adjusts the opacity slider in the layer switcher
- THEN the overlay opacity MUST update in real-time

---

### REQ-LAYER-04: GetCapabilities Parser

The system MUST parse WMS/WFS GetCapabilities responses to assist administrators.

**Feature tier**: V1

#### Scenario LAYER-04a: Parse WMS capabilities

- GIVEN the admin enters `https://service.pdok.nl/lv/bag/wms/v2_0`
- WHEN the system fetches the GetCapabilities
- THEN the admin MUST see a list of available layers with titles
- AND selecting a layer MUST auto-fill the layer name field
- AND the supported CRS and formats MUST be extracted

#### Scenario LAYER-04b: Parse WFS capabilities

- GIVEN the admin enters a WFS endpoint URL
- WHEN the system fetches the GetCapabilities
- THEN the admin MUST see available feature types
- AND the default output format (GeoJSON if available) MUST be auto-selected
