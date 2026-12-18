# Tasks

- [x] 1.1 Unit test: every package case type's transitionActions are edges of its one active flow
- [x] 1.2 Unit test: a registration case in Beoordeling is offered exactly its three header actions
- [x] 1.3 Record the OpenRegister floor of the edges lifecycle in case-status-on-the-openregister-edges-lifecycle/tasks.md
- [x] 2.1 Verify on a runner: kvk with OpenRegister >= d314af4d shows the three buttons on HR-2026-0412
  - 7 Dec 2026 (helper-learniq-1, helping dossiq): NC 34.0.6 + PostgreSQL 16 (php -S), OpenRegister main 57fdd4fb, dossiq development 8c37a2ca; `occ dossiq:package:install bezwaar-beroep handelsregister-inschrijving handelsregister-mutaties handelsregister-kwaliteit`, then `occ openregister:example-set:install kvk`. As sanne.verhoeven (the case's handler), `GET /api/objects/{HR-2026-0412}/available-actions` offers exactly three edge-backed moves, each `requires` CaseEdgeGuard, and the case page header draws Aanvulling vragen, Weigeren (Hrb 5) (disabled: its guard reports `weigeringsgrond` missing) and Inschrijving bevestigen, beside More (Playwright, 1440x900).
  - Seen on the way, not dossiq's: every action's `label` in that response reads `"Array"` with a PHP "Array to string conversion" warning at OpenRegister `lib/Service/Lifecycle/TransitionEngine.php:979`, which casts an edge's translated label map to a string. The buttons take their words from the case type's `transitionActions`, so dossiq is not affected; queued for the OpenRegister integrator.
