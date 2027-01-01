## ADDED Requirements

### Requirement: Registry lookups go through integriq

Dossiq MUST reach BRK, WOZ, the PDOK Locatieserver and appointment backends through integriq, and MUST NOT hold an HTTP client for them. A lookup integriq cannot answer MUST say why, and MUST NOT be reported as "not found".

#### Scenario: A BRK or WOZ lookup goes through integriq

- GIVEN a case that asks for cadastral (BRK) or property value (WOZ) data
- WHEN dossiq looks the data up
- THEN it reads it from integriq's BRK or WOZ property source, and `lib/Service/External/Brk/`, `lib/Service/External/Woz/`, `Service/Registrar/BrkRegistrar.php` and `Service/Registrar/WozRegistrar.php` hold no HTTP client
- @e2e exclude covered by tests/Unit/Service/External/Brk/IntegriqBrkAdapterTest.php and tests/Unit/Service/External/Integriq/IntegriqRecordSourceTest.php (phpunit); the lookup has no screen of its own

#### Scenario: An address search goes through integriq

- GIVEN a handler searching an address for a case location
- WHEN the search runs
- THEN the PDOK Locatieserver is reached through an integriq source, and `lib/Service/Pdok/PdokLocatieserverService.php` holds no HTTP client

#### Scenario: An appointment backend is an integriq provider

- GIVEN an appointment booked against JCC, Qmatic or a REST backend
- WHEN dossiq books, moves or cancels it
- THEN it calls one appointment seam and integriq's provider talks to the backend; `lib/Service/AppointmentBackend/` holds no backend client
