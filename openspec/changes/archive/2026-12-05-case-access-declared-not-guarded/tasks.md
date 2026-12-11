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
- [x] 3.3 `CaseSharingService` and `FederatedCaseShareService` stop calling `CaseAccessPolicy`; the share-minter
      rule is OpenRegister's issuer rule.
      > `CaseSharingService::canUserAccessCase()` asks `CaseAccessQuestionInterface::allowsUserToHandle()`
      > (the declared `handle`: assignee, administrators). `CaseAccessPolicy` granted admin, assignee and anyone
      > who once created a dossiq caseShare record, and failed OPEN on three branches. D-2 drops the fail-open
      > branches; the "created a share" branch is not carried over as a dossiq rule: a sharer who is still the
      > assignee keeps it through `handle`, and OpenRegister's issuer rule (its change's section 3) keeps the
      > issuer's READ on the grants it issued. The conservative reading (never wider than before) is recorded as
      > DECISION (dossiq-2) in COORDINATOR-QUEUE.md. `CaseAccessPolicy`, its value object
      > `Sharing\CaseAccessQuestion` and their two tests are deleted.
- [x] 4.1 Delete `Service/CaseAccessGuard`, `Kernel/Contracts/CaseAccessGuardInterface`,
      `Service/Sharing/CaseAccessPolicy` and their aliases; `grep -rn "CaseAccessGuard\|CaseAccessPolicy" lib`
      answers nothing; their tests are retired or rewritten onto the parity matrix.
      > Deleted, with `CaseAccessGuardReadAccessTest`, `CaseAccessGuardCallerGoldenTest` and
      > `CaseAccessGuardInheritanceTest`. The parity harness now holds the guard's answers as recorded on
      > 5 Dec 2026 and still fails when the declaration drifts (checked by removing the fragment). The WOO
      > assessment controller tests that built a real guard use `tests/Support/DeclaredCaseAccess` (admin or
      > assignee, closed when unanswerable); four of their methods unit-tested the guard itself and are retired
      > onto `CaseAccessQuestionTest` (absent, missing case) and the parity matrix (assignee, admin). The
      > catch-return-null allowlist loses the guard's `loadCase` entry (ceiling 228 to 227).
      > `grep -rn "CaseAccessGuard\|CaseAccessPolicy" lib` answers nothing (checked).
- [x] 4.2 Live: the case-access e2e specs (handler, team, assignedGroup, stranger, deelzaak through its parent) green
      on NC 34 + PostgreSQL 16 with OpenRegister main.
      > 5 Dec 2026, NC 34 + PostgreSQL 16, OpenRegister main plus openregister branch
      > `app-lane/dossiq-2/case-access-declared-not-guarded-openregister`, by curl on one seeded case (assignee
      > alice, assignedGroup dossiq-sociaal-domein, intern): GET `/api/cases/{id}/links` (read) and POST
      > `/api/cases/{id}/links/{role}` (handle). admin read 200, change passes the gate (400 on the body);
      > assignee the same; assignedGroup member read passes the gate, change 403; stranger 403 on both.
      > The live run found two defects the unit suite could not: OpenRegister refused to save a block naming an
      > undeclared verb (so the projector could not write the team rules either), and refused a declared verb
      > nobody votes on. Fixed by `Listener/CaseHandleVerbListener` declaring `handle` with OpenRegister's new
      > `rulesDecide` flag (openregister change an-app-declares-object-access-rather-than-guarding-it 1.3).
      > Still open: the Playwright specs, the handling-team row and a deelzaak through its parent, live.
      > 5 Dec 2026, run 2: fresh NC 34 + PostgreSQL 16, OpenRegister main 723bae8f, dossiq development 54cf5fd8 (with
      > #8282, which declares `handle` in `x-openregister-action`; before it a fresh install refused the whole case
      > schema at import, measured on this stack). Playwright, chromium, no retries, all green:
      > `case-access-declared.spec.ts` (new: admin and assignee read and handle; assigned-group member and handling-team
      > member read, handle 403; stranger neither) 5 passed; `deelzaken-inherit-the-parent-grants.spec.ts` 6 passed,
      > none skipped (its schema read now pages, the first 200 schemas missed `case`); `handling-team-claims-from-the-queue.spec.ts`
      > 1 passed (its row locator also reads the object list the queue now draws); `case-access-card.spec.ts` and
      > `case-sharing-mints-access-links.spec.ts` 7 passed.
      > Run 3, same day, same stack shape (OpenRegister main cd338a28): `case-access-is-declared.spec.ts` adds the row
      > the matrix above leaves out, a read share on the parent reaching its deelzaak (sharee reads it, may not handle
      > it, a stranger still gets nothing): 6 of 6 green. OpenRegister carries grants down the hierarchy, not the
      > parent's rule matches, so the parent's assignee alone does not read the deelzaak.
- [x] 4.3 Hand back to OpenRegister: or lane may tick `an-app-declares-object-access-rather-than-guarding-it` 6.1.
      > Ticked there in openregister#11967 (merged 5 Dec 2026).
