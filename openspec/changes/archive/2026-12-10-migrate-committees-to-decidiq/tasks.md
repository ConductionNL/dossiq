# Tasks: migrate-committees-to-decidiq

> ✅ UNBLOCKED 2026-08-30. Both prerequisites are now in place.
>
> 1. decidiq#874 — MERGED. The schema half of the target exists.
> 2. The decidiq event/listener pair — LANDED as
>    `decidiq/openspec/changes/governance-body-events`:
>    `GovernanceBodyRequestedEvent` + `GovernanceBodyRequestedListener` +
>    `GovernanceBodyCommandService`, with `GovernanceBodyCreatedEvent` carrying
>    the correlation back. The seam resolves on (sourceApp, externalReference)
>    before it writes, so the idempotency this change worried about is answered
>    on the other side rather than re-implemented here.

## Implementation Tasks

### Task 1: The migration repair step
- **spec_ref**: `openspec/changes/migrate-committees-to-decidiq/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-001-committees-migrate-to-governance-bodies`
- **files**: `lib/Repair/MigrateCommitteesToDecidiq.php`, `appinfo/info.xml`
- **prerequisite**: a decidiq `GovernanceBodyRequestedEvent` + listener + a
  created-event carrying the correlation back. Mirror
  `ContractDecisionDelegationService`, which is this app's working example of
  commanding decidiq by event and correlating the answer.
- **acceptance_criteria**:
  - GIVEN committees WHEN the step runs THEN each DISPATCHES a typed event and, on the answer, a GovernanceBody exists with the mapped fields and `bodyType: advisory-body`
  - GIVEN the step WHEN inspected THEN it makes NO HTTP call to this instance and writes NOTHING into decidiq's register — gate-27 forbids the registry as an RPC bus and ADR-022/066 forbid reaching into another app's register
  - GIVEN a second run THEN nothing is created
  - GIVEN no session THEN the writes still succeed (runAsSystem), and a failure to obtain one FAILS rather than warning
  - GIVEN the test fake THEN it implements `runAsSystem()`, so removing the wrapper breaks the suite
- [x] Implement — `lib/Repair/MigrateCommitteesToDecidiq.php`, dispatching through `lib/Service/Objection/CommitteeDelegationService.php`
- [x] Test

### Task 2: Roster fan-out
- **spec_ref**: `...#requirement-req-mcd-002-the-roster-fans-out-to-memberships`
- **files**: `lib/Repair/MigrateCommitteesToDecidiq.php`
- **acceptance_criteria**:
  - GIVEN a committee with N members WHEN migrated THEN N Memberships exist on the new body with correct roles
  - GIVEN a re-run THEN no duplicates
- [x] Implement — the roster is built by `CommitteeDelegationService::rosterOf()`; the fan-out to Person + Membership happens in decidiq's `GovernanceBodyCommandService`
- [x] Test — including the chair-repeated-in-members case, which would otherwise silently demote the chair
  - **Fixed 5 Dec 2026 (helper-dossiq-2), found live:** a `members[]` entry's own `role` was dropped, so every member was sent as `member`. A committee whose chair is recorded only as `members[].role: chair` (schema-valid) reached decidiq without a chair. `GovernanceBodyReader` then read the chair back as empty, and nobody could sign the committee's advice ("Only the chair of the committee can sign the advice"). Now a declared `chair` travels when the `chair` field names nobody, and the field still wins. Every other role is sent as `member`, because decidiq's memberships know no `deputy`. `CommitteeDelegationServiceTest::testMemberRolesTravelWhenNoChairFieldIsSet` fails on the old code. Live (NC 34 + PG 16, decidiq development 75479b8): decidiq's roster reads marleen.postma as `chair`, the referral's flow ran to `end`, and marleen signed the advice through `/api/bezwaar/advice-requests/{id}/transition`, so the request is `advice-issued`.

> **Re-verified 2026-09-10.** Tasks 1, 2 and 5 hold up against the code.
> Task 3 is genuinely absent and, unlike most of what is left in this app's
> open changes, it waits on NOBODY: both decidiq prerequisites are merged, so
> this is unstarted work rather than blocked work. It is also not small.
> `lib/Service/Objection/AdvisoryCommitteeService.php` is 672 lines and reads
> the committee locally in `assignToCommittee()` before it validates
> `active`, and the same resolution has to move in
> `PanelIndependenceChecker.php`, `ObjectionAdviceRequestedListener.php`,
> `ObjectionAuditTrail.php`, `SettingsService.php` and
> `Settings/SchemaSlugMap.php`. The constraint that makes it a design job
> rather than a search-and-replace is that ADR-022/066 forbid reading
> decidiq's register directly, so the read needs a seam on decidiq's side to
> resolve through, the way the write already goes through
> `CommitteeDelegationService`. Until it lands, committees are written to
> decidiq and read back from dossiq, which is the drift this change exists
> to end.

### Task 3: Read path with a permanent fallback
- **spec_ref**: `...#requirement-req-mcd-003-reads-resolve-from-decidiq-falling-back-locally`
- **files**: `lib/Service/Objection/AdvisoryCommitteeService.php`, `lib/Service/Objection/PanelIndependenceChecker.php`, `lib/Listener/ObjectionAdviceRequestedListener.php`, `lib/Service/Objection/ObjectionAuditTrail.php`, `lib/Service/SettingsService.php`, `lib/Service/Settings/SchemaSlugMap.php`
- **acceptance_criteria**:
  - GIVEN decidiq absent THEN reads fall back locally with no error
  - GIVEN a migrated committee with `active: false` THEN the archive refusal still fires
- [x] Implement — `lib/Service/Governance/GovernanceBodyReader.php` asks decidiq over
  its read seam (`GovernanceBodyStateRequestedEvent`, decidiq#1694) by
  `governanceBodyId` or (`dossiq`, committee id), the key the write raised the
  body under, and lays `active`, the name and the roster over the local row.
  Not answered, failed, or not yet migrated: the local row, no error.
  `AdvisoryCommitteeService::assertCommitteeAcceptsReferrals()` resolves through
  it before the archive check. Of the files first listed here, only
  `AdvisoryCommitteeService` reads the committee to decide anything:
  `PanelIndependenceChecker` reads no committee row,
  `ObjectionAdviceRequestedListener` reaches it through `autoAssignDefaultCommittee()`,
  and `ObjectionAuditTrail`, `SettingsService` and `SchemaSlugMap` only name the
  schema key.
- [x] Test — `tests/Unit/Service/Governance/GovernanceBodyReaderTest.php`: a found
  body overrides active, name and roster and is asked by the write's key;
  absent, failing and not-migrated all fall back; a committee archived in
  decidiq refuses a new referral through the real `AdvisoryCommitteeService`;
  without decidiq the local row decides. The event stub mirrors decidiq#1694
  (`tests/Stubs/Decidiq/Event/GovernanceBodyStateRequestedEvent.php`).

### Task 4: Retire the local schema
- **spec_ref**: all
- **acceptance_criteria**:
  - Deferred until the fallback is provably unreachable on supported installs. Retiring it while any install still reads it removes a working feature.
- [x] Implement — closed as 'fallback stays' (Ruben, 8 Dec 2026, coordinator DECISION 21:18:52Z): decidiq stays OPTIONAL, so dossiq keeps its local committee schema as the permanent fallback for installs without decidiq (REQ-MCD-003). The local schema is not retired.
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, dossiq development 1ced3477, OpenRegister main 9b45fde8, zuiddrecht example set, 94 cases): not provable here: without decidiq the repair step says 'the decision app is not installed; committees stay local', so the local fallback is the path in use. It is unreachable only on installs that require decidiq, which is a support-policy call, not a measurement.
  - Laptop demo host, 8 Dec 2026 (localhost-1; dossiq development 088ad936, decidiq development fd965d8 installed,
    OpenRegister main 9491864d): with decidiq present the repair step runs and reports 'Dossiq committees: 0
    migrated, 0 already mapped, 0 failed'; the local `bezwaaradviescommissie` schema (110) holds 0 rows. So on
    this host retiring the schema removes no data. Whether the fallback may go stays the support-policy call
    above: an install without decidiq still reads it (DECISION NEEDED in the coordinator queue; decided 8 Dec, see above).
- [x] Test — nothing to test: no schema is retired. The fallback stays covered by `GovernanceBodyReaderTest` (absent, failing and not-migrated fall back to the local row).


### Task 5: A flow that runs one referral end to end

- **spec_ref**: `openspec/changes/migrate-committees-to-decidiq/specs/migrate-committees-to-decidiq/spec.md#requirement-req-mcd-001-committees-migrate-to-governance-bodies`
- **files**: `lib/Flow/DossiqEnsureCommitteeNode.php`, `lib/Settings/register.d/72-committees-to-decidiq.json`
- **acceptance_criteria**:
  - GIVEN a `bacAdviceRequest` is created THEN the seeded `Bezwaar advies` flow runs, and its FIRST step makes sure the committee is held as a governance body
  - GIVEN a committee already carrying `governanceBodyId` THEN the node short-circuits and dispatches nothing
  - GIVEN the decision app is absent THEN the step FAILS and the run stops, rather than referring the objection to a committee in no shared register
  - GIVEN an advice request naming no committee THEN it passes through untouched, so one flow serves both routes
- [x] Implement
- [x] Test
  - **Run end to end, 5 Dec 2026 (helper-dossiq-2), live on NC 34 + PG 16.** Until this fix every run failed on its LAST step, after both asks had been answered. `status-issued`, an `openregister.object-write` of `status: advice-issued`, is refused by `DeliberationStartGuard` ("Only the advice transition can issue the advice or declare the request inadmissible"): an outcome status is the chair's signed transition, which checks the conclusion, the recommendation and that the caller chairs. The step is gone. `issue-advice` now leads to `end`, and `CaseFlowDeclarationTest::testNoShippedFlowWritesAnAdviceOutcomeStatus` keeps it that way (it fails on the old declaration). bacAdviceRequest 1.0.3, register 0.20.124. Live with the new graph: a fresh referral created "Open de beraadslaging" (marleen completed it, the panel and independence guards passed into `in-deliberation`), then "Breng het advies uit" (anouk), and the run reached `end` with no error. The chair's own transition was not reached on this seed: it refused marleen as not the chair, because the committee's chair resolves through decidiq's governance body, which this sandbox seed did not give a chair.
