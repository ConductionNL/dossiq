# Tasks

- [x] 1 Move the full catalogues to `l10n/source/<lang>.json`; point every reader there.
- [x] 2 `scripts/build-l10n-js.js` writes `l10n/<lang>.json` (backend keys, no identity entries) beside `l10n/<lang>.js`; `check:l10n-js` fails on a stale one. Test: tests/vitest/backendCatalogueSlice.spec.js.
- [x] 3 Hydra gate 102 reads the source catalogue (ConductionNL/.github#1020).
- [x] 4 Docs: tests/l10n/README.md, docs/Technical/development-guide.md, docs/Technical/l10n-merge-driver.md, AGENTS.md.
