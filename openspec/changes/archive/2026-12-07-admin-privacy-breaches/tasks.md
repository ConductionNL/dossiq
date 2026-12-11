# Tasks: admin-privacy-breaches

## 1. Schema

- [x] 1.1 `avgIncident` 1.2.0: `identifier` (x-openregister-generated `DL-{year}-{seq:3}`), `affectedCount`, `status` with labels; `configuration.exportable`; schema digest recorded
  - Spec ref: specs/admin-data-access/spec.md, "The data breach register shows the board's columns"
  - Files: lib/Settings/register.d/50-sociaal-domein.json, tests/schemas/schema-version-digests.json
  - Test: tests/Unit/Settings/DataBreachRegisterTest.php

## 2. Register page and admin link

- [x] 2.1 AvgIncidents: columns identifier, incidentDate, cause, affectedCount, status; 'Export for the AP' and 'Report a data breach' header buttons; `allowExport`
  - Files: src/manifest.json
  - Test: tests/Unit/Settings/DataBreachRegisterTest.php
- [x] 2.2 Admin Advanced tab section 'Privacy: data breaches' with a link to the register; strings in l10n
  - Files: src/views/settings/AdminRoot.vue, l10n/source
  - Test: tests/vitest/adminRootPage.spec.js

## 3. Live

- [x] 3.1 Live: a privacy officer records a breach and it gets DL-<year>-001; the export downloads; the page against the (amended) board
  - Live 7 Dec 2026 (NC 34 + PG 16, OpenRegister main, live-6): Iris Verhoeven (dossiq-privacy only) reported a breach through 'Datalek melden' and it got DL-2026-001; two more by API got DL-2026-002 and -003. 'Exporteren voor de AP' downloaded the CSV (header button) and the Excel (API) as her; a member of staff outside dossiq-privacy got 403.
  - Found and fixed: after a repair run the schema's export grant came out as admin only, so her export was refused (EXPORT_REFUSED). register.d/92 now names `export` for admin, beheerders and dossiq-privacy.
  - Against board DqDataBreaches (design-system #1411): title with its two buttons, the count line, the plain explanation, columns Nummer / Gemeld op / Wat / Betrokkenen / Status, the footer line; no selection column and no view toggle. The form's help texts for the number, Betrokkenen and Status read in Dutch and no longer name the board.
  - Left as library gaps (nextcloud-vue, not this change): the board's status pills are coloured (amber, grey, green) and the index has no per-value pill colour; the row action is the ... menu, not an 'Openen' button; the dates read '6 dec' without the year; the search field and Filter button stay. The count line reads '{total} in het register' instead of '3 datalekken' because headerMeta has no plural form. 'Exporteren voor de AP' is one CSV button: the manifest schema does not yet accept the export button's `menu` (CSV or Excel) that CnIndexPage already draws.
  - Closed 7 Dec 2026 (helper-dossiq-5, help-dossiq-avg-incidents-export-menu): nextcloud-vue 2.312.0-dev.64 (schema 2.243.0, nextcloud-vue#3202) accepts `menu`; 'Exporteren voor de AP' now opens CSV and Excel, each downloading the rows as filtered (checked in the browser as a dossiq-privacy user, NC 34 + PG 16).
