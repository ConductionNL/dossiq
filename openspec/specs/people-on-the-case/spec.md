# people-on-the-case Specification

## Purpose
A person on a case is an OpenRegister person link, not a field dossiq keeps on its own. The person is a Nextcloud user or a vCard contact, the link's role is one of the role types this instance declares, and the `role` record on the case is the projection of that link. An initiator link names the requester on the case, the People tab shows who is on it, and a file request is addressed to one of those people. This capability covers how those links are read, projected and shown.

## Requirements

### Requirement: REQ-POC-001 A person linked to a case SHALL become a role record on that case

When OpenRegister announces a person link on a case object, dossiq SHALL keep one `role` record per link: `case` the case, `roleType` the role type the link's role names, `participant` the person's uid (`user:<uid>` for a Nextcloud user, the vCard uid for a contact), `name` the person's display name and `description` the link's note. A changed link SHALL update that record and an unlinked person SHALL remove it. A role record the projection did not write SHALL be left alone, so seed data and hand-made roles survive.

#### Scenario: REQ-POC-001a Linking a user writes the role record
@e2e tests/e2e/case-people-on-the-case.spec.ts

- **GIVEN** a case whose schema declares its role types as its link vocabulary
- **WHEN** a handler links user `jan` in the role type named Behandelaar
- **THEN** a `role` record MUST exist with that case, that role type, `participant` `user:jan` and `name` the user's display name
- **AND** the Parties section of the People tab MUST show the person

#### Scenario: REQ-POC-001b Unlinking removes the record it wrote
@e2e exclude covered by tests/Unit/Service/People/CaseRoleProjectionTest.php::testUnlinkingRemovesTheRecordAndClearsTheInitiator and ::testUnlinkingSomebodyElseLeavesTheInitiatorAlone (phpunit)
- **GIVEN** the link above
- **WHEN** the link is removed
- **THEN** the `role` record MUST be gone
- **AND** a `role` record that names no linked person MUST be untouched

#### Scenario: REQ-POC-001c A link whose role names no role type writes nothing
@e2e exclude covered by tests/Unit/Service/People/CaseRoleProjectionTest.php::testARoleThatNamesNoRoleTypeWritesNothing (phpunit)
- **GIVEN** a link whose role is not the uuid of a role type
- **WHEN** the projection runs
- **THEN** no `role` record MUST be created and the reason MUST be logged

### Requirement: REQ-POC-002 The case schema SHALL declare the instance's role types as its link vocabulary

`configuration.linkRoles` on the case schema SHALL carry one entry per published role type, keyed by the role type's uuid and labelled by its name. It SHALL be written by a repair step and again after a role type is saved, so the picker offers the role types this instance has. Role types of every case type SHALL be in the one vocabulary, because one case schema serves them all.

#### Scenario: REQ-POC-002a The vocabulary follows the role types
@e2e exclude covered by tests/Unit/Service/People/CaseRoleVocabularyTest.php::testTheRoleTypesBecomeTheVocabulary and tests/Unit/Listener/RoleTypeVocabularyListenerTest.php::testARoleTypeChangeResyncsTheVocabulary (phpunit)
- **GIVEN** three published role types across two case types
- **WHEN** the sync runs
- **THEN** the case schema's `linkRoles` MUST hold three entries, keyed by uuid and labelled by name
- **AND** a role type added later MUST appear after the next save

#### Scenario: REQ-POC-002b A role outside the vocabulary is refused at the source
@e2e exclude The 400 is OpenRegister's answer to a link role outside the schema's linkRoles, so it belongs in OpenRegister's own tests and the Newman collection; dossiq's part, the vocabulary the refusal checks against, is covered by tests/Unit/Service/People/CaseRoleVocabularyTest.php::testTheRoleTypesBecomeTheVocabulary (phpunit)
- **GIVEN** the vocabulary above
- **WHEN** a link is posted with a role that is not one of those keys
- **THEN** OpenRegister MUST refuse it with 400 and no `role` record MUST appear

### Requirement: REQ-POC-003 An initiator link SHALL name the requester on the case

A link whose role type carries the generic role `initiator` SHALL fill `initiatorDisplayName` with the person's display name and `initiatorSourceId` with their uid, and SHALL clear both when the link is removed. `requester` and `initiatorType` SHALL NOT be written by the projection: a user or a contact is not a row in the requester register.

#### Scenario: REQ-POC-003a The case lists the linked initiator by name
@e2e tests/e2e/case-people-on-the-case.spec.ts

- **GIVEN** a case with no requester
- **WHEN** a person is linked in the initiator role type
- **THEN** `initiatorDisplayName` MUST be that person's name and the case list's Requester column MUST show it
- **AND** `requester` MUST still be empty

#### Scenario: REQ-POC-003b Removing the initiator link clears the name
@e2e exclude covered by tests/Unit/Service/People/CaseRoleProjectionTest.php::testUnlinkingRemovesTheRecordAndClearsTheInitiator and ::testUnlinkingSomebodyElseLeavesTheInitiatorAlone (phpunit)
- **WHEN** the initiator link is removed
- **THEN** `initiatorDisplayName` and `initiatorSourceId` MUST be empty
- **AND** a case whose requester was picked the old way MUST keep it

### Requirement: REQ-POC-004 The People tab SHALL show the people on the case

The Parties section SHALL render the contacts integration on the case object, so the people are grouped by role type with their avatar, email, validity window and note, and linking a person offers Nextcloud users and contacts.

#### Scenario: REQ-POC-004a Parties lists people, not identifiers
@e2e tests/e2e/case-people-on-the-case.spec.ts

- **GIVEN** a case with two people linked in different role types
- **WHEN** the handler opens the Parties tab
- **THEN** the Parties section MUST show both under their role type's name, with their display names

### Requirement: REQ-POC-005 A file request SHALL be addressed to a party of the case

The Files tab's New menu SHALL offer "Request a file from a party". The dialog SHALL list the people on the case, SHALL disable a person with no email address and say why, and on confirmation SHALL create an email share of the case folder with create-only permission, carrying an optional note and expiry. What the party uploads lands in the case folder and becomes a document of the case through `document-projection`.

#### Scenario: REQ-POC-005a The request names a person of the case
@e2e tests/e2e/case-people-on-the-case.spec.ts

- **GIVEN** a case with a linked person who has an email address
- **WHEN** the handler chooses "Request a file from a party" and picks that person
- **THEN** an email share of the case folder MUST be created for that address with create permission and no read permission
- **AND** the dialog MUST report the recipient it sent to

#### Scenario: REQ-POC-005b A person with no address is shown and disabled
@e2e exclude covered by tests/vitest/fileRequestDialog.spec.js "lists every party and disables the one with no address, with the reason" (vitest)
- **GIVEN** a case with a linked person who has no email address
- **WHEN** the dialog lists the people
- **THEN** that person MUST be listed, not selectable, with the reason beside them

#### Scenario: REQ-POC-005c A person who is not on the case is refused
@e2e exclude The file request dialog lists only the people linked to the case, so a browser cannot name somebody who is not on it; the refusal is an API answer (404, no share). Pinned by tests/Unit/Service/People/FileRequestServiceTest.php testSomebodyWhoIsNotOnTheCaseIsRefused; the 404 belongs in the Newman collection.
- **WHEN** a request names a person with no link to the case
- **THEN** the response MUST be 404 and no share MUST be created

### Requirement: A case carries a handler and a coordinator (REQ-HAND-05)

A case SHALL carry two named seats: the handler doing the work, which
remains `assignee`, and a coordinator answerable for it, bound as a role
on the case rather than a second assignee field. Both SHALL be assignable,
both SHALL be searchable, and both SHALL be shown on the case's people
panel, as board DqCaseParties draws them: the handler in the Zetels card
(Behandelaar), the coordinator under Partijen with the role, so there is one
place to look for everyone on the case. The Zetels card SHALL NOT repeat the
coordinator.

#### Scenario: behandelaar and casemanager are two people
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a case
- **WHEN** a teamleider names a handler and a coordinator
- **THEN** the case SHALL carry both
- **AND** the people panel SHALL show the handler under Zetels and the coordinator under Partijen, each with their role

#### Scenario: a coordinator finds their cases
@e2e exclude covered by tests/Unit/Service/CaseCoordinatorSeatTest.php::testACoordinatorFindsTheirCases (phpunit)
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a person who is coordinator on four cases and handler on none
- **WHEN** they search their cases
- **THEN** those four SHALL be found

#### Scenario: a handover keeps the seats it can
@e2e exclude covered by tests/Unit/Service/InternalCaseHandoverTest.php::testAHandoverEmptiesASeatTheReceivingTeamCannotFill and ::testAHandoverKeepsASeatTheReceivingTeamShares (phpunit)

- **GIVEN** a case with a handler and a coordinator
- **WHEN** it is handed to another team
- **THEN** any seat whose holder is not in the receiving team SHALL be emptied and recorded
- **AND** the emptying SHALL be visible on the case

### Requirement: A case type may require a coordinator before signing (REQ-HAND-06)

A case type SHALL be able to declare that a coordinator is required before
a besluit is signed. Where it is declared and the seat is empty, the
signing act SHALL be refused with a 4xx carrying `{message, error}` naming
the rule. A case type that does not declare it SHALL never ask for a
coordinator.

#### Scenario: the Awb answer is signed by the second seat
@e2e exclude covered by tests/Unit/Service/CoordinatorRequiredBeforeSigningTest.php::testAnEmptySeatRefusesTheSigning (phpunit)
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a case type requiring a coordinator before signing, and an empty seat
- **WHEN** a handler signs the besluit
- **THEN** it SHALL be refused
- **AND** the refusal SHALL name the coordinator requirement

#### Scenario: with the seat filled it signs
@e2e exclude covered by tests/Unit/Service/CoordinatorRequiredBeforeSigningTest.php::testWithTheSeatFilledItSigns (phpunit)
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** the same case type with a coordinator named
- **WHEN** the besluit is signed
- **THEN** it SHALL be accepted

#### Scenario: a melding asks for nobody
@e2e exclude covered by tests/Unit/Service/CoordinatorRequiredBeforeSigningTest.php::testACaseTypeThatDeclaresNothingAsksForNobody (phpunit)

- **GIVEN** a case type with no coordinator requirement
- **WHEN** a handler closes a case of that type
- **THEN** no coordinator SHALL be asked for

### Requirement: Everything a leaver holds moves in one act (REQ-HAND-07)

dossiq SHALL offer one act that moves everything a person holds to another
person or team: cases where they are the handler, cases where they are the
coordinator, their open tasks, and their drafts. The act SHALL be previewed
before it runs, naming what will move and how much. It SHALL record who
ran it, when, what moved and where from. It SHALL listen for an
offboarding signal from humaniq when one exists, and until then SHALL be
started by an administrator naming the person.

#### Scenario: uitdiensttreding is one act
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a person holding nine cases, three coordinator seats, four tasks and two drafts
- **WHEN** an administrator hands their work to a colleague
- **THEN** all eighteen SHALL move
- **AND** the act SHALL be recorded with who ran it

#### Scenario: it is previewed before it runs
@e2e exclude covered by tests/Unit/Service/LeaverHandoverTest.php::testThePreviewNamesWhatWillMoveAndMovesNothing (phpunit)
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** an administrator starting a leaver handover
- **WHEN** they open it
- **THEN** it SHALL name what will move and how much
- **AND** nothing SHALL move until they confirm

#### Scenario: a draft does not become unreadable
@e2e tests/e2e/handing-a-case-over.spec.ts

- **GIVEN** a draft case private to a person who has left
- **WHEN** their work is handed over
- **THEN** the draft SHALL be readable by the receiving person

#### Scenario: what moved is traceable afterwards
@e2e exclude covered by tests/Unit/Service/LeaverHandoverTest.php::testWhatMovedIsReadableOnTheCase (phpunit)

- **GIVEN** a completed leaver handover
- **WHEN** a case that moved is opened
- **THEN** it SHALL record that it moved, from whom, and by whose act

### Requirement: A leaver's open work is counted for integriq's directory sync (REQ-HAND-08)

When integriq's directory sync or a SCIM deactivate removes an account, it
dispatches `OCA\Integriq\Event\OpenWorkQueryEvent` and reports `unknown` for
every app that does not answer. dossiq SHALL answer with the number of items
REQ-HAND-07's preview counts for that account: the open cases they handle, the
cases they coordinate and their open tasks. It SHALL count as the background
service account, because the caller has no handler session. It SHALL NOT answer
when it cannot count, so that a failure reads as `unknown` and never as zero.
Answering SHALL move nothing.

#### Scenario: a leaver's open work is reported by count
@e2e exclude integriq dispatches the event from a directory run or a SCIM call, which no browser drives; tests/Unit/Listener/OpenWorkQueryListenerTest.php covers it.

- **GIVEN** a removed account that handles two open cases, coordinates one and holds three open tasks
- **WHEN** integriq asks for the account's open work
- **THEN** dossiq SHALL answer `6` under its app id
- **AND** no case or task SHALL change hands

#### Scenario: a count that cannot be made stays unknown
@e2e exclude Same reason; covered by tests/Unit/Listener/OpenWorkQueryListenerTest.php.

- **GIVEN** the background service account is not configured, or the case read fails
- **WHEN** integriq asks for a removed account's open work
- **THEN** dossiq SHALL NOT answer
- **AND** a warning SHALL be logged naming the account

### Requirement: The case schema's role vocabulary survives a rewrite of the schema

When the case schema is updated by anything (a register import, an upgrade, an admin), the system SHALL write the instance's role types back into its `linkRoles` when they are missing, so a person linked in a role type is shown under the role type's name.

#### Scenario: A window refresh re-imports the register
@e2e exclude covered by tests/Unit/Listener/CaseSchemaVocabularyListenerTest.php::testAnUpdateOfTheCaseSchemaWritesTheRoleTypesBack (phpunit); a register re-import is an occ or repair run, which no browser drives
- GIVEN the case schema's link roles hold the role type "Gemachtigde" (3c0f5a00-0000-4000-a000-0000000c0002)
- WHEN the register is imported again and the case schema's link roles are reset to the generic party roles
- THEN the role types are written back
- AND J. van Wijk's row in Rollen reads "Gemachtigde", not the uuid

#### Scenario: The import saves its own copy of the case schema after the sync ran
@e2e exclude covered by tests/Unit/Service/People/CaseRoleVocabularyTest.php::testASaveBehindTheMappersCacheIsUndone (phpunit); the stale copy lives in OpenRegister's per-request mapper cache, which no browser can reach
- GIVEN a register import updates the case schema, and that update has already written the role types back
- WHEN the import then saves its own copy of the case schema, holding only the generic party roles
- THEN the role types are written back again, read against the stored schema rather than the copy cached earlier in the request
- AND J. van Wijk's row in Rollen still reads "Gemachtigde", not the uuid
