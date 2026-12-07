# Tasks

- [x] 1 `src/views/settings/advisoryBodies.js`: search order (specialisation, then name, none left out), the words of a
  row, the form's values, the check before saving and the saved object.
- [x] 2 `src/views/settings/components/AdvisoryBodiesTable.vue`: the card (search, Add, table of five, footer, the
  add/edit form in a CnDialog saving through OpenRegister's object API), on the Advanced tab between the mandate
  matrix and Archiving (`section-advisory-bodies`).
- [x] 3 en/nl strings in `l10n/source`, bundles rebuilt.
- [x] 4 `tests/vitest/advisoryBodies.spec.js` (order, row, payload, check, read/search/add/edit with a refused save);
  `tests/vitest/adminAdvancedTab.spec.js` expects the section.
- [ ] 5 Live on Nextcloud 34 + PostgreSQL 16: the card on the Advanced tab lists the seeded bodies, a search on
  'brand' brings the brandveiligheid bodies up, a body added and edited through the form is stored in OpenRegister.
- [ ] 6 Requirement synced into `openspec/specs/admin-settings/spec.md`, change archived.
