## ADDED Requirements

### Requirement: The setup status reads each package's installed version once

Within one request, the installed version of a shipped package SHALL be read from the ledger at most once, however many callers ask for it, and a ledger write in that request SHALL make the next ask read it again.

#### Scenario: The setup status asks twice
- **GIVEN** an instance with 13 shipped packages
- **WHEN** `GET /api/setup/status` builds the case-type options and decides the case-types step
- **THEN** the ledger SHALL be read once per package, not twice

#### Scenario: An install in the same request
- **GIVEN** a package's installed version was read
- **WHEN** an install in the same request writes the ledger
- **THEN** the next read SHALL return the new version

@e2e exclude Asserted in tests/Unit/Service/Starter/ShippedPackageRecordTest.php; the request timing was measured on the sandbox reference stack.
