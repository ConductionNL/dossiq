# Tasks: field-inspection-only-in-portaliq

- [x] 1. Remove `src/manifest.d/72-field-inspection.json` and the supervision plan category card's link to it; `tests/vitest/supervisionPlanPage.spec.js` asserts the link is gone.
- [x] 2. Drop the page-only tests (`tests/vitest/fieldInspectionBoard.spec.js`, the card half of `tests/vitest/inspectionConflictCard.spec.js`); keep the record tests.
- [x] 3. Remove the `field-inspection` capability spec, note the removal in `mobiel-inspectie-offline`, move REQ-CRS-45 to Portaliq's inspector audience and set capability row 16.2 to partial.
