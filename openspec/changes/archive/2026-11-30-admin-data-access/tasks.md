# Tasks: admin-data-access

- [x] 1.1 Schema blocks for avgIncident, supplierUser, tenantUser, tenantMandate, tenantBillingEvent
  - Files: lib/Settings/register.d/92-admin-data-access.json, lib/Settings/dossiq_register.json (version 0.20.54)
  - Test: tests/Unit/Settings/AdminDataAccessDeclaredTest.php
- [x] 1.2 indicatiestelling, mdoOverleg, reIntegratieTraject: needs a social-domain group (decision)
  - Built by the change `privacy-and-social-domain-groups` (05f5981c, 19 Oct 2026, archived 2026-10-30): the three schemas are read and written by `dossiq-sociaal-domein`, admin, beheerders and the background service account (`register.d/92-admin-data-access.json`); the group is provisioned by `ProvisionAssignedGroups`. Test: `AdminDataAccessDeclaredTest`.
- [x] 1.3 A privacy-officer group for avgIncident (decision)
  - Built by the same change: avgIncident is read and handled by `dossiq-privacy`, admin and beheerders; every member of staff may still report one. Test: `AdminDataAccessDeclaredTest`, `RolePermissionsTest`.
  - The 29 Nov decision (classification instead of new groups) was asked without knowing these groups already shipped; the groups stand, as `openspec/specs/admin-data-access` requires them.
