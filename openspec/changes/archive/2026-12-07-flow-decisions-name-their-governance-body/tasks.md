# Tasks

- [x] 1 Schema fragment `87-case-type-governance-body.json`: `caseType.governanceBody`, `case.governanceBody`; digests recorded.
- [x] 2 `CaseGovernanceBodyListener` registered for ObjectCreatingEvent and ObjectUpdatingEvent; unit test and registrar golden.
- [x] 3 `case-flow-live-journeys.spec.ts`: operations-domain body on the case type, decision names it, admin seated in `behandelaars`, both undone in teardown.
- [x] 4 Requirement REQ-FNO-006 synced into `openspec/specs/flow-nodes-to-their-owners/spec.md`.
- [x] 5 Live on Nextcloud 34 + PostgreSQL 16 (OpenRegister main, dossiq development, decidiq development, filinq development): case-flow-live-journeys before 5 passed / 1 failed ('decide' refused: no governance body); after 9/9 passed (decidiq, filinq installed; admin seated in behandelaars by the spec). Neighbours case-header, what-a-status-declares, case-type-rebind 16 passed, 1 skipped.
