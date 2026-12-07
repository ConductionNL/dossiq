# Tasks: admin-privacy-breaches

## 1. Schema

- [ ] 1.1 `avgIncident` 1.2.0: `identifier` (x-openregister-generated `DL-{year}-{seq:3}`), `affectedCount`, `status` with labels; `configuration.exportable`; schema digest recorded
  - Spec ref: specs/admin-data-access/spec.md, "The data breach register shows the board's columns"
  - Files: lib/Settings/register.d/50-sociaal-domein.json, tests/schemas/schema-version-digests.json
  - Test: tests/Unit/Settings/DataBreachRegisterTest.php

## 2. Register page and admin link

- [ ] 2.1 AvgIncidents: columns identifier, incidentDate, cause, affectedCount, status; 'Export for the AP' and 'Report a data breach' header buttons; `allowExport`
  - Files: src/manifest.json
  - Test: tests/Unit/Settings/DataBreachRegisterTest.php
- [ ] 2.2 Admin Advanced tab section 'Privacy: data breaches' with a link to the register; strings in l10n
  - Files: src/views/settings/AdminRoot.vue, l10n/source
  - Test: tests/vitest/adminRootPage.spec.js

## 3. Live

- [ ] 3.1 Live: a privacy officer records a breach and it gets DL-<year>-001; the export downloads; the page against the (amended) board
