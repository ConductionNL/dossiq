# Tasks: handling-team-takes-unclaimed-cases

- [x] 1.1 `CaseTypeHandling::teamHandlesUnclaimed()` and the switch in `READ_SWITCHES` and `block()`;
      the property on the caseType schema (`register.d/48-starter-content.json`).
- [x] 1.2 `CaseTeamAccessRules` adds `handle` (assignee empty) and `readGrants` for the teams of the
      opted-in case types; `CaseTeamAccessProjector::caseTypeTeams()` passes the switch.
- [x] 1.3 `CaseAuthorizationEntries::isTeamRule` recognises the unclaimed match.
- [x] 2.1 Unit: the rules (`CaseTeamAccessRulesUnclaimedTest`); OpenRegister's real PermissionHandler
      (`CaseTypeRightsEnforcedAccessTest::testATeamHandlesItsUnclaimedCasesWhereTheTypeSaysSo`): a team
      member handles an unclaimed case of an opted-in type, not an assigned one, not one of a type
      that does not opt in; a non-member gets nothing.
- [x] 3.1 Configuration: `handelsregister-mutaties` switches it on for its ten case types.
- [ ] 4.1 Live: the KvK movie's move steps take, no 403 on the case in the record log, Fenna's
      status page shows the move as done.
