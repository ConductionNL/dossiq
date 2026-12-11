# Tasks: admin-processing-register

## 1. Role

- [x] 1.1 `fg` role permission from OpenRegister's FG group (`processing_log_fg_group`, default `privacy-officer`), admins and beheerders; frontend `ROLE_PERMISSIONS`
  - Spec ref: specs/admin-data-access/spec.md, "The processing register shows the DPO's three rows"
  - Files: lib/Service/Access/RolePermissions.php, src/utils/permissions.js
  - Test: tests/Unit/Service/Access/RolePermissionsTest.php, tests/vitest/rolePermissions.spec.js
- [x] 1.2 `privacy-officer` provisioned empty with the role groups; its act 'read-processing-register' in the roles table
  - Files: lib/Kernel/Contracts/ProvisionAssignedGroupsInterface.php, lib/Service/Access/RoleActs.php, src/views/settings/roleActs.js
  - Test: tests/Unit/Repair/AccessControlGroupsAreProvisionedTest.php, tests/Unit/Service/Access/RoleActsTest.php

## 2. Page and admin link

- [x] 2.1 ProcessingRegister page (`/settings/processing-register`, custom, `permission: fg`) with the catalogue, unclassified and subject access rows
  - Files: src/manifest.d/38-processing-register.json, src/registry.js, src/views/settings/ProcessingRegisterView.vue, src/views/settings/processingRegisterRows.js
  - Test: tests/vitest/processingRegisterRows.spec.js, tests/vitest/rolePermissions.spec.js
- [x] 2.2 Admin Advanced tab section 'Processing (DPO)' with a link to the page; strings in l10n
  - Files: src/views/settings/AdminRoot.vue, l10n/source
  - Test: tests/vitest/adminRootPage.spec.js

## 3. Live

- [x] 3.1 Live: a member of the FG group opens the page and reads the three rows against OpenRegister's register; a dossiq-privacy member without the FG role does not see it
  - Done 7 Dec 2026 (helper-dossiq-2) on a sandbox instance: NC 34 + PostgreSQL 16 (php -S), OpenRegister main 5173abca, dossiq development + this PR. Users `fgmember` (privacy-officer + dossiq-medewerkers), `privmember` (dossiq-privacy + dossiq-medewerkers), admin; two of dossiq's seven activities set to published through OpenRegister's API; 31 of the 33 seeded case types name no activity.
  - RED found and fixed here: the DPO's catalogue row read "No activities of Dossiq in the register yet" while admin read "2 of 7". OpenRegister answers a non-admin only the activities of their active organisation and hides unbound ones (fail-closed), and SeedVerwerkingsactiviteiten wrote all seven without an organisation. The seed now binds each unbound activity to OpenRegister's default organisation (a bound one keeps its own; status untouched). After a re-run of the seed: `fgmember` reads "Last changed on Dec 7, 2026, 2 of 7 activities confirmed", "31 to classify" and the subject access row, the same as admin; the menu shows the entry.
  - `privmember`: no menu entry, `/settings/processing-register` lands on My work. Admin Advanced tab: section 'Processing (DPO)' with only the link `dossiq-processing-register-link` to the page.
  - Files: lib/Repair/SeedVerwerkingsactiviteiten.php, tests/Stubs/Db/Verwerkingsactiviteit.php
  - Test: tests/Unit/Repair/SeedVerwerkingsactiviteitenTest.php (testSeededActivitiesBelongToTheDefaultOrganisation, testARefreshBindsAnUnboundActivityAndKeepsABoundOne, testNoDefaultOrganisationLeavesTheActivityUnbound)
- [x] 3.2 The page against the (amended) board DqProcessingRegister (design-system 4f004a4, drawn 7 Dec 2026).
  - Done 7 Dec 2026 (helper-dossiq-2), compdiff on the sandbox instance (NC 34 + PostgreSQL 16, OpenRegister main 5173abca), user `fgmember`, `--lang en`. Before: board 3 components, live 1, 0 paired (no page header, no card, the table as plain text rows). Built to the board: the title as the page heading with 'Only visible to the data protection officer' under it, the three rows in a bordered card with column heads Part / Status (nl Onderdeel / Stand), each state as a CnStatusBadge pill (amber while case types are left to classify), the actions on the right and 'Export a subject access request' as the primary button. After: 3 of 3 paired. What is still flagged is the house style the sandbox does not load (Figtree, the set's colours, the theme's 14 px body text and letter spacing) and a 4 px title inset from Nextcloud's own chrome.
  - The board's foot line 'Without the DPO role this reads: ...' is a note on the board about the refused state; the page shows that sentence in its error card when OpenRegister refuses.
  - Files: src/views/settings/ProcessingRegisterView.vue, l10n/source/en.json, l10n/source/nl.json
  - Test: tests/vitest/processingRegisterView.spec.js
