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
