# Tasks: decision-lifecycle-on-the-register

## 1. Phase 1: declare (additive)

- [x] 1.1 Declare `x-openregister-lifecycle` on schema `beschikking` (D-1): field, initial, the union of the beschikking and decision-document edges (`approved` added to the enum), `readOnly` CONTENT_FIELDS in `signed`, `sent`, `received-confirmation`, `archived` with IMMUTABLE_MESSAGE. Mark `supersededBy` `immutable: true`. Bump the schema version.
- [x] 1.2 Unit test: the declared edges equal the union of `StateMachineService` and `DecisionDocumentLifecycle` tables and the frozen list equals `CONTENT_FIELDS`, read from the register file.
- [x] 1.3 Live (NC 34 + PostgreSQL 16, OpenRegister main): the register imports without a lifecycle refusal; through OpenRegister's object API, as admin, a `signed` beschikking refuses a `rationale` edit naming the field, accepts a `deliveryDate` write, refuses `signed` -> `archived`, accepts `draft` -> `approved-mandate` -> `draft`; `supersededBy` set once refuses a second value.
  - Done 5 Dec 2026, NC 34 + PostgreSQL 16, OpenRegister main 21bd841b, as admin through `/api/objects`: draft->signed 422 `lifecycle-invalid-transition`; draft->approved-mandate->draft 200; signed->archived 422; with dossiq's update listener switched off on the instance, `rationale` and `reference` in `signed` and `rationale` in `sent` 422 `state-field-read-only` with IMMUTABLE_MESSAGE; `dispatch` in `signed` 200; signed->sent->archived 200; second `supersededBy` 400 "Cannot change immutable property"; user create in `signed` 422 `lifecycle-invalid-initial`; the shipped `archived` seed still imports. Full-row PUT after signing: see design D-7.

## 2. Phase 2: repoint and delete

- [x] 2.0 OpenRegister publishes the answer as a kernel contract: `LifecycleActionsInterface::availableActions(objectId)` (openregister#12151).
- [x] 2.1a The transition table goes: `StateMachineService::TRANSITIONS` and `validateTransition()` are deleted; `allowsMove(decisionId, to)` asks OpenRegister through `Support/DeclaredLifecycleMoves` (in OpenRegister's system scope, so the signing callback and the archive job, which run without a user, get the same answer). A failure to answer refuses the move as `invalid_transition`; an OpenRegister without the port leaves the refusal to the save. The five callers (`BeschikkingService::akkoord`, `DecisionSignatureRequest`, `DecisionDocumentSending`, `DecisionDocumentArchive`, `SigningConclusionRecorder`) ask it before their side effect.
  - Live 5 Dec 2026 (NC 34 + PG 16, OpenRegister main + #12151): `allowsMove` signed->sent true, signed->archived false, draft->approved-mandate true, draft->signed false, archived->sent false, as admin and with no user; an unknown id refuses `invalid_transition`; `PATCH /api/beschikkingen/{id}/akkoord` and `/verzend` on a signed or archived beschikking answer 409.
- [x] 2.1b The freeze half: `assertMutable` / `isImmutable` callers rely on OpenRegister's `state-field-read-only` refusal, mapped to 409 with the successor message (REQ-BES-008).
  - Measured 5 Dec 2026: with dossiq's update listener off, `DecisionDocumentRepository::save()` of a content edit on a signed beschikking throws OpenRegister's `HookStoppedException`, `getErrors()` = `{code: state-field-read-only, field, state, message: IMMUTABLE_MESSAGE}`: map that to `RuntimeException('immutable')` in the repository and `updateFields()` can drop `assertMutable`; then unregister the listener's `ObjectUpdatingEvent` half.
  - Blocker for the write-once half: a second `supersededBy` is refused by OpenRegister as a `ValidationException` whose only signal is the message "Cannot change immutable property: supersededBy" (`ObjectService::describeWriteRuleRefusal`). Needs a small OpenRegister change first (a structured code, e.g. `property-immutable` with the field) so dossiq does not parse text.
  - Unblocked by openregister#12172 (`WriteRuleRefusedException` with `getViolations()`). Built 5 Dec 2026: `DecisionDocumentRepository::save()` maps both refusals to `immutable` through `FrozenDecisionRefusal` (structured fields only); `updateFields()` and the listener no longer judge content (`assertMutable` deleted); the listener keeps the delete half, soft deletes included. Tests: the `BeschikkingServiceTest` store refuses what the shipped declaration freezes, as OpenRegister does.
  - Live (NC 34 + PG 16, OpenRegister main + #12172): `updateFields` on a signed beschikking refuses `rationale`, `reference` and a second `supersededBy` as `immutable`, saves `dispatch`; `PATCH /api/beschikkingen/{id}` `rationale` 409; OpenRegister's object API `rationale` 422 `state-field-read-only`; a soft DELETE of a signed beschikking is still refused.
  - `refuseASuccessorOfADraft()` reads `isImmutable()` as a business rule ("a correction needs a signed original"), not as the freeze; it moves with 2.3 to wherever the frozen states are read from the declaration.
- [ ] 2.2 The `stateMachineLog` write moves to a log-only class.
- [ ] 2.3 Delete `StateMachineService`, `StateMachineServiceInterface` and their tests; drop the path from ADR-005; tick `gate-23-exceptions-retired` 2.1.

## 3. Phase 3: delete refused by state

- [ ] 3.1 OpenRegister change: a lifecycle state block may refuse delete for everyone.
- [ ] 3.2 Declare it on `signed` and later; delete `DecisionDocumentImmutabilityListener`.
