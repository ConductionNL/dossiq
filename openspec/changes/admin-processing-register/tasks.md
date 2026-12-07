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

- [ ] 3.1 Live: a member of the FG group opens the page and reads the three rows against OpenRegister's register; a dossiq-privacy member without the FG role does not see it; the page against the (amended) board
