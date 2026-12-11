# Design: field inspection only in Portaliq

## Decisions

1. **Remove the page, keep the data and endpoints.** Portaliq's inspector
   audience reads the same records through dossiq's portal contribution, and
   the conflict-resolve and field-evidence endpoints serve any device. Only
   the dossiq screen goes.
2. **No redirect for `/field-inspection`.** The address was never linked from
   the app, so nobody has it bookmarked through dossiq's own navigation; the
   router's unknown-route handling applies.
3. **Translations stay.** The page's strings are left in the catalogues:
   unused entries are harmless, and the conflict texts are shared with the
   records the portal shows.
4. **Data tests stay.** The conflict record schema, the seeded Zuiddrecht
   conflict and the mock register's checklist conflict keep their tests
   (`tests/vitest/inspectionConflictCard.spec.js`); the page-only assertions
   and `tests/vitest/fieldInspectionBoard.spec.js` go.
