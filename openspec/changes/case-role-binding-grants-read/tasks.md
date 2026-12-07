# Tasks: case-role-binding-grants-read

- [ ] 1.1 Case schema `read` admits the user a role row on the case binds (`$memberOf` over role rows on `holderUid`);
      case 1.92.0. `lib/Settings/register.d/99-case-role-binding-grants-read.json`,
      `tests/Unit/Access/CaseRoleBindingReadDeclarationTest.php`
- [ ] 1.2 Role rows carry `holderUid`, stamped from the participant on every save; role 1.4.0.
      `lib/Listener/RoleHolderUidStampListener.php`, `lib/Service/People/RoleHolderUid.php`,
      `tests/Unit/Listener/RoleHolderUidStampListenerTest.php`
- [ ] 1.3 `BackfillRoleHolderUid` fills existing rows once (post-migration). `tests/Unit/Repair/RepairSchemaWalkGoldenTest.php`
- [ ] 2.1 Live: on a seeded complaint case, a user bound as Klachtencoördinator (not the assignee, in no rights-matrix
      group) reads the case (200) and sees it in the case list, cannot change it, and loses the read when the role row
      is removed.
