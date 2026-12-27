# admin-detail-folder-tabs Specification

## Purpose
Record pages with parts draw the same folder tabs as the case page.

## Requirements

### Requirement: The case type and organisation pages draw folder tabs

The tabs widget of the case type page (`case-type-panels`) and of the organisation page (`organisation-panels`) SHALL
NOT declare `variant: "segmented"`, so the library draws its folder strip.

#### Scenario: Case type Overview

@e2e exclude covered by tests/vitest/adminDetailFolderTabs.spec.js (vitest): case-type-panels declares no segmented variant

- **GIVEN** the case type page in the board look
- **THEN** "Overzicht", "Velden", "Statussen" and the other parts are folder tabs and the open one joins the first card

#### Scenario: Organisation Overview

@e2e exclude covered by tests/vitest/adminDetailFolderTabs.spec.js (vitest): organisation-panels declares no segmented variant

- **GIVEN** an organisation on this environment in the board look
- **THEN** "Overzicht", "Gebruikers", "Mandaten" and "Facturatie" are folder tabs, as on board DqTenant
