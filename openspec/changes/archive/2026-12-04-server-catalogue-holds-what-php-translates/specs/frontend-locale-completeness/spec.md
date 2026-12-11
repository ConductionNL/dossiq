## MODIFIED Requirements

### Requirement: en.json and nl.json key sets match

`l10n/source/en.json` and `l10n/source/nl.json`, the catalogues a person edits, MUST contain
the same set of translation keys — every key present in one MUST be present in the other with
a non-empty value.

#### Scenario: No missing Dutch translation

- **GIVEN** a translation key exists in `l10n/source/en.json`
- **WHEN** `l10n/source/nl.json` is checked for the same key
- **THEN** the key MUST be present with a non-empty Dutch translation
- **AND** a Dutch-locale user MUST NOT see the raw English key literal as fallback text

#### Scenario: Coverage check is automated

- **GIVEN** a new translation key is added to `l10n/source/en.json` without a corresponding `l10n/source/nl.json` entry
- **WHEN** `npm run test:l10n` is executed
- **THEN** the check MUST fail, reporting the specific key(s) missing from `nl.json`

## ADDED Requirements

### Requirement: The server catalogue holds only what PHP translates (REQ-FLC-014)

`l10n/<lang>.json`, the file Nextcloud's PHP side decodes whole, SHALL be generated from
`l10n/source/<lang>.json` and SHALL hold only the keys the server tree can translate
(`scripts/backend-l10n-keys.js`), without the entries whose value equals their key. The
browser catalogue `l10n/<lang>.js` SHALL keep every entry it carried before.

#### Scenario: A server string stays translated
@e2e exclude {build-time file layout; asserted in tests/vitest/backendCatalogueSlice.spec.js and by npm run check:l10n-js}

- **GIVEN** a string PHP translates, with a Dutch value in `l10n/source/nl.json`
- **WHEN** `npm run l10n:build` runs
- **THEN** `l10n/nl.json` carries that key with the Dutch value

#### Scenario: A frontend-only string leaves the server file
@e2e exclude {build-time file layout; asserted in tests/vitest/backendCatalogueSlice.spec.js}

- **GIVEN** a string only the browser translates
- **WHEN** `npm run l10n:build` runs
- **THEN** `l10n/nl.json` does not carry it and `l10n/nl.js` does

#### Scenario: A stale server file fails the gate
@e2e exclude {build-time gate; asserted by npm run check:l10n-js}

- **GIVEN** `l10n/source/nl.json` changed and `l10n/nl.json` was not regenerated
- **WHEN** `npm run check:l10n-js` runs
- **THEN** it exits 1 naming `l10n/nl.json`
