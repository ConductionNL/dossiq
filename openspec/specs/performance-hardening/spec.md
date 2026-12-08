# performance-hardening Specification

## Purpose

Three ways dossiq used to get slow, closed. Index reads over a whole register
are bounded. The production build ships no full source maps. The app
manifest is not made deeply reactive at boot.

## Requirements

### Requirement: Register index reads are bounded

The system MUST NOT load a whole register into PHP memory to resolve an index or filter view; a
read that fetches every row of a schema MUST carry a `_limit`.

dossiq serves no archief audit-log endpoint of its own any more: `ArchiefController` and
`GET /api/archief/audit-log` were retired with the app-local archival chain (8d5c4b1c0, T07/T08/T09),
and the archival audit trail is OpenRegister's. The two audit-log scenarios this requirement used to
carry described that retired surface and are retired with it (dossiq#2583).

#### Scenario: Substitution index is bounded

- **GIVEN** the substitution schema register
- **WHEN** `SubstitutionController::index()` asks `SubstitutionAccessGuard::listVisibleTo()` for the
  substitutions the caller may see, which resolves them through `SubstitutionAccessGuard::allSubstitutions()`
- **THEN** the underlying `searchObjectsAsArrays()` call SHALL include a `_limit`, consistent with
  the pagination pattern used elsewhere in this app (e.g. `RaadsinformatieFeedController`)

### Requirement: Production build does not ship full source maps

The webpack production build MUST NOT emit a full-fidelity `'source-map'` devtool artifact that
exposes original, unminified source alongside the deployed bundle.

#### Scenario: Production devtool is not full source-map

- **GIVEN** `webpack.config.js` builds with `isDev === false`
- **WHEN** the `devtool` option is resolved
- **THEN** it SHALL NOT be `'source-map'`
- **AND** SHALL either be a non-source-exposing variant (e.g. `'nosources-source-map'`) or absent

### Requirement: App manifest is not deeply reactive at boot

The manifest object passed into the Vue render tree MUST be marked non-reactive (`markRaw`) so
Vue does not instrument the entire navigation/widget tree with per-property reactivity on boot.

#### Scenario: Manifest prop is markRaw'd

- **GIVEN** `src/main.js` builds the merged manifest from `manifest.json` + `manifest.d/*.json`
  fragments and the backend `/api/manifest` delta
- **WHEN** the manifest is passed as a prop into the root `App` component
- **THEN** the object SHALL be wrapped in Vue's `markRaw()` before assignment
- **AND** the case-type-navigation backend delta SHALL still update the rendered nav without a
  full page reload (via ref reassignment, not deep-property reactivity)
