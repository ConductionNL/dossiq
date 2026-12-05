# Tasks

- [x] 1. Proposal, design, delta.
- [x] 2. `voorbeeldzaken.json` appConfig `menu_overlay`.
- [x] 3. vitest `menuOverlay.spec.js` for the set.
- [x] 4. Measure `rijkshuisstijl-Sidebar` on the ministry demo.
  > Measured 5 Dec 2026 (helper-dossiq-2) with workspace-demo's ministry spec row (`--lang nl --ds rijkshuisstijl --chrome nav --live-region #app-navigation-vue`, Wouter Dijkstra) on a sandbox stack set up like the ministry demo: NC 34 + PostgreSQL 16 (php -S), OpenRegister main 6fa86760, thematiq development e13f25b on rijkshuisstijl, dossiq development, packages subsidie kamervragen beleidsnota beleidsdossier, then the voorbeeldzaken set; design-system main 168ef15. On the row's route `/apps/dossiq/cases`: high 8 / medium 0 before, 7 / 0 after the fixes below. The board is drawn on Mijn werk (current), so the row's route marks Dossiers current instead; on `/apps/dossiq/` (Mijn werk) it measures high 6 / medium 0.
  > Fixed here: Dossiers, Kamervragen and Personen take the board's filled icons (Folder, HelpCircle, Account; Folder and HelpCircle registered in src/icons.js), and Mijn werk's count is the plain primary pill the board draws (`counterVariant: default`) where the simple profile draws an attention pill. The overlay entry repeats the profile's count: an entry naming `counterVariant` alone measured without its count.
  > Left, each with its reason: Te paraferen (no list of the reader's pending paraaf tasks, see the overlay's comment); the two personal views under Mijn weergaven (Termijn deze week, Dossier Wdto) are Wouter's own menu preference, a demo seed in workspace-demo, not the set; the counts (6 and 5 on the board, 5 and 1 live) follow the data and the reader's group; the spec row should open `/apps/dossiq/` to put the board's current page under test.
- [x] 5. `nav.primaryAction` in the overlay: the create button reads Nieuwe nota (boards Sidebar and Header).
