## ADDED Requirements

### Requirement: The setup status remembers the installed set versions across requests

The installed version of every shipped set, once read completely from the ledger, SHALL be answered from a cache on the next requests of the same reader for at most 5 minutes, and every ledger write dossiq makes SHALL make the next request read the ledger again, on every server of the instance.

#### Scenario: The next page load
- **GIVEN** a request read the installed version of every set from the ledger
- **WHEN** the same user's next page load asks `GET /api/setup/status`
- **THEN** the installed versions SHALL be answered without reading the ledger

#### Scenario: An install in between
- **GIVEN** the installed versions are kept
- **WHEN** a package install writes the ledger
- **THEN** the next request SHALL read the ledger again and return the new version

#### Scenario: A read during an install
- **GIVEN** a request is reading the whole ledger
- **WHEN** an install writes the ledger before that read is kept
- **THEN** the next request SHALL NOT be answered from that read

@e2e exclude Asserted in tests/Unit/Service/Starter/ShippedPackageRecordTest.php; the request timing is measured on the sandbox reference stack.
