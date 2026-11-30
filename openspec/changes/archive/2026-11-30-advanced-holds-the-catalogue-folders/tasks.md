# Tasks: advanced-holds-the-catalogue-folders

- [x] 1.1 Catalogue entry and page retired; Case types, Attributes, Templates, Object types under Advanced in that order
  - Files: src/manifest.json, src/manifest.d/64-catalogue.json
  - Test: tests/vitest/advancedHoldsCatalogueFolders.spec.js
- [x] 1.2 Object types page carries the catalogue's object types table and actions, admin-only
  - Files: src/manifest.d/64-catalogue.json
  - Test: tests/vitest/cataloguePage.spec.js
- [x] 1.3 `/settings/catalogue` redirects to the matching entry
  - Files: src/utils/manifestRoutes.js
  - Test: tests/vitest/advancedHoldsCatalogueFolders.spec.js
- [x] 1.4 Store reads Marketplace / Marktplaats in the menu and as the page title
  - Files: src/manifest.json, l10n/*
  - Test: tests/vitest/advancedHoldsCatalogueFolders.spec.js
- [x] 1.5 Tour, docs and e2e name Case types under Advanced
  - Files: src/manifest.json, docs/Features/besluitvorming-workflow.md, tests/e2e/app-chrome.spec.ts, tests/e2e/spec-coverage/store-surface.spec.ts
- [x] 1.6 design-system: DqCatalogus redrawn as the Object types page (separate PR)
  - Done in design-system#760 (ddac99d3, 29 Oct 2026): DqCatalogus is titled 'objecttypen onder Geavanceerd', the sidebar marks Geavanceerd, the crumb and heading read Objecttypen, the object types table carries Objecttype toevoegen and the pager, and the Store card is gone. The folder trees it still shows (Zaaktypen, Eigenschappen, Sjablonen) and the Objecten overview are marked side states (`data-compdiff-exempt="side-states"`) of the other Advanced pages, not part of the Object types page. Checked on design-system main 561bccf, 30 Nov 2026.
- [x] 1.7 Live check on :8080 once integrated
  - Done 25 Nov 2026 on a sandbox instance (NC 34.0.6, MariaDB, openregister main, dossiq development), not :8080: as admin, Advanced lists Case types, Attributes, Templates, Object types in that order, no Catalogue entry, and the Store entry reads Marketplace; `/settings/catalogue?category=Vergunningen` lands on Case types with that folder, `/settings/catalogue` on Object types. As a non-admin (Thomas, behandelaars) Advanced lists Case types, Attributes, Templates without Object types, `/settings/object-types` returns to the start page and its API answers 403, and the category redirect still lands on Case types.
