## MODIFIED Requirements

### Requirement: every path that returns the document or its file honours the exception

The exception MUST be applied before the document is returned, on every path: the case's document listing (rows,
groups and counts), document detail, download by file and by ZGW uuid, the case ZIP, linked documents, bulk actions,
approval markers and the resident portal. The document's file MUST also be restricted in OpenRegister to the same
users and groups, with the case's handler admitted, so OpenRegister's folder listing, download, preview, ZIP and file
search leave it out for everyone else.

#### Scenario: the case listing leaves the document out
- WHEN Anna lists the case's documents
- THEN "Offerte verlichting.pdf" is not in the rows, and the group counts and total do not count it

#### Scenario: detail and download answer 404
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentAccessExceptionPathsTest.php::testDetailAndDownloadAnswer404ForAReaderWhoIsNotListed (phpunit)
- WHEN Anna asks for the document, or downloads its file by file id or ZGW uuid
- THEN the answer is 404, as for a document that does not exist, so the answer does not reveal that it exists, and no bytes are sent

#### Scenario: the case ZIP leaves it out
- WHEN Anna downloads the case's documents as a ZIP
- THEN the document is not in the archive or its manifest

#### Scenario: the resident portal never shows it
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentAccessExceptionPathsTest.php::testTheResidentPortalNeverShowsIt (phpunit)
- WHEN the portal asks for the case's published documents
- THEN a document with an exception is not among them, even when final and outgoing

#### Scenario: the file is restricted in OpenRegister
@e2e exclude covered by tests/Unit/Controller/DocumentAccessExceptionControllerTest.php::testSettingRestrictsTheFileFirstAndRecordsWhoWhenAndWhy and tests/Unit/Controller/DocumentAccessExceptionControllerTest.php::testWithoutAnOpenRegisterThatRestrictsFilesNothingIsStored (phpunit)
- WHEN the exception is set
- THEN the document's file is restricted in OpenRegister to the same users and groups with the same reason
- AND when OpenRegister cannot restrict files, setting the exception is refused with 503 and nothing is stored

#### Scenario: OpenRegister asks dossiq about the handler
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentAccessExceptionRuleTest.php::testOpenRegisterIsToldToAdmitTheHandlerAndNobodyElse (phpunit)
- WHEN OpenRegister asks whether the case's handler may read the restricted file
- THEN dossiq admits them, and nobody else who is not listed
