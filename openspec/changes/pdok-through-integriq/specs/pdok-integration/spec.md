## MODIFIED Requirements

### Requirement: Locatieserver reads go through integriq

The Locatieserver service SHALL read through the integriq source `pdok-locatieserver` (or the source named by `pdok_locatieserver_source`), hold no HTTP client, and cache results per `(method, query/id/coords, fq, rows)` tuple.

#### Scenario: An address search goes through integriq

- **GIVEN** a handler searching an address for a case location
- **WHEN** the search runs
- **THEN** the PDOK Locatieserver is reached through an integriq source, and `lib/Service/Pdok/PdokLocatieserverService.php` holds no HTTP client

#### Scenario: Integriq is missing

- **GIVEN** integriq is not installed
- **WHEN** an address is suggested
- **THEN** the answer has no documents and the caller falls back to free text
