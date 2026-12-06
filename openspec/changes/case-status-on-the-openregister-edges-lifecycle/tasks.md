# Tasks: case-status-on-the-openregister-edges-lifecycle

## 1. Before anything moves

- [x] 1.1 Inventory every caller of `StatusTransitionService` and `StatusTransitionServiceInterface` and the D-4 target per caller; list the `lib/Service/Transitions/` classes only the engine uses (they go in 5.1).
  - Done 6 Dec 2026 (dossiq-1): design.md "Inventory"; it adds D-8 (moves a flow or a `setStatus` action makes) and task 4.6.
- [ ] 1.2 Measure on the live instances: every open case resolves to exactly one template (its pin when set, else one active definition on its case type and route), and no case pins a template that cannot be read.

## 2. Guard and action behind the provider (D-2, D-3)

- [x] 2.1 `OCA\Dossiq\Lifecycle\CaseEdgeGuard` implements OpenRegister's `LifecycleGuardInterface`: reads the edge by id from the case's template and runs authorizer, preconditions, four-eyes rule, typed guards and capacity in today's order; unit tests per refusal kind, with today's wording.
  - Done 6 Dec 2026 (dossiq-1): `lib/Lifecycle/CaseEdgeGuard.php` (reads the edge with `WorkflowTemplateLoader::getTransitionForCase()`, then `CaseDeclarations::assertOpen()` (dependencies, four eyes, payment first; its RefusedException sentence is the refusal), `TransitionAuthorizer`, then `GuardRegistry::evaluateAll()` over `TransitionSpecReader::guardsWithImplicit()`, first failure's message). 8 unit tests; Lifecycle suite 109 OK; phpcs, phpstan, phpmd clean. Not yet called by anything: 2.4 wires it.
- [x] 2.2 `OCA\Dossiq\Lifecycle\CaseMoveStamp` implements OpenRegister's `ContextLifecycleActionInterface`: `CaseMoveLedger::close()` and `CaseDeclarations::stamp()` on the payload before the save (D-3); unit tests.
  - Done 6 Dec 2026 (dossiq-1): `lib/Lifecycle/CaseMoveStamp.php`; the closing result type travels as the transition input `resultType`, read and removed from the payload so it is never stored (4.2 maps the request's result type onto it). Stubs for OpenRegister's `ContextLifecycleActionInterface` and `LifecycleActionContext` added under tests/Stubs. 3 unit tests; Lifecycle suite OK; phpcs, phpstan, phpmd clean. Unwired until 2.4.
- [ ] 2.3 `CaseMoveEffects` listens to `ObjectTransitionedEvent` for a case: retime, status record, checklist actions then `automaticActions`, write-back of the outcome (D-3); unit tests. Measure whether a client can move a case's status by a plain save; if so, record that move from the post-save update event too.
  - Listener built 6 Dec 2026 (dossiq-1): `lib/Listener/CaseMoveEffects.php` (retime, record, checklist then edge actions, write-back; a failing effect is logged, never thrown into the committed move; a rule's move is recorded `via: automatic`), test stub for OpenRegister's `ObjectTransitionedEvent`, 4 unit tests, phpcs/phpstan/phpmd clean. Still open here: the record's `comment` is null because the event carries none (4.2 must hand the request's comment over, for example as a transition input the stamp keeps for the listener), and the plain-save measurement (live). Not registered yet: 2.4.
  - Plain-save half done 6 Dec 2026 (dossiq-1). Measured on NC 34.0.6 + PG 16.15 with OpenRegister main and dossiq development e577ec02 (demo seed): a `PATCH` of a case's `status` from In behandeling to Besluitvorming answers 200 and stores the new status, and no `ObjectTransitionedEvent` fires (the `provider` block declares no transitions, so OpenRegister's save path does not judge it). So a client can move a case by a plain save today. Instead of a second dossiq listener on the update event, OpenRegister now announces such a move itself: openregister#13038 (change `a-plain-lifecycle-move-fires-the-transitioned-event`, archived #13042) dispatches `ObjectTransitionedEvent` after a plain save along a declared transition, skipping moves the engine named so they fire once. Once 4.1 puts the `edges` block on `case`, the save path refuses an off-edge `PATCH` and `CaseMoveEffects` hears an on-edge one. Still open here: the comment handoff (with 4.2).
- [x] 2.4 `CaseActionProvider` calls the guard, the stamp and the effects instead of `StatusTransitionService`; the existing provider and transition tests stay green.
  - 6 Dec 2026 (dossiq-1): not started on purpose. The engine's refusals are typed (D-9: 403/422 rule, 409 with failedGuards) and `check()` returns a message only; first add `CaseEdgeGuard::refusal()` (typed) with `check()` built on it, then make the engine's pre-move check use `refusal()` and its after-move steps the stamp's and the listener's code.
  - `CaseEdgeGuard::refusal()` built 6 Dec 2026 (dossiq-1): returns the engine's own `RefusedException` (rule, sentence, 403/422) or `GuardFailedException` (every failed guard), `check()` reduces it to one message; 3 more unit tests (11). The engine's pre-move check is not repointed yet.
  - Done 6 Dec 2026 (dossiq-1): the provider reaches the guard, the stamp and the effects through the engine, which now runs them as its only code path. New `Service/Transitions/GuardedMove` (built by `StatusTransitionService` from its own collaborators, so its constructor and DI stay as they were) loads the move, judges it with `CaseEdgeGuard::judge()` (new: takes the loaded edge, answers `EdgeJudgement` with the typed refusal and every evaluated guard for the record), writes it with `CaseMoveStamp::stamp()` and follows it with `Lifecycle/CaseMoveAftermath::follow()` (retime, record, dispatch, write back; the `CaseMoveEffects` listener now delegates to it too). `TransitionAsk::present()` and `TransitionStep::assertHasTarget()` keep the engine's error codes. The engine stays at PHPMD coupling 13, the limit; GuardedMove is at 13. Full dossiq unit suite 21016 OK (4 skipped) with OpenRegister main beside it; `CapacityGuardWiringTest` now reads the move's guard list from `CaseEdgeGuard`. The provider itself goes in 5.1.

## 3. OpenRegister (D-5)

- [x] 3.1 OpenRegister change `lifecycle-edges-pin-and-defaults` written, built and archived on main (`edges.pin`, `edges.defaults`, validator, unit tests, live check).
  - Done 6 Dec 2026 (dossiq-1): openregister#12893 (build) and #12898 (live check on NC 34 + PG 16, archived). A malformed pin or defaults is reported advisory at schema save, like every `lifecycle-edges-*` code.

## 4. Switch

- [ ] 4.1 The `case` schema's lifecycle block becomes the D-1 `edges` block; `provider` removed.
- [ ] 4.2 Repoint the callers per D-4 to OpenRegister's `TransitionEngine`.
- [ ] 4.3 The free-form administrator move per D-6 (`SystemApproval`, or kept and named in ADR-005).
- [ ] 4.4 Live: on Nextcloud 34 + PostgreSQL 16 with OpenRegister main, a listed edge moves; an off-edge PUT is refused `lifecycle-invalid-transition`; a guard refusal shows today's reason on the case page; a move with a failing automatic action reports the partial outcome; a bulk transition refuses per case; the case page's offered moves match those before the switch for the seeded case types.
- [ ] 4.5 The e2e specs that cite REQ-STE-11, -14, -41 and REQ-TRD-01 to -03 run green against the live stack.
- [ ] 4.6 `SetStatusHandler` (setStatus action, flow node) performs the edge to its target through `TransitionEngine` as the system, refusing when no edge leads there (D-8); unit tests.

## 5. Retire

- [ ] 5.1 Delete `StatusTransitionService`, `StatusTransitionServiceInterface`, `CaseActionProvider` and the engine-only classes from 1.1, with their tests; `ContractBindings` drops their bindings.
- [ ] 5.2 ADR-005 drops their paths (`gate-23-exceptions-retired` task 3.1 then names only what is left).
- [ ] 5.3 `composer check:strict` and `npm run lint` on development: no new findings in the touched files; full PHPUnit no new reds.
