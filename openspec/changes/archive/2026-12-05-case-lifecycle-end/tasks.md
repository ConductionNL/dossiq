# Tasks: case-lifecycle-end

- [x] 1.1 Declare `x-openregister-lifecycle.final: { from: statusType, field: isFinal }` on the `case` schema in `register.d/99-case-lifecycle-final.json`, case at 1.82.0; record its digest.
- [x] 1.2 `tests/Unit/Settings/CaseLifecycleFinalDeclarationTest.php`: the reference form names the row the lifecycle field references and a boolean on it, the rest of the lifecycle stands, and the case declares no `x-openregister-archival`.
