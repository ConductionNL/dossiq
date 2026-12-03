# Tasks: mandated-case-steps-read-unscoped

- [x] 1.1 The steps provider reads the case unscoped
  - Files: lib/Portal/PortalCaseSteps.php
  - Test: tests/Unit/Portal/PortalCaseStepsTest.php
- [x] 1.2 The documents provider reads each document unscoped
  - Files: lib/Portal/PortalCaseDocuments.php
  - Test: tests/Unit/Portal/PortalCaseDocumentsTest.php
- [x] 1.3 Live: open a mandated case as the mandate holder and see its steps
  - Live 2026-11-28 on a sandbox Nextcloud 34 + MariaDB, OpenRegister main, dossiq development, `dossiq:demo:seed` (19 cases).
    Linda, a signed-in non-admin who is no party to any case: the scoped case read the steps used before the fix
    (`runAsSystem` + RBAC) returns 0 of 19 cases (admin: 19), and `PortalCaseSteps::forCase()`, the seam portaliq's
    "Waar staat uw aanvraag?" calls after it proved the mandate, returns the public steps for 19 of 19, the current one
    marked (2026-4833: Ontvangen done, In behandeling current, Besluit and Afgehandeld todo). The portal page itself
    was not opened: the mandate check and the page are portaliq's, this change touches only the read behind them.
