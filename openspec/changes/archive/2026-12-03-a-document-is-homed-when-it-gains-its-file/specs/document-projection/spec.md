# document-projection Delta: a-document-is-homed-when-it-gains-its-file

**Status**: draft
**Scope**: the listener that moves a joined document's file into its case folder.

## ADDED Requirements

### Requirement: A document is homed when it gains its file

When an `informatieobject` is updated and its `fileId` changes to a new file while the file is still in the record's own folder, the file SHALL move into the folder of the case of the record's earliest `zaakinformatieobject` (by `registrationDate`). An update that keeps the same `fileId`, a record without a file and a record without a join SHALL move nothing.

#### Scenario: An example set names the file after the join
@e2e exclude Needs an example-set install on a live stack; pinned in tests/Unit/Listener/DocumentJoinHomingListenerTest.php.

- **GIVEN** an `informatieobject` whose file is in its own folder and a `zaakinformatieobject` joining it to case A
- **WHEN** a change sets the record's `fileId`
- **THEN** the file SHALL be in case A's folder
- **AND** case A's Files tab SHALL list it

#### Scenario: A save that keeps the file moves nothing
@e2e exclude Pinned in tests/Unit/Listener/DocumentJoinHomingListenerTest.php.

- **GIVEN** an `informatieobject` with `fileId` 42
- **WHEN** it is saved again with `fileId` 42
- **THEN** nothing SHALL be moved

### Requirement: A file written into a record's own folder is homed when the writing process ends

When a file is written directly into the own folder of an object under the register tree that is not a case, the file SHALL be homed, when the writing process ends, into the folder of the case of that object's earliest `zaakinformatieobject` (by `registrationDate`), as the system. An object without a join, a file in a sub-folder and a file outside the register tree SHALL move nothing. A failure SHALL be logged and SHALL NOT be thrown. This covers writes OpenRegister makes as a system operation (an example-set install), in which it withholds object events, so the join and the `fileId` change never reach the join listener.

#### Scenario: An example set installed with occ homes its confirmation letter
@e2e exclude Needs an `occ openregister:example-set:install kvk` on a live stack; verified live, pinned in tests/Unit/Service/CaseDocuments/DeferredRecordHomingTest.php.

- **GIVEN** a fresh stack with the KvK case-type packages installed
- **WHEN** `occ openregister:example-set:install kvk` runs
- **THEN** 'Bevestiging inschrijving Bakkerij De Gouden Korst.docx' SHALL be in the folder of case HR-2026-0412
- **AND** its record's `fileId` SHALL name that file
- **AND** HR-2026-0412's Files tab SHALL list it as one of its own files

#### Scenario: A record without a join moves nothing
@e2e exclude Pinned in tests/Unit/Service/CaseDocuments/DeferredRecordHomingTest.php.

- **GIVEN** a file written into the own folder of an object that has no join
- **WHEN** the process ends
- **THEN** nothing SHALL be moved
