## ADDED Requirements

### Requirement: The parties of collected mail are register objects (REQ-WRR-005)

Every mail collected on a case SHALL have its parties stored as `mailParty` objects in the dossiq
register, linked to the case and to the mail's document: one object for the sender, one for each
distinct recipient (to), one for each distinct copied address (cc) that is not also a recipient,
each with its lower-cased address, its domain and the mail's Date header. A mail whose headers
cannot be read SHALL be stored as one object with role `unreadable`. Only addresses, domains and
the date SHALL be copied: no body, no attachment, no other header and no secret. Collecting a mail
SHALL write its parties; writing the parties of a mail that already has them SHALL change nothing.

A repair step SHALL write the parties of every mail collected before this requirement, once, as
the system, and a second run SHALL change nothing.

#### Scenario: The migration carries existing mail into the register

- **GIVEN** mail headers (sender, recipients, date) that the mail parties report reads from stored mail today
- **WHEN** the migration runs once on an existing instance
- **THEN** each mail's parties SHALL be objects in a dossiq register schema linked to the case
- **AND** the app SHALL write new records only into the register, and no secret, token or password SHALL be copied
- @e2e exclude covered by tests/Unit/Repair/CarryMailPartiesIntoRegisterTest.php::testTheFirstRunCarriesEachMailAndTheSecondChangesNothing (phpunit)

#### Scenario: The migration is idempotent

- **GIVEN** the migration has run
- **WHEN** it runs again
- **THEN** it SHALL change nothing
- @e2e exclude covered by tests/Unit/Repair/CarryMailPartiesIntoRegisterTest.php::testARepeatedRunSkipsMailAlreadyCarried (phpunit)

#### Scenario: A newly collected mail writes its parties

- **GIVEN** a mail collected onto a case
- **WHEN** the collector saves its document
- **THEN** the mail's parties SHALL be written to the register under that document, once each
- @e2e exclude covered by tests/Unit/Service/CaseDocuments/MailPartyRecordsTest.php::testAMailsPartiesAreStoredOnceEach and tests/Unit/Service/CaseDocuments/CaseFileCollectorTest.php::testACollectedMailWritesItsPartiesToTheRegister (phpunit)
