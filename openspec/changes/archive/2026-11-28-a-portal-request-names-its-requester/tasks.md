# Tasks: a-portal-request-names-its-requester

- [x] 1.1 The Woo intake writes the requester's name as `initiatorDisplayName`
  - Files: lib/Woo/WooRequestIntake.php
  - Test: tests/Unit/Woo/WooRequestIntakeTest.php
- [x] 1.2 The case page's Requester reads it through the `requesterName` formatter
  - Files: src/services/formatters.js, src/manifest.json
  - Test: tests/vitest/formatters.spec.js
- [x] 1.3 Live: file a Woo request on the portal and see the name under Requester
  - 28 Nov, own NC 34 + MariaDB, OpenRegister main, portaliq development: since decision 179 portaliq
    writes the case itself, past `WooRequestIntake`, so a portal case had no `initiatorDisplayName`.
    `portalIntake.requesterName` closes that gap (this PR). Case 2026-4843, filed on the portal as
    "Sanne de Vries", reads `Requester | Sanne de Vries` on the case page.
