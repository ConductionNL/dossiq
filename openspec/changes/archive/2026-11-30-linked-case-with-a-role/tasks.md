# Tasks: linked-case-with-a-role

- [x] 1.1 `caseType.relations[]` in the register, validated by `RoleLinkDefinition`
- [x] 1.2 `RoleLinkService`: link with a declared role, typed relation plus link record, actor from the session, idempotent
- [x] 1.3 `GET /api/cases/{caseId}/links` and `POST /api/cases/{caseId}/links/{role}` behind `CaseAccessGuard`
- [x] 1.4 Marker rules from `link_marker_rules`, applied by `LinkMarkerListener` on create and update
- [x] 1.5 Outcome cascades from `link_cascades`, `POST /api/links/cascades/{name}/{targetId}`
- [x] 1.6 Unit tests on a neutral fixture case type
- [x] 2.1 Bezwaar package declares the roles, markers and cascades (waits on R1's installer)
- [x] 2.2 Move `BezwaarCreationHook`, `BezwaarObjectionController`, `BeroepEscalationListener`, `Bezwaar\BeroepService`, `DwangsomBezwaarService` onto this, deleting each class and its unit tests once the package journey passes
  - Package journey, live 30 Nov (sandbox NC 34.0.6 + MariaDB, OpenRegister main): a bezwaar lodged on a decided Woo case through `POST /api/cases/{id}/remedy` opens a Bezwaar case related `vervolg`, records its objection, and `GET /api/cases/{bezwaar}/links` answers role `contests` linked (after #7551 put the package's `relations` on the register's Bezwaar row, which the package keeps).
  - `BezwaarObjectionController` (`POST /api/bezwaar/{caseId}/objection`) removed with its two tests and its openapi entry: nothing on screen, in e2e or in Newman called it; an objection is lodged through `remedy#lodge` and linked through `/api/cases/{caseId}/links/{role}`.
  - `Bezwaar\BeroepService` removed with `BeroepServiceGoldenTest` and `BeroepServiceOrContractTest`: no route, controller or listener reached it (its cascade is `link_cascades`, task 1.5), and `openspec/specs/bezwaar-beroep-workflow` already says no `BeroepService` class shall exist. `DwangsomBezwaarService` was already gone from `lib/`.
  - `BeroepEscalationListener` and its `DwingendStatusRun` removed with `BeroepEscalationListenerEdgeTest` and the appeal worlds of `ObjectionGuardListenersGoldenTest`: no registrar registered it; the dwingend marker is the package's `link_marker_rules`, applied by `LinkMarkerListener`. `BezwaarPackageLinkConfigTest` keeps the listener's decision on all 13 states as fixed expectations.
  - `BezwaarCreationHook` removed with its interface, `ObjectionLink`, `BezwaarCaseStore` and their tests: `RemedyLodging` now records the objection through `RoleLinkService` (`roleTo(case, 'decision_schema')` finds the role the remedy case type declares to contest a decision, `link()` relates the cases `vervolg` and writes the objection with `registeredBy`). `RoleLinkService` now drops a caller's id, uuid, `@self` and status from the record, as the hook did. Tests: `RemedyLodgingTest` (incl. a remedy case type without a contesting role leaves no case), `RoleLinkServiceTest::testTheRecordTakesNoIdentityOrStatusFromTheCaller`, `testTheRoleToADecisionIsFoundByItsSchema`.
