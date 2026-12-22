# case-platform-sharing Specification

## Purpose
A case can be shared through Nextcloud's own sharing surface, through OpenRegister's platform share gate.

## Requirements

### Requirement: The case schema opts into Nextcloud's own sharing (REQ-CPS-001)

The `case` schema SHALL declare `configuration.platformSharing: true`, so OpenRegister lets a case be shared through
Nextcloud's own sharing surface on the case's folder (openregister platform-share-provider). Dossiq SHALL NOT build a
sharing surface of its own, and SHALL NOT opt any other schema in.

#### Scenario: a handler shares a case through Nextcloud
@e2e exclude a declaration read (OpenRegister turns the share into a grant); covered by tests/Unit/Settings/CasePlatformSharingDeclarationTest.php::testCaseOptsIn (phpunit)

- **GIVEN** a case and a handler who may share it
- **WHEN** the handler shares the case's folder with a colleague through Nextcloud's sharing
- **THEN** OpenRegister accepts the share as an object grant, listed once in the case's own share list

#### Scenario: other dossiq records stay out
@e2e exclude a declaration read (OpenRegister refuses a schema that does not opt in); covered by tests/Unit/Settings/CasePlatformSharingDeclarationTest.php::testOnlyCasesOptIn (phpunit)

- **GIVEN** a task, a decision or a case type
- **WHEN** its folder is shared through Nextcloud's sharing
- **THEN** OpenRegister refuses the share, because the schema does not opt in
