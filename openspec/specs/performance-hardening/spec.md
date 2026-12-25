# performance-hardening Specification

## Purpose

Three ways dossiq used to get slow, closed. The substitution index is bounded on
the server. The production build ships no full source maps. The app manifest is
not made deeply reactive at boot.

The archival audit-log endpoint (`GET /api/archief/audit-log`, `ArchiefController`)
that this spec used to bound was retired with the app-local archival and e-Depot
chain (8d5c4b1c0): archiving and its audit trail are OpenRegister's, and dossiq
serves no audit-log endpoint of its own any more (dossiq#2583).

## Requirements

### Requirement: The substitution index is bounded

The system MUST NOT load the entire substitution register in one unbounded query to build the
substitution list.

#### Scenario: Substitution index is bounded
@e2e exclude covered by tests/Unit/Controller/SubstitutionControllerLimitTest.php::testAllSubstitutionsAppliesLimit (phpunit)

- **GIVEN** the substitution schema register
- **WHEN** `SubstitutionController::index()` asks `SubstitutionAccessGuard::listVisibleTo()` for the
  substitutions the caller may see, which reads them through `SubstitutionAccessGuard::allSubstitutions()`
- **THEN** the underlying `searchObjectsAsArrays()` call SHALL include a `_limit`, consistent with
  the pagination pattern used elsewhere in this app (e.g. `RaadsinformatieFeedController`)

### Requirement: Production build does not ship full source maps

The webpack production build MUST NOT emit a full-fidelity `'source-map'` devtool artifact that
exposes original, unminified source alongside the deployed bundle.

#### Scenario: Production devtool is not full source-map
@e2e exclude a build setting with no screen; covered by tests/vitest/performanceHardeningBoot.spec.js::resolves a devtool that publishes no original source (vitest)

- **GIVEN** `webpack.config.js` builds with `isDev === false`
- **WHEN** the `devtool` option is resolved
- **THEN** it SHALL NOT be `'source-map'`
- **AND** SHALL either be a non-source-exposing variant (e.g. `'nosources-source-map'`) or absent

### Requirement: App manifest is not deeply reactive at boot

The manifest object passed into the Vue render tree MUST be marked non-reactive (`markRaw`) so
Vue does not instrument the entire navigation/widget tree with per-property reactivity on boot.

#### Scenario: Manifest prop is markRaw'd
@e2e exclude covered by tests/vitest/performanceHardeningBoot.spec.js::wraps the manifest in markRaw before passing it as a prop (vitest)

- **GIVEN** `src/main.js` builds the merged manifest from `manifest.json` + `manifest.d/*.json`
  fragments and the backend `/api/manifest` delta
- **WHEN** the manifest is passed as a prop into the root `App` component
- **THEN** the object SHALL be wrapped in Vue's `markRaw()` before assignment
- **AND** the case-type-navigation backend delta SHALL still update the rendered nav without a
  full page reload (via ref reassignment, not deep-property reactivity)
