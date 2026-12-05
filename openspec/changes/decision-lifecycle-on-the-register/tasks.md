# Tasks: decision-lifecycle-on-the-register

## 1. Phase 1: declare (additive)

- [x] 1.1 Declare `x-openregister-lifecycle` on schema `beschikking` (D-1): field, initial, the union of the beschikking and decision-document edges (`approved` added to the enum), `readOnly` CONTENT_FIELDS in `signed`, `sent`, `received-confirmation`, `archived` with IMMUTABLE_MESSAGE. Mark `supersededBy` `immutable: true`. Bump the schema version.
- [x] 1.2 Unit test: the declared edges equal the union of `StateMachineService` and `DecisionDocumentLifecycle` tables and the frozen list equals `CONTENT_FIELDS`, read from the register file.
- [x] 1.3 Live (NC 34 + PostgreSQL 16, OpenRegister main): the register imports without a lifecycle refusal; through OpenRegister's object API, as admin, a `signed` beschikking refuses a `rationale` edit naming the field, accepts a `deliveryDate` write, refuses `signed` -> `archived`, accepts `draft` -> `approved-mandate` -> `draft`; `supersededBy` set once refuses a second value.
  - Done 5 Dec 2026, NC 34 + PostgreSQL 16, OpenRegister main 21bd841b, as admin through `/api/objects`: draft->signed 422 `lifecycle-invalid-transition`; draft->approved-mandate->draft 200; signed->archived 422; with dossiq's update listener switched off on the instance, `rationale` and `reference` in `signed` and `rationale` in `sent` 422 `state-field-read-only` with IMMUTABLE_MESSAGE; `dispatch` in `signed` 200; signed->sent->archived 200; second `supersededBy` 400 "Cannot change immutable property"; user create in `signed` 422 `lifecycle-invalid-initial`; the shipped `archived` seed still imports. Full-row PUT after signing: see design D-7.

## 2. Phase 2: repoint and delete

- [ ] 2.1 Callers stop calling `validateTransition` / `assertMutable` / `isImmutable`; OpenRegister's refusal maps to 409 with the allowed next states (REQ-BES-005) and the successor message (REQ-BES-008).
- [ ] 2.2 The `stateMachineLog` write moves to a log-only class.
- [ ] 2.3 Delete `StateMachineService`, `StateMachineServiceInterface` and their tests; drop the path from ADR-005; tick `gate-23-exceptions-retired` 2.1.

## 3. Phase 3: delete refused by state

- [ ] 3.1 OpenRegister change: a lifecycle state block may refuse delete for everyone.
- [ ] 3.2 Declare it on `signed` and later; delete `DecisionDocumentImmutabilityListener`.
