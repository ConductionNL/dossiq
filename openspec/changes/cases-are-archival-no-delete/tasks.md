# Tasks: cases-are-archival-no-delete

Ruben's decision of 17 November 2026: archival wins, cases are never deleted.
Supersedes `deleted-cases-read-the-case-table` and the tasks of the archived
`case-recycle-window`.

- [x] 1.1 `CaseLifecycleController::delete` refuses always, 403 `cases_are_archival`, without touching OpenRegister (tests `testDeleteIsRefusedBecauseCasesAreArchival`, `testAnAdministratorCannotDeleteACaseEither`, `testDeleteIsRefusedWithoutCaseAccess`).
- [x] 2.1 The Deleted cases page and its menu entry leave the manifest and both menu layouts; the lifecycle menu's withdraw and close are the way a case ends (test `tests/vitest/deletedLens.spec.js`, rewritten to pin the absence).
- [x] 3.1 Spec: REQ-CM-90 added, REQ-CRW-01 and the deleted-lens requirement removed, REQ-CRW-02 narrowed to cases soft-deleted before.
- [x] 3.2 `deleted-cases-read-the-case-table` and `case-recycle-window` marked superseded.
- [ ] 4.1 Remove the restore and destroy endpoints of `CaseRecycleController` and the deleted lens endpoint once no instance holds a soft-deleted case (needs a measurement on the live instances).
  - Laptop demo host, 7 Dec 2026 (localhost-1; Ruben's 7 Dec decision: the laptop counts as the demo host; NC 34.0.0 + PostgreSQL 16, dossiq development 1ced3477, OpenRegister main 9b45fde8, zuiddrecht example set, 94 cases): 0 of 94 cases are soft-deleted (`_deleted IS NOT NULL` on the case table). Measurement done; the endpoint removal is handed back to a cloud lane.
- [x] 4.2 Retire `tests/e2e/case-recycle-window.spec.ts` against a live instance: its delete, lens and restore steps no longer apply (e2e, not run here).
  - Done 25 Nov 2026 on a sandbox instance (NC 34.0.6, MariaDB, openregister main, dossiq development): the spec ran red as expected, 7 of 7 failing for the retired behaviour (a case delete answers 403 `SCHEMA_ARCHIVAL_IMMUTABLE`, CasesDeleted is not drawn, a restore answers 404). The file is removed and the four scenarios that named it in `openspec/specs/case-management/spec.md` now say `@e2e exclude` with the reason.
- [x] 4.3 Align REQ-CM-35 with this change: no user delete of a case succeeds, held or free (delta MODIFIED REQ-CM-35, the free-case scenario now refused), and `tests/e2e/case-delete-guard.spec.ts` asserts the 403 refusal on both doors (`SCHEMA_ARCHIVAL_IMMUTABLE` on the object API, `cases_are_archival` on dossiq's gesture) with the case still there.
  - Run live 29 Nov 2026 on a sandbox instance (NC 34, MariaDB, openregister main, dossiq development): 3 of 3 green; before, 3 of 3 red because the spec still expected a free case to delete and the guard's 422 on a held one.

> 5 Dec (or-04): the case-management delta archives now. REQ-CM-35 is REMOVED and ADDED back as "No case delete succeeds, and a refusal says why (REQ-CM-35)" (same id; its old scenario "A free case is deleted" is the behaviour REQ-CM-90 ends, which a MODIFIED block may not drop); REQ-CRW-02 keeps the canonical scenario titles ("a case is got back", and "nothing survives a destruction" carried over). `openspec archive` dry run on a copy: + 2, ~ 1, - 3, applied, and case-management validates. At archive, repoint: the `@spec` anchors in `src/services/subCaseApi.js:150` and `tests/Unit/Controller/SubCaseUnlinkControllerTest.php:20` to `#requirement-no-case-delete-succeeds-and-a-refusal-says-why-req-cm-35`, and the citation in `tests/e2e/case-delete-guard.spec.ts:128` to `case-management::a-free-case-is-not-deleted-either`. 4.1 stays open.
