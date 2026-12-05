# Tasks: case-access-declared-not-guarded

- [x] 0.1 Ruben decides the mutation question in the proposal: (a) gestures follow the declared `update` (the matrix
      widens who may act) or (b) the assignee-only rule becomes a declared verb the gestures ask for. Queued in
      COORDINATOR-QUEUE.md as QUESTION dossiq/case-access-declared-not-guarded. Nothing below starts before it.
      > Answered 5 Dec 2026 08:58Z (coordinator relaying Ruben): option (b). The verb is `handle`
      > (`CaseAccessQuestionInterface::HANDLE`): the assignee, administrators through OpenRegister's own rule.
- [x] 0.2 The case schema declares its fail posture `closed` once OpenRegister ships the posture key (its task for
      REQ on undecidable access); until then the absent-OpenRegister rows of the parity matrix stay on the guard.
      > OpenRegister main ships `authorization.onUndecidable` (its change's tasks 2.1-2.4). Declared in
      > `lib/Settings/register.d/99-case-handle-and-posture.json` together with the `handle` verb
      > (`{group: authenticated, match: {assignee: $userId}}`, no team entry: `CaseTeamAccessRules::TEAM_ACTIONS`
      > does not name it). The call sites ask through `Service/Access/CaseAccessQuestion` (`allowsRead`, `allowsHandle`,
      > `assertAllowsHandle`), which finds the case and puts the verb to OpenRegister's PermissionHandler about the
      > named user through `Service/Access/ObjectActionRight` (the generalised `ObjectUpdateRight`).
- [x] 1.1 Parity harness: `tests/Unit/Access/CaseAccessParityTest.php` runs `CaseAccessGuard` and the OpenRegister
      question over the fixture matrix of design D-1 and reports every row where they differ.
      > The declared side is the shipped block (fragments merged), the handling-team entries of
      > `CaseTeamAccessRules` and the `AssignedGroupReadRows` matrix rows, evaluated over admin, assignee, grant
      > holder, handling team member, assignedGroup member at all eight levels, stranger and OpenRegister absent.
      > One accepted difference, written in the test with its reason: an administrator with OpenRegister absent
      > (the guard's admin shortcut answered without the case; D-2 says no). The same `handle` rows are asked of
      > OpenRegister's real PermissionHandler in `CaseTypeRightsEnforcedAccessTest::testOnlyTheAssigneeHandles`
      > (sibling checkout): only the assignee handles; a rights-row `update` and an assignedGroup read do not.
      > It fails when the fragment is removed (checked).
- [x] 2.1 `lib/Controller/Support` gates (CaseCaller, CaseChangeGate, CaseHandlerGate, CaseAccessRefusal,
      CaseActCalls, CaseVersionMoves, FindsCaseWriter, HouseholdReaderGate, IntakeEntries, ReviewCaseCaller) ask
      OpenRegister; parity green.
      > Done together with 2.2: the gates are built inside the controllers with the controller's own guard
      > (`new CaseCaller(accessGuard: $this->accessGuard)`), so the two layers move in one step. Every
      > `CaseAccessGuardInterface` dependency in `lib/Controller` is now `CaseAccessQuestionInterface`;
      > `hasCaseReadAccess` is `allowsRead`, `hasCaseMutationAccess` is `allowsHandle`,
      > `assertCaseMutationAccess` is `assertAllowsHandle` (named for what OpenRegister allows: a `may*` name
      > reads as a second evaluator to `NoSecondPermissionEvaluatorTest`). Parameter names stay, so named
      > arguments at the call sites are unchanged. Parity: `CaseAccessParityTest` and
      > `CaseTypeRightsEnforcedAccessTest::testOnlyTheAssigneeHandles` green; full unit suite green apart from
      > `CaseReferenceCardDeclarationTest`, which is red on development as well.
- [x] 2.2 The remaining controllers that call the guard directly; parity green.
      > With 2.1, same commit.
- [x] 3.1 Services (`lib/Service/**`), `lib/Lifecycle`, `lib/Portal`; parity green.
      > The 18 services, `lib/Lifecycle/CaseClaimRule`, `lib/Portal/CaseResidentThread` and three kernel contracts
      > that took the guard now take `CaseAccessQuestionInterface`; phpstan on lib/ adds no finding.
- [x] 3.2 MCP tools (`lib/Service/Mcp/*Tools.php`); parity green.
      > `CaseTools`, `TaskTools`, `TermTools`, `AppointmentTools`, `DecisionDocumentTools`; with 3.1.
- [ ] 3.3 `CaseSharingService` and `FederatedCaseShareService` stop calling `CaseAccessPolicy`; the share-minter
      rule is OpenRegister's issuer rule.
- [ ] 4.1 Delete `Service/CaseAccessGuard`, `Kernel/Contracts/CaseAccessGuardInterface`,
      `Service/Sharing/CaseAccessPolicy` and their aliases; `grep -rn "CaseAccessGuard\|CaseAccessPolicy" lib`
      answers nothing; their tests are retired or rewritten onto the parity matrix.
- [ ] 4.2 Live: the case-access e2e specs (handler, team, assignedGroup, stranger, deelzaak through its parent) green
      on NC 34 + PostgreSQL 16 with OpenRegister main.
- [ ] 4.3 Hand back to OpenRegister: or lane may tick `an-app-declares-object-access-rather-than-guarding-it` 6.1.
