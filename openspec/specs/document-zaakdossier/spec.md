---
status: done
---

# document-zaakdossier Specification

## Purpose
Manages the document dossier of a zaak using ZGW-compliant informatieobject and zaakinformatieobject records, so a document can be linked to multiple cases without duplication and follows a forward-only concept → definitief → gearchiveerd lifecycle. Access to every document is gated by its vertrouwelijkheidaanduiding at the service layer, and the dossier view groups documents by type with upload (metadata dialog), version history, full-text search, bulk ZIP export with manifest, and a range-capable ZGW DRC download endpoint. A repair step back-fills ZGW metadata for pre-existing linked files.

## Requirements

### Requirement: REQ-ZAK-001 Zaak objects MUST support linked documents via ZGW informatieobject and zaakinformatieobject

Every document MUST be represented as both a Nextcloud file stored in the case's own folder at
`Open Registers/{Register Title} Register/{caseUuid}/` AND an `informatieobject` register object
that references it through `fileId` and carries the following ZGW DRC-compliant fields:
`titel`, `bestandsnaam`, `bestandsomvang`, `formaat`, `vertrouwelijkheidaanduiding`,
`auteur`, `status`, `informatieobjecttype`, `creatiedatum`, `bronorganisatie`, `taal`,
`beschrijving`, `link`, `integriteit.algoritme`, `integriteit.waarde`, `vergrendeldOp`, `fileId`.
The file is on the case; the record is its projection (see `document-projection`). The link
between the zaak and the informatieobject MUST be a separate `zaakinformatieobject` join object
with fields: `zaak`, `informatieobject`, `aardRelatieWeergave`, `registratiedatum`, so a single
document can be linked to multiple cases while its file lives in one case's folder.

#### Scenario: REQ-ZAK-001a Upload creates informatieobject and zaakinformatieobject
- **GIVEN** zaak `vergunning-2026-0042` exists in register `Vergunningen`
- **WHEN** a user uploads `aanvraagformulier.pdf` into the case through the Files tab or through `CaseDocumentsService.uploadDocument()`
- **THEN** the file MUST be stored at `Open Registers/Vergunningen Register/{caseUuid}/aanvraagformulier.pdf`, attached to the case object
- **AND** an `informatieobject` register object MUST exist with `titel`, `bestandsnaam`,
  `formaat`, `auteur`, `creatiedatum`, `bronorganisatie`, `taal` (`nld`) and `fileId` populated
- **AND** a `zaakinformatieobject` join object MUST exist with `zaak` → the case and `informatieobject` → the record

#### Scenario: REQ-ZAK-001b Same informatieobject linked to two cases without duplication
@e2e exclude covered in part by tests/Unit/Service/CaseDocuments/DossierRecordsTest.php::testLinkingTwiceCreatesOneJoin and ::testUnlinkingFromOneCaseKeepsTheDocumentAndTheOtherJoin (phpunit): linking the same document to a case twice creates one join, and a document can hold joins to two cases. Not tested: that the second case's Files tab shows the row as a linked row naming case A
- **GIVEN** an `informatieobject` whose file lives in case A's folder
- **WHEN** a `zaakinformatieobject` joins it to case B
- **THEN** there MUST be exactly one file and one `informatieobject`, and two join objects
- **AND** case B's Files tab MUST show the document as a linked row naming case A

#### Scenario: REQ-ZAK-001c Unlink preserves informatieobject
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DossierRecordsTest.php::testUnlinkingFromOneCaseKeepsTheDocumentAndTheOtherJoin (phpunit)
- **GIVEN** an `informatieobject` joined to cases A and B, its file in A's folder
- **WHEN** the join to B is deleted
- **THEN** the `informatieobject`, its file and the join to A MUST be unchanged

### Requirement: REQ-ZAK-002 Informatieobjecten MUST follow the ZGW status lifecycle concept → definitief → gearchiveerd

The `status` field MUST enforce a one-way, forward-only lifecycle. `CaseDocumentsService.transitionStatus()`
MUST validate each transition and:
- Set `vergrendeldOp` to the current timestamp when status transitions to `definitief`
- Block `CreateFileHandler.saveFile()` upsert (new version upload) when status = `definitief`
- Return HTTP 409 from `DeleteFileHandler` for `definitief` documents
- Allow reverse transitions from `definitief` to any earlier status: NEVER (HTTP 400)

#### Scenario: REQ-ZAK-002a Transition concept → definitief locks the file
@e2e exclude covered by tests/Unit/Service/CaseDocumentsServiceTest.php::testTransitionToDefinitiefLocks and ::testUpdateMetadataRejectsDefinitief and tests/Unit/Controller/CaseDocumentsControllerCoverageTest.php::testUpdateMetadataConflictIs409 (phpunit)

- **GIVEN** informatieobject `besluit.pdf` with `status` = `draft` (concept)
- **WHEN** `CaseDocumentsService.transitionStatus(id, 'final')` is called
- **THEN** `status` MUST change to `final` (definitief)
- **AND** `lockedOn` MUST be set to the current datetime
- **AND** a subsequent change of its metadata MUST be refused with a conflict, which the controller answers as HTTP 409

#### Scenario: REQ-ZAK-002b Reverse transition definitief → concept is rejected

- **GIVEN** informatieobject `besluit.pdf` with `status` = `definitief`
- **WHEN** any actor calls `transitionStatus(id, 'concept')` via `PATCH /api/informatieobjecten/{id}/status`
- **THEN** the API MUST return HTTP 400 Bad Request
- **AND** the response body MUST indicate the invalid transition
- **AND** the `status` and `vergrendeldOp` MUST remain unchanged

@e2e exclude Reverse-transition rejection is an API contract (HTTP 400 from `PATCH /api/informatieobjecten/{id}/status`) asserted in the Newman collection; the UI never offers the backwards transition, so no UI flow can exercise it.

#### Scenario: REQ-ZAK-002c Deletion of definitief document is rejected

- **GIVEN** informatieobject `besluit.pdf` with `status` = `definitief`
- **WHEN** a user attempts to delete the document via `DeleteFileHandler` or the dossier UI
- **THEN** the deletion MUST be rejected with HTTP 409 Conflict
- **AND** the informatieobject record MUST remain intact


#### Scenario: REQ-ZAK-002d Transition definitief → gearchiveerd is permitted

- **GIVEN** informatieobject with `status` = `definitief`
- **WHEN** `transitionStatus(id, 'gearchiveerd')` is called (e.g., by the archival process)
- **THEN** the status MUST update to `gearchiveerd`
- **AND** the transition MUST be recorded in the OpenRegister audit trail

@e2e exclude Archival transition is driven by a background/archival process, not a UI control, and the audit-trail write is an OpenRegister side effect; asserted in tests/Unit/Service/CaseDocumentsServiceTest.

---

### Requirement: REQ-ZAK-003 Access to informatieobjecten MUST be gated by vertrouwelijkheidaanduiding

`InformatieobjectAccessGuard` MUST enforce the ZGW confidentiality hierarchy
(ordered lowest → highest: `openbaar`, `beperkt_openbaar`, `intern`, `zaakvertrouwelijk`,
`vertrouwelijk`, `confidentieel`, `geheim`, `zeer_geheim`) on every read, share, publish,
and download operation. Guards MUST be checked at the service layer, not only in the UI.

#### Scenario: REQ-ZAK-003a User below clearance level cannot read a document

- **GIVEN** informatieobject has `vertrouwelijkheidaanduiding` = `geheim`
- **AND** the requesting user's clearance is `vertrouwelijk` (two levels below)
- **WHEN** `InformatieobjectAccessGuard.canRead(user, informatieobject)` is evaluated
- **THEN** the guard MUST return `false`
- **AND** the API MUST respond with HTTP 403 Forbidden
- **AND** the document MUST NOT appear in the dossier listing for that user


#### Scenario: REQ-ZAK-003b Filtered dossier listing respects clearance

- **GIVEN** a dossier with 10 documents at various vertrouwelijkheidaanduiding levels
- **AND** the user has clearance `intern`
- **WHEN** `GET /api/cases/{caseId}/dossier` is called
- **THEN** `InformatieobjectAccessGuard.filterDossierForUser()` MUST remove all documents
  with vertrouwelijkheidaanduiding above `intern` from the response
- **AND** documents with `openbaar`, `beperkt_openbaar`, or `intern` MUST be returned


#### Scenario: REQ-ZAK-003c Public share rejected for confidential documents

- **GIVEN** informatieobject has `vertrouwelijkheidaanduiding` = `vertrouwelijk`
- **WHEN** a user attempts to create a public share link for this document
- **THEN** `InformatieobjectAccessGuard.canPublish(informatieobject)` MUST return `false`
- **AND** the share creation MUST be blocked with an appropriate error message

@e2e exclude Public-share refusal (`canPublish`) is a service-layer guard asserted in tests/Unit/Service/InformatieobjectAccessGuardTest; share creation runs through Nextcloud's own sharing UI, outside the dossiq e2e surface.

#### Scenario: REQ-ZAK-003d Default vertrouwelijkheidaanduiding from informatieobjecttype

- **GIVEN** informatieobjecttype `intern-advies` has default `vertrouwelijkheidaanduiding` = `intern`
- **WHEN** a user uploads a document of this type without specifying a classification
- **THEN** the informatieobject MUST receive `vertrouwelijkheidaanduiding` = `intern`
- **AND** the user MAY override to a more restrictive level but NOT to a less restrictive one

@e2e exclude Default-classification inheritance from informatieobjecttype and the one-way override rule are resolved server-side on create; asserted in tests/Unit/Service/CaseDocumentsServiceTest + Newman.

---

### Requirement: REQ-ZAK-004 The zaakdossier view MUST render documents grouped by informatieobjecttype

> Retired from the case page on 2026-09-13 (Ruben): the Files tab holds the case folder as a files browser on the Files app's primitives, and the dossier list, its upload dialog and their e2e suite left the page with it. The informatieobject API, the register and `CaseDocumentsController` stay. Since `documents-live-on-the-case` the documents ARE the files in that browser: each row is a document, its Document properties action edits the record, and a document joined from another case renders as a linked row. The grouped dossier view described below is no longer rendered anywhere; the scenarios are kept as the record of it and the Files tab answers to `case-dashboard-view` and `document-projection` instead.

`DossierTab.vue` MUST render the complete dossier for a zaak, grouping documents in collapsible
sections per `informatieobjecttype` via `DossierGroup.vue`. `DocumentRow.vue` MUST display
for each document: thumbnail (Nextcloud preview API at `/index.php/core/preview?fileId={id}&x=64&y=64`),
titel, status badge (orange=concept, green=definitief, grey=gearchiveerd),
`vertrouwelijkheidaanduiding` badge, `creatiedatum`, `auteur`, `bestandsomvang`, and an action
menu (open, share, publish, version history, delete-if-concept). The tab header MUST show a
count badge (e.g., "Dossier (8)").

#### Scenario: REQ-ZAK-004a Dossier groups documents by type with count badge
@e2e exclude The grouped dossier view left the page on 2026-09-13; the Files tab is the document surface and is asserted under `case-dashboard-view` and `document-projection`.

- **GIVEN** a zaak with 8 documents of 3 types
- **WHEN** the dossier tab renders
- **THEN** documents are grouped in 3 collapsible sections and the header reads "Dossier (8)"

#### Scenario: REQ-ZAK-004b Empty dossier shows upload CTA with drag-and-drop zone
@e2e exclude Retired with the grouped dossier view on 2026-09-13; the empty case folder's own empty state in the Files tab is asserted under `case-dashboard-view`.

- **GIVEN** a zaak with no documents
- **WHEN** the dossier tab renders
- **THEN** an upload call to action with a drop zone renders

#### Scenario: REQ-ZAK-004c Sort and filter controls work per column
@e2e exclude Retired with the grouped dossier view on 2026-09-13; the files browser sorts by name, size and modified.

- **GIVEN** a dossier with documents
- **WHEN** the handler sorts or filters a column
- **THEN** the list follows

### Requirement: REQ-ZAK-005 Upload MUST present a metadata dialog and require informatieobjecttype and vertrouwelijkheidaanduiding

Since `documents-live-on-the-case` a drop in the Files tab stores the file at once with the
derived defaults of `document-projection` REQ-DPR-001; the metadata dialog is the Document
properties action on the row, where `informatieobjecttype` and `vertrouwelijkheidaanduiding` MUST
be present before the record can leave `concept`. The dialog MUST still be the surface that sets
both, and `CaseDocumentsService.uploadDocument()` MUST still require both when called with a
metadata payload.

#### Scenario: REQ-ZAK-005a Drag-drop triggers metadata dialog before upload
@e2e tests/e2e/case-documents-on-the-case.spec.ts

- **GIVEN** a case's Files tab
- **WHEN** the handler drops a file
- **THEN** the file MUST be stored and listed before any dialog opens
- **AND** the row's Document properties action MUST open the metadata dialog on the file's record with the derived defaults filled in

#### Scenario: REQ-ZAK-005b Per-file upload progress with shared metadata
@e2e exclude The upload runs through the files browser, which shows a progress row per file; shared metadata is the case type's document defaults, asserted under `document-projection`.

- **GIVEN** three files dropped together
- **WHEN** they upload
- **THEN** each shows its own progress and each record carries the same defaults

#### Scenario: REQ-ZAK-005c File validation blocks executable uploads
@e2e exclude covered in part by tests/Unit/Service/CaseDocuments/DossierUploadHandlerTest.php::testAnExecutableIsRefusedWithoutStoringIt, ::testBlockedExtensionsAreExecutable and ::testExecutableMagicBytesAreDetected (phpunit): an executable sent through the upload handler is refused by name, by extension or by magic bytes, and is never stored. Spec drift: the scenario describes a file dropped into the case folder and the projection removing it with a notice, and `DocumentProjectionService` has no executable check, so that path is not guarded or tested
- **GIVEN** a handler drops `setup.exe` into the case folder
- **WHEN** the projection runs
- **THEN** no `informatieobject` MUST be created for it and the file MUST be removed with a notice naming the reason

### Requirement: REQ-ZAK-006 Version history MUST be surfaced via Nextcloud Files versions API

`VersionHistoryPanel.vue` MUST fetch document versions via
`/dav/versions/{userId}/versions/{fileId}` and display for each version:
version number, timestamp, and uploader. Each version MUST be downloadable.
Restore action MUST be disabled when informatieobject status = `definitief`.

#### Scenario: REQ-ZAK-006a Concept document version history shows restore

- **GIVEN** informatieobject `aanvraag.pdf` with `status` = `concept` has 3 versions
- **WHEN** the user opens VersionHistoryPanel
- **THEN** all 3 versions MUST be listed with version number, timestamp, and uploader
- **AND** each version MUST have a "Downloaden" link
- **AND** versions 1 and 2 MUST have an active "Herstellen" button


#### Scenario: REQ-ZAK-006b Restore is disabled for definitief documents

- **GIVEN** informatieobject `besluit.pdf` with `status` = `definitief` has 2 versions
- **WHEN** the user opens VersionHistoryPanel
- **THEN** both versions MUST be listed
- **AND** the "Herstellen" button MUST be visibly disabled on all versions
- **AND** hovering the disabled button MUST show "Definitieve documenten kunnen niet worden gewijzigd"

---

### Requirement: REQ-ZAK-007 Full-text search MUST be available within the dossier scope

`TextExtractionService` MUST run asynchronously via `FileTextExtractionJob` after each upload.
Extracted text MUST be indexed for search within the dossier. Dossier-scoped content and
metadata search MUST be supported via `FileSearchController`.

#### Scenario: REQ-ZAK-007a Upload triggers async text extraction

- **GIVEN** a user uploads `aanvraagformulier.pdf` containing readable text
- **WHEN** the upload completes
- **THEN** `TextExtractionService` MUST schedule asynchronous text extraction via
  `FileTextExtractionJob` or `CronFileTextExtractionJob`
- **AND** the document MUST become full-text searchable once extraction completes
- **AND** the upload response MUST not wait for extraction to finish

@e2e exclude Asynchronous job scheduling (`FileTextExtractionJob`) completes outside the request the browser observes; asserted in tests/Unit/Service/CaseDocumentsServiceTest and by the background-job unit tests.

#### Scenario: REQ-ZAK-007b Dossier search returns only matching documents

- **GIVEN** a dossier with 25 documents, 3 containing the phrase "brandveiligheidsplan"
- **WHEN** the user searches "brandveiligheidsplan" in the dossier search bar
- **THEN** exactly the 3 matching documents MUST be returned with highlighted snippets
- **AND** documents not in this dossier MUST NOT appear in results


---

### Requirement: REQ-ZAK-008 Bulk operations MUST support ZIP export with manifest, bulk status transition, and bulk metadata update

`BulkActionsBar.vue` MUST appear when the user selects multiple documents. `ZipManifestBuilder`
MUST produce a streaming ZIP (via ZipStream) containing selected documents in
informatieobjecttype sub-folders plus a `manifest.csv` with columns:
`bestandsnaam`, `titel`, `informatieobjecttype`, `status`, `vertrouwelijkheidaanduiding`,
`creatiedatum`, `auteur`. Documents above the caller's clearance MUST be excluded from the ZIP.

#### Scenario: REQ-ZAK-008a ZIP export includes manifest.csv and type sub-folders
@e2e exclude covered in part by tests/Unit/Service/ZipManifestBuilderTest.php::testBuildManifestColumnsAndRows and ::testBuildZipHasManifestAndTypeFolders and tests/Unit/Service/CaseDocuments/DossierZipExporterTest.php::testASelectionNarrowsToAListOfThoseDocuments and ::testTheArchiveBytesAreReturnedForEitherLayout (phpunit): the archive holds `manifest.csv` with a row per document and a sub-folder per type, and a selection narrows the documents. Not tested: the memory behaviour of the streaming, the button and the eight-document example

- **GIVEN** a dossier with 8 documents across 3 informatieobjecttype values
- **WHEN** the user selects all 8 and clicks "Download selectie als ZIP"
- **THEN** `POST /api/cases/{caseId}/dossier/zip` MUST stream a ZIP without loading all files
  into memory simultaneously
- **AND** the ZIP MUST contain sub-folders per informatieobjecttype
- **AND** the ZIP MUST contain `manifest.csv` with all 8 rows populated

#### Scenario: REQ-ZAK-008b ZIP excludes documents above caller clearance
@e2e exclude not covered here: the archive is built from the documents the caller's read of the dossier returned, so the clearance cut happens when OpenRegister answers that read, and no test in this repository asserts that a document above the caller's clearance is missing from the archive and the manifest. Covered around it: tests/Unit/Controller/CaseDocumentsDownloadControllerGuardTest.php::testCallerWithoutCaseAccessIsRefusedBeforeAnyDocumentIsRead (phpunit)

- **GIVEN** a dossier has 8 documents, 2 of which have `vertrouwelijkheidaanduiding` = `geheim`
- **AND** the caller's clearance is `vertrouwelijk`
- **WHEN** a full-dossier ZIP is requested
- **THEN** the ZIP MUST contain only 6 documents
- **AND** `manifest.csv` MUST contain only those 6 rows


#### Scenario: REQ-ZAK-008c Bulk status transition returns per-document result
@e2e exclude covered in part by tests/Unit/Service/CaseDocuments/InformatieobjectStatusLifecycleTest.php::testABulkRunMovesEveryDocumentThatMayMove and tests/Unit/Service/CaseDocuments/BulkDocumentActionsTest.php::testUpdateAllReportsEachDocumentAndSkipsTheUncleared (phpunit): a bulk run answers one success or failure entry per document, a document that may not move fails with its reason and an uncleared one is skipped. Not tested: the route `POST /api/informatieobjecten/bulk/status` and the list the UI shows

- **GIVEN** the user selects 5 concept documents and clicks "Markeer als definitief"
- **WHEN** `POST /api/informatieobjecten/bulk/status` is called with all 5 IDs and `definitief`
- **THEN** `CaseDocumentsService.bulkTransitionStatus()` MUST return a per-ID success/failure list
- **AND** the UI MUST display which transitions succeeded and which failed with reasons

---

### Requirement: REQ-ZAK-009 ZGW DRC-compatible download MUST support HTTP Range requests for resumable streaming

The DRC download endpoint MUST stream the file the record's `fileId` names, wherever that file
lives: the case's folder for a document on the case, the record's own folder for an API-created
document not yet joined to a case. Range handling and clearance gating are unchanged.

#### Scenario: REQ-ZAK-009a ZGW DRC endpoint streams large file with Range support
@e2e exclude covered by tests/Unit/Controller/CaseDocumentsDownloadControllerContractTest.php::testDownloadZgwDocumentenServesASatisfiableRangeAs206PartialContent and ::testDownloadZgwDocumentenServesTheWholeDocumentWith200AndAcceptRanges (phpunit)
- **GIVEN** a document whose file is in its case's folder
- **WHEN** a client requests `/api/zgw/documenten/v1/enkelvoudiginformatieobjecten/{uuid}/download` with a Range header
- **THEN** the response MUST be 206 with the requested bytes of that file

#### Scenario: REQ-ZAK-009b Download blocked when user lacks clearance
@e2e exclude covered by tests/Unit/Controller/CaseDocumentsDownloadControllerContractTest.php::testDownloadFileReturnsTheClearanceDenialVerbatimAndReadsNoContent and ::testDownloadZgwDocumentenAppliesTheSameClearanceGateOnTheUuid (phpunit)
- **GIVEN** a document with `vertrouwelijkheidaanduiding` geheim
- **WHEN** a signed-in user below that clearance requests the case page's download
  `GET /api/informatieobjecten/{uuid}/download` (the ZGW URL is for ZGW clients with a token;
  Nextcloud's CORS handling signs a session user out there)
- **THEN** the response MUST be 403, whichever folder the file is in

### Requirement: REQ-ZAK-010 Existing linked files MUST be back-filled with ZGW informatieobject metadata

`BackfillInformatieobjectMetadata` MUST be an idempotent repair step registered via
`info.xml` `repair-steps`. It MUST iterate all existing object folders, create `informatieobject`
records with defaults (`status` = `concept`, `vertrouwelijkheidaanduiding` = `intern`,
`auteur` from file owner, `integriteit.waarde` computed via `hash_file('sha256', $path)`),
and create `zaakinformatieobject` joins for already-linked files. Files that already have an
informatieobject MUST be skipped.

#### Scenario: REQ-ZAK-010a Back-fill creates informatieobject for pre-existing file

- **GIVEN** a Nextcloud file `vergunning.pdf` linked to case `vergunning-1` without an
  informatieobject record
- **WHEN** `BackfillInformatieobjectMetadata::run()` executes
- **THEN** an `informatieobject` record MUST be created with `status` = `concept`,
  `vertrouwelijkheidaanduiding` = `intern`, `auteur` = file owner display name,
  and `integriteit.waarde` = SHA-256 hash of the file content
- **AND** a `zaakinformatieobject` join MUST link the informatieobject to `vergunning-1`

@e2e exclude `BackfillInformatieobjectMetadata` is an `info.xml` repair step that runs at install/upgrade, never from a UI action; asserted in the repair-step unit tests.

#### Scenario: REQ-ZAK-010b Back-fill is idempotent on re-run

- **GIVEN** `BackfillInformatieobjectMetadata` has already run and created informatieobject
  records for all existing files
- **WHEN** the repair step is executed a second time
- **THEN** NO new `informatieobject` or `zaakinformatieobject` records MUST be created
- **AND** existing records MUST remain unchanged

@e2e exclude Repair-step idempotence is proven by running the step twice and comparing record counts — a PHPUnit-level assertion (repair-step unit tests); there is no UI that re-runs a repair step.

### Requirement: REQ-ZAK-020 The version history of a case file opens from the file

The Files tab of a case SHALL offer Versions on every file row, and that
action SHALL open the version history of the file that was clicked. The
history SHALL list each version with its moment, its author and its size,
and SHALL offer download and restore on each. A property the server did
not send SHALL be shown as absent rather than as a value: an author
nobody recorded reads Unknown, and a size nobody sent is left off the
line rather than written as nought bytes.

Opening a version in a viewer is deliberately not required. Download is
how a reader opens an old version, because the Nextcloud viewer resolves
a file by its node and a version is not one. A separate View that only
downloaded would be a second name for one act.

dossiq SHALL store no version chain of its own: the versions are the
platform's, read and restored through the Nextcloud Files versions API.

#### Scenario: Versions opens on the file the row named

- **GIVEN** a case whose folder holds `besluit.pdf` with three versions
- **WHEN** a handler opens the row menu on `besluit.pdf` and picks Versions
- **THEN** the panel SHALL list three versions of `besluit.pdf`
- **AND** restoring the oldest SHALL make it the current file in the folder

#### Scenario: The panel reads the file the browser clicked, not a row it was never given
@e2e exclude a component rule with no state of its own to reach in a browser; covered by tests/vitest/versionHistoryPanel.spec.js ('prefers the fileId prop over a row that names another file', 'reads the versions of the fileId the files browser clicked', 'reads the document off row.informatieobject, through the case route') (vitest)

- **GIVEN** the panel is opened with a file id and with a row naming another file
- **WHEN** it reads the version history
- **THEN** it SHALL read the versions of the file id
- **AND** the row SHALL be used only when no file id arrived

#### Scenario: A panel handed no file refuses instead of showing an empty list
@e2e exclude a state no browser path reaches (every caller hands a file); covered by tests/vitest/versionHistoryPanel.spec.js ('refuses by name when it is handed neither a file id nor a row') (vitest)

- **GIVEN** the panel is opened with neither a file id nor a document row
- **WHEN** it renders
- **THEN** it SHALL say which file it could not find
- **AND** it SHALL NOT render an empty version list, because no versions and
  no file look identical to a reader

### Requirement: REQ-ZAK-021 A case file can be marked final or reclassified from its row

The Files tab SHALL offer mark final and change confidentiality on a file
row, and each act SHALL report what it changed. A file the act could not be
applied to SHALL be named rather than silently skipped, and an act that
found no document to work on SHALL refuse rather than report that it
changed nothing.

Acting on SEVERAL files at once is deliberately not required here. The
files browser carries no selection bar: the Files app's own list, its
selection bar and its inline rename are bound to the Files app's router and
cannot be mounted on a case page, which the component says of itself. A
bulk-actions declaration on that widget would therefore be read by nothing,
and a declared capability nobody can reach is the exact failure this change
exists to end. The whole case file as one download is REQ-ZAK-022.

#### Scenario: A file is marked final from its row

- **GIVEN** a case whose folder holds a file with a document record
- **WHEN** the handler picks Mark as final on that row and applies it
- **THEN** that document SHALL read final
- **AND** the other files in the folder SHALL be unchanged

#### Scenario: A file with no document record refuses rather than reporting nothing
@e2e exclude a timing branch that needs the projection listener held back; covered by the BulkDocumentActionDialog unit test

- **GIVEN** a file whose informatieobject record has not been written yet
- **WHEN** the handler marks it final
- **THEN** the act SHALL say no document record was found
- **AND** it SHALL NOT report a count of zero as a success

### Requirement: REQ-ZAK-022 The case file can be exported as one download

A case detail page SHALL offer Export dossier, and that action SHALL return
the case file as a zip carrying its manifest. A reader who may not read the
case SHALL be refused with a status and no bytes.

#### Scenario: A handler downloads the case file

- **GIVEN** a case with two documents and a reader who may read it
- **WHEN** that reader presses Export dossier
- **THEN** a zip SHALL download
- **AND** it SHALL contain both documents and a manifest naming them

#### Scenario: A reader who may not read the case gets nothing

@e2e exclude covered by tests/Unit/Controller/DossierExportControllerGuardTest.php::testCallerWithoutCaseAccessIsRefusedBeforeThePlanIsBuilt (phpunit)

- **GIVEN** a reader with no access to the case
- **WHEN** that reader calls the export endpoint for it
- **THEN** the response SHALL be 403
- **AND** no part of the zip SHALL be written to the response

### Requirement: REQ-ZAK-023 A registered dialog that no page opens fails the suite

Every modal registered in the app registry SHALL be named by at least one
manifest action, or SHALL carry a written reason for being registered
without one. The check SHALL assert how many entries it examined, so a run
that matched nothing cannot report success.

#### Scenario: Retiring a tab that owned a dialog turns the suite red
@e2e exclude a property of the test suite, not of a screen; covered by tests/vitest/registryOrphans.spec.js ('names every registered modal from at least one manifest action', which fails naming the orphan, and 'opens the two dialogs the retired Documents tab left behind') (vitest)

- **GIVEN** a registered modal opened only by one tab's row actions
- **WHEN** that tab is removed from the manifest and the entry is left behind
- **THEN** the registry orphan test SHALL fail
- **AND** it SHALL name the modal that no page opens

### Requirement: REQ-ZAK-024 A document carries free keywords

An `informatieobject` SHALL carry `keywords`, an optional list of free-text
strings of at most 64 characters each, declared facetable on the schema
(`lib/Settings/register.d/70-documents-of-the-case.json`). A keyword carries no
confidentiality default and no type: a document has one type and any number of
keywords. A handler SHALL edit them in the Document properties dialog that the
Files tab offers on every file row (`src/modals/DocumentMetadataDialog.vue`,
opened by the `rowActions` of the CaseDetail Files tab in `src/manifest.json`).
The dialog SHALL trim each keyword, drop empty and duplicate entries, cut each
to 64 characters and send plain strings, whether the person typed the keyword
or picked it. The metadata endpoint (`CaseDocumentsController`, the `keywords`
parameter) SHALL store the list on the record and SHALL leave it untouched when
the request carries no `keywords`. A document written before the property
existed SHALL read as carrying no keywords, never as an error
(`documentKeywords()` in `src/utils/dossierHelpers.js`).

Not covered today: the keywords are not shown on the file row and the case page
offers no keyword filter. The helpers that did both (`collectKeywords()`,
`filterGroupsByKeywords()`) lost their caller when the Documents tab was
retired on 2026-09-13.

#### Scenario: A handler tags a document from its row

- **GIVEN** a case with a file in its Files tab
- **WHEN** the handler opens Document properties on that row, types `bouwtekening` and ` bezwaar ` and saves
- **THEN** the document's record SHALL carry the keywords `bouwtekening` and `bezwaar`
- **AND** reopening the dialog SHALL show both keywords

#### Scenario: A document without keywords reads as an empty list
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentMetadataValuesTest.php::testAbsentOrNullKeywordsReadAsAnEmptyList (phpunit)

- **GIVEN** a document record with no `keywords` property, or with `keywords` set to null
- **WHEN** its keywords are read
- **THEN** the result SHALL be an empty list
- **AND** no error SHALL be raised

### Requirement: REQ-ZAK-011 A document names its sender and its recipients, and both are parties

The `informatieobject` schema SHALL carry `sender` and `recipients`. Each
value SHALL be a party of the case the document is on, identified by the
party uuid or by the contact uid of a link written before the party model.
A value that no party of the case answers to SHALL be dropped rather than
stored, and a free-text name SHALL never be stored.

#### Scenario: A submitted name that matches no party is dropped
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentCorrespondentsTest.php::testATypedNameIsDroppedAndTheSamePartysUuidIsKept (phpunit)

- **GIVEN** a case whose parties are Jan Jansen and Gemeente Utrecht
- **WHEN** a document is saved with `sender` set to the words `Jan Jansen`
- **THEN** `sender` SHALL be empty
- **AND** saving the same document with Jan Jansen's party uuid SHALL store that uuid

#### Scenario: A correspondent is resolved by e-mail address
@e2e exclude the resolver runs server side with no surface of its own; covered by DocumentCorrespondentsTest over a parties listing carrying an e-mail address

- **GIVEN** a party of the case holding the address `jan@example.org`
- **WHEN** a document is saved with `sender` set to `JAN@EXAMPLE.ORG`
- **THEN** `sender` SHALL hold that party's uuid

### Requirement: REQ-ZAK-012 Direction decides which correspondent a document may carry

An outgoing document SHALL carry recipients and no sender. An incoming
document SHALL carry a sender and no recipients. An internal document MAY
carry either. A correspondent that contradicts the direction SHALL be
dropped, and the document SHALL still be saved.

#### Scenario: A sender on an outgoing document is dropped
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentCorrespondentsTest.php::testASenderOnAnOutgoingDocumentIsDroppedAndTheRecipientsAreKept (phpunit)

- **GIVEN** a document with `direction` outgoing
- **WHEN** it is saved with both a sender and a recipient, each a party of the case
- **THEN** the stored `sender` SHALL be empty
- **AND** the stored `recipients` SHALL hold the recipient

### Requirement: REQ-ZAK-013 The writers set the correspondent, not the person

A write that files an outgoing document on a case SHALL set `recipients`
from the parties addressed by that send and SHALL set `direction` to
outgoing. The mail intake SHALL set `sender` from the message's From
address, matched against the parties of the case, and SHALL set
`direction` to incoming. An address no party holds SHALL leave `sender`
empty rather than create a party.

#### Scenario: A generated letter names its addressee
@e2e tests/e2e/document-correspondents.spec.ts

- **GIVEN** a case whose requester is a party
- **WHEN** a letter is generated on the case from a library template
- **AND** you open the letter's properties on the Files tab
- **THEN** Recipients SHALL name the requester
- **AND** Direction SHALL read outgoing

#### Scenario: An intake attachment names its sender
@e2e exclude the inbound writer runs in the mail intake listener, which has no page to drive; covered by InboundMailIntake's unit test over a fixture message with a From header

- **GIVEN** a mail from `jan@example.org` filed on a case whose party holds that address
- **WHEN** the document the intake filed is read
- **THEN** `sender` SHALL hold that party's uuid
- **AND** `direction` SHALL be incoming

### Requirement: REQ-ZAK-014 A dispatch record is written per correspondent

Every correspondent set on a document SHALL be recorded as a `dispatch`
row carrying the document, the case, the party and the role `afzender` or
`geadresseerde`, with `sendDate` on an outgoing document and
`receiveDate` on an incoming one. `contactPersonName` SHALL NOT be
written.

#### Scenario: Two recipients give two dispatch rows
@e2e exclude covered by tests/Unit/Service/CaseDocuments/CorrespondentWriterTest.php::testTwoAddresseesGiveTwoDispatchRows (phpunit)

- **GIVEN** an outgoing document on a case with two parties addressed
- **WHEN** the correspondents are written
- **THEN** two dispatch rows SHALL exist, each naming one party in the role `geadresseerde`
- **AND** each SHALL carry the document, the case and a `sendDate`

### Requirement: REQ-ZAK-015 The correspondents are on screen and can be filtered

The document properties dialog SHALL edit `sender` and `recipients` with a
picker offering the parties of the case. The dossier listing SHALL carry
both resolved to names and SHALL accept a `correspondent` filter naming
one party. The People tab SHALL list, per party, the documents that party
sent or received.

#### Scenario: The properties dialog offers the parties of the case
@e2e tests/e2e/document-correspondents.spec.ts

- **GIVEN** a case with two parties and a document on it
- **WHEN** you open the document's properties
- **THEN** the Sender picker SHALL offer exactly those two parties
- **AND** saving a sender SHALL show that party's name on the People tab under the documents they sent

### Requirement: REQ-ZAK-013 A document row shows its scan verdict

The Files tab SHALL declare a Scan column showing the verdict
`files_antivirus` recorded for the node (clean with time, infected, not
scanned) and the properties dialog SHALL show it beside the hash. An
absent scanner SHALL read as not scanned.

#### Scenario: A scanned file reads clean
@e2e exclude the scanner is a platform app not driven in e2e; covered by a unit test over a stubbed verdict reader

- **GIVEN** a file `files_antivirus` marked clean at 09:00
- **WHEN** the row is rendered
- **THEN** Scan SHALL read clean, 09:00

#### Scenario: No scanner, no claim
@e2e tests/e2e/scan-verdict.spec.ts

- **GIVEN** `files_antivirus` is not installed
- **WHEN** you open a document's properties
- **THEN** Scan SHALL read not scanned

### Requirement: REQ-ZAK-011 The case page MUST list the dossier in a Documents tab

You see the documents of the case without leaving it. The `case-panels`
tabs widget on `CaseDetail` SHALL carry a tab Documents that renders widget
`case-documents` over the `zaakinformatieobject` rows of the case
(`case = @objectId`), newest registration first, with the columns Title,
Type, Status, Direction, Date and Author read from the linked
`informatieobject`. The tab SHALL sit before Files. The tab SHALL take a
dropped file through the metadata dialog and write an `informatieobject` and
a `zaakinformatieobject` for the case. Each row SHALL offer a Versions action
that opens the version history panel. The tab SHALL show the empty state
"No documents yet" when the case has no rows. The Files tab SHALL stay for
loose files.

#### Scenario: Documents visible on the case
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** a case with two linked informatieobjecten of different types
- **WHEN** you open the case page and pick the Documents tab
- **THEN** the list SHALL show both rows with title, type, status, direction, date and author
- **AND** the tab SHALL be reachable by its id `case-documents`

#### Scenario: A case without documents says so
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** a case with no zaakinformatieobject rows
- **WHEN** you open the Documents tab
- **THEN** the list SHALL show the empty state and the upload button

#### Scenario: Drop a file onto the tab
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** an open case on the Documents tab
- **WHEN** you drop a PDF, pick a type and confirm the metadata dialog
- **THEN** a new row SHALL appear with the file's title and the chosen type
- **AND** the saved zaakinformatieobject SHALL reference the case you were on

#### Scenario: Versions on a row
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** a document with two file versions on the case
- **WHEN** you open Versions on its row
- **THEN** the panel SHALL list both versions with a download action
- **AND** restore SHALL be disabled when the document status is final

### Requirement: REQ-ZAK-012 An informatieobject MUST carry keywords you can filter on

You tag a document and find it again. `informatieobject` SHALL carry
`keywords`, an array of strings of at most 64 characters each, optional,
facetable, edited through a tags widget in the metadata dialog and the data
form. The English property name is fixed by decisions D13; the Dutch label
Trefwoorden lives in `nl.json` only. The Documents tab SHALL offer a keyword
filter that narrows the list to rows whose linked `informatieobject` carries
the chosen keyword.

#### Scenario: Tag a document on upload
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** an open case on the Documents tab
- **WHEN** you upload a file and add the keywords bezwaar and bouwtekening
- **THEN** the saved informatieobject SHALL carry both keywords
- **AND** the row SHALL show them as chips

#### Scenario: Filter the list on a keyword
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** a case with one document tagged bezwaar and one without keywords
- **WHEN** you pick the keyword filter bezwaar
- **THEN** the list SHALL show only the tagged document
- **AND** clearing the filter SHALL show both

#### Scenario: The keyword property is English
@e2e exclude covered by tests/Unit/Settings/DocumentsOfTheCaseSchemaTest.php::testTheKeywordPropertyIsEnglishEverywhereInTheFile (phpunit)

- **GIVEN** the imported `informatieobject` schema
- **WHEN** you read its properties
- **THEN** it SHALL carry `keywords` and SHALL NOT carry `trefwoorden`

### Requirement: REQ-ZAK-013 An informatieobject MUST carry a direction

You see whether a document came in, went out or stayed internal.
`informatieobject` SHALL carry `direction`, an enum of `incoming`,
`outgoing` and `internal`, optional, default `internal`, facetable, offered
in the metadata dialog beside the type. The Documents tab SHALL render it as
a column.

#### Scenario: Direction chosen on upload
@e2e exclude covered by tests/Unit/Service/CaseDocumentsServiceTest.php::testUploadStoresTheChosenDirection (phpunit)
@e2e tests/e2e/case-documents.spec.ts

- **GIVEN** an open case on the Documents tab
- **WHEN** you upload a file and pick the direction Incoming
- **THEN** the row SHALL show Incoming in the Direction column

#### Scenario: Direction defaults to internal
@e2e exclude covered by tests/Unit/Settings/DocumentsOfTheCaseSchemaTest.php::testDirectionIsAnEnumDefaultingToInternal (phpunit)

- **GIVEN** an informatieobject saved without a direction
- **WHEN** you read it back
- **THEN** its direction SHALL be `internal`

### Requirement: The case files list shows the document columns of the board (REQ-ZAK-COL-01)

The Files tab on a case SHALL offer, next to the name, the columns board DqCaseDocuments names: document type, direction (incoming or outgoing), sender or recipient, and the review verdict. Document type, direction and sender or recipient SHALL sit in the Columns chooser: on by default on a case type that reviews its documents (board DqCaseDocuments draws Document, Type, Richting, Auteur, Beoordeling there, with scan result and visibility off), off until the handler turns them on elsewhere. The review verdict SHALL show only on a case type that reviews its documents. Values that are not on the file node SHALL come from the case's dossier listing, fetched once per folder, and an empty value SHALL show an empty cell.

#### Scenario: A received letter shows its sender and type

- **GIVEN** a case with a scanned letter whose listing says type "Aanvraag", direction incoming, sender "J. de Vries"
- **WHEN** the handler opens the Files tab and turns on Document type, Direction and Sender or recipient in the Columns chooser
- **THEN** the row SHALL show "Aanvraag", "Inkomend" and "J. de Vries" in their columns
- @e2e tests/e2e/case-files-columns.spec.ts

#### Scenario: One listing request per folder

- **GIVEN** a case folder with 40 files
- **WHEN** the Files tab renders
- **THEN** dossiq SHALL fetch the dossier listing for those files in one request

### Requirement: The Viewer loads with an object's page, not with every page

A dossiq page SHALL NOT dispatch the Viewer's load event. The bare files-surfaces page SHALL dispatch it beside the Files app's additional-scripts event, and the bundle SHALL fetch that page when a files browser mounts on an object's page (nextcloud-vue's CnFilesBrowser emits `cn:files:surfaces-needed`; the bundle answers with `cn:files:surfaces-loaded` once the scripts ran), not on every object page it opens. A file opened before the Viewer has loaded SHALL open through the library's fallback (in-page preview, a new tab or the Files app).

#### Scenario: A list page carries no viewer scripts
@e2e exclude covered by tests/Unit/Controller/DashboardControllerFilesSurfacesTest.php::testThePageDispatchesNoLoadEvent and ::testThePageHasNoEventsAndTheFilesPageTheAdditionalScriptsAndTheViewer (phpunit)
- **GIVEN** the Cases list
- **WHEN** it loads
- **THEN** the page SHALL NOT carry the viewer, text viewer or PDF viewer scripts

#### Scenario: A case page loads the files surfaces when its Files tab opens
@e2e exclude a network-timing rule; covered by tests/vitest/filesSurfaces.spec.js ('loads nothing until a files browser asks', 'loads when a files browser asks, then tells the browsers', 'fetches the bare page once however often it is asked') (vitest)
- **GIVEN** a case's page whose files sit in its Files tab
- **WHEN** the page loads
- **THEN** the bundle SHALL NOT fetch the files surfaces
- **AND** when the handler opens the Files tab, it SHALL fetch them once

#### Scenario: A case page gets the Viewer
- **GIVEN** a case's page with a files tab
- **WHEN** the bundle has fetched the files surfaces
- **THEN** the Viewer's scripts SHALL be on the page and a PDF SHALL open in the Viewer

