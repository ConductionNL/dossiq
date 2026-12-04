# Tasks: page-carries-its-boot-reads

- [x] 1.1 `PageBootReads` (lib/Controller/Support) answers `/api/manifest`, `/api/settings`, `/api/me/team`, `/api/preferences/cn_saved_view_menu` in-process; `setup_status` for an administrator; `DashboardController::renderIndex` provides them; `BespokeServiceRegistrar` hands the controller its `PageBootReads`
  - Test: tests/Unit/Controller/Support/PageBootReadsTest.php; the DashboardController tests construct it with one
- [x] 1.2 `src/services/bootReads.js` serves the first GET of each carried path from the page; `main.js` installs it before mount
  - Test: tests/vitest/bootReads.spec.js
- [x] 2.1 Live: the six budget pages before/after on the sandbox reference stack (PR body)
