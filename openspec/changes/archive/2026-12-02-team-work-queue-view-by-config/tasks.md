# Tasks: team-work-queue-view-by-config

- [x] 1. `kvk` example set: overlay appends the `werkvoorraad` view to the Cases page (columns, tabs, title).
- [x] 2. `kvk` example set: overlay points Queue at the view, label Werkvoorraad, count over the team's open cases.
- [x] 3. vitest (`tests/vitest/menuOverlay.spec.js`) asserts the entry, the view's columns and tabs, and that the named answers exist on the seeded cases.
- [x] 4. Live check on a KvK instance after `example-set:install kvk`. Run 1 Dec 2026 (NC 34, PostgreSQL 16, OpenRegister main, kvk set, as sanne.verhoeven): RED on nextcloud-vue 2.274.0 (the view showed Zaak, Stap, Status, Termijn, Behandelaar, Case type, Team: a saved view's `columns` never re-seed the visible-column set; fix nextcloud-vue#2638). GREEN with that fix plus tasks 5-7: title Werkvoorraad Handelsregister, columns Zaak, Onderneming, KVK-nummer, Stap, Status, Termijn, Behandelaar, tabs Open 20, Termijn deze week 2, Wacht op ondernemer 0, Afgesloten 3, claimed and unclaimed cases, menu count 20. Tick once dossiq's nextcloud-vue is raised to a release that contains #2638. Ticked 2 Dec 2026: development locks 2.287.0 (gitHead bcbfcea8), which contains #2638 (bff39709).
- [x] 5. `kvk` example set: every team queue case whose case type asks for `handelsnaam` and `kvkNummer` answers both (cast companies through `{{cast:<key>.name|kvk}}`), so Onderneming and KVK-nummer are filled on every row; vitest asserts it.
- [x] 6. The Open tab reads `Open (state)` (en and nl "Open"): `Open` alone is the verb and read "Openen" in Dutch.
- [x] 7. Behandelaar uses the cases list's `avatar` cell (`user: true`), so the handler reads as the person, not an account id.
