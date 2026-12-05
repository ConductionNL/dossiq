# Tasks: case-access-declared-not-guarded

- [ ] 0.1 Ruben decides the mutation question in the proposal: (a) gestures follow the declared `update` (the matrix
      widens who may act) or (b) the assignee-only rule becomes a declared verb the gestures ask for. Queued in
      COORDINATOR-QUEUE.md as QUESTION dossiq/case-access-declared-not-guarded. Nothing below starts before it.
- [ ] 0.2 The case schema declares its fail posture `closed` once OpenRegister ships the posture key (its task for
      REQ on undecidable access); until then the absent-OpenRegister rows of the parity matrix stay on the guard.
- [ ] 1.1 Parity harness: `tests/Unit/Access/CaseAccessParityTest.php` runs `CaseAccessGuard` and the OpenRegister
      question over the fixture matrix of design D-1 and reports every row where they differ.
- [ ] 2.1 `lib/Controller/Support` gates (CaseCaller, CaseChangeGate, CaseHandlerGate, CaseAccessRefusal,
      CaseActCalls, CaseVersionMoves, FindsCaseWriter, HouseholdReaderGate, IntakeEntries, ReviewCaseCaller) ask
      OpenRegister; parity green.
- [ ] 2.2 The remaining controllers that call the guard directly; parity green.
- [ ] 3.1 Services (`lib/Service/**`), `lib/Lifecycle`, `lib/Portal`; parity green.
- [ ] 3.2 MCP tools (`lib/Service/Mcp/*Tools.php`); parity green.
- [ ] 3.3 `CaseSharingService` and `FederatedCaseShareService` stop calling `CaseAccessPolicy`; the share-minter
      rule is OpenRegister's issuer rule.
- [ ] 4.1 Delete `Service/CaseAccessGuard`, `Kernel/Contracts/CaseAccessGuardInterface`,
      `Service/Sharing/CaseAccessPolicy` and their aliases; `grep -rn "CaseAccessGuard\|CaseAccessPolicy" lib`
      answers nothing; their tests are retired or rewritten onto the parity matrix.
- [ ] 4.2 Live: the case-access e2e specs (handler, team, assignedGroup, stranger, deelzaak through its parent) green
      on NC 34 + PostgreSQL 16 with OpenRegister main.
- [ ] 4.3 Hand back to OpenRegister: or lane may tick `an-app-declares-object-access-rather-than-guarding-it` 6.1.
