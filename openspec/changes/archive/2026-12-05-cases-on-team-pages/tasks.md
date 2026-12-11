# Tasks: cases-on-team-pages

- [x] 1.1 Declare `x-openregister-team-resources.teamProperty: assignedGroup` on the `case` schema in `register.d/99-case-team-resources.json`, case at 1.79.0; record its digest.
- [x] 1.2 `tests/Unit/Settings/CaseTeamResourcesDeclarationTest.php`: the merged declaration passes OpenRegister's save check (a named, existing property) and only `case` opts in.
