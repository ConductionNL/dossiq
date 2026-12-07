# Tasks: case-role-binding-grants-read

- [x] 1.1 Case schema `read` admits the user a role row on the case binds (`$memberOf` over role rows on `holderUid`);
      case 1.92.0. `lib/Settings/register.d/99-case-role-binding-grants-read.json`,
      `tests/Unit/Access/CaseRoleBindingReadDeclarationTest.php`
- [x] 1.2 Role rows carry `holderUid`, stamped from the participant on every save; role 1.4.0.
      `lib/Listener/RoleHolderUidStampListener.php`, `lib/Service/People/RoleHolderUid.php`,
      `tests/Unit/Listener/RoleHolderUidStampListenerTest.php`
- [x] 1.3 `BackfillRoleHolderUid` fills existing rows once (post-migration). `tests/Unit/Repair/RepairSchemaWalkGoldenTest.php`
- [x] 2.1 Live: on a seeded complaint case, a user bound as Klachtencoördinator (not the assignee, in no rights-matrix
      group) reads the case (200) and sees it in the case list, cannot change it, and loses the read when the role row
      is removed.
      > Done 7 Dec 2026 on a sandbox instance (NC 34, PostgreSQL 16, php -S; OpenRegister main 9b45fde8, dossiq this
      > branch). The import took case 1.92.0 with the rule and role 1.4.0. A complaint case of type 'Klacht behandeling'
      > assigned to `handler`, and a role row 'Klachtencoördinator' with participant `user:coordinator` (stamped
      > `holderUid: coordinator`, `genericRole: coordinator`). `coordinator` (dossiq-medewerkers only, no rights row):
      > GET the case 200, the case list shows it, PATCH 403, dossiq's `/api/cases/{id}/findings` 200. `stranger`:
      > GET 404, list empty, findings 403. `handler`: GET 200, PATCH 200. After DELETE of the role row (204):
      > `coordinator` GET 404, list empty, findings 403.
