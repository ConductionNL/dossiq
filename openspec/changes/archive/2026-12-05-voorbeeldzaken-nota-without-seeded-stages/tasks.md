# Tasks

- [x] 1. Remove `mvz-nota-wdto-stap-1..5` from the voorbeeldzaken example set.
- [x] 2. Update `tests/vitest/beleidsnotaParafen.spec.js`: three decidiq objects, the five steps on the route, no stages.
- [x] 3. Follow-up (decidiq/OpenRegister): find why a seeded decision-stage is gone after its write, then seed the stages again.
      Cause (5 Dec, reproduced on NC34 + PostgreSQL 16 in the ministry's app set and seed order): decision-stage's
      `decision` is `$ref: Decision`, which resolves to dossiq's own Decision schema when dossiq is enabled before
      decidiq; OpenRegister's inverse-relation write then queries a table that does not exist, the caught error aborts
      the PostgreSQL transaction and the stage's save is rolled back silently (5 created, 0 found afterwards). Fixed in
      OpenRegister (openregister#11888: no statement for a target without a table); with it the five stages are found
      afterwards and the set installs complete. The stages are back in the set and in `beleidsnotaParafen.spec.js`.
