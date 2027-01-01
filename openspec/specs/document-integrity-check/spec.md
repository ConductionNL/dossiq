# document-integrity-check Specification

## Purpose
What dossiq does for document integrity check. The requirements were first written by the change `document-integrity-check` (archived 2026-10-30 under `openspec/changes/archive/2026-10-30-document-integrity-check/`) and cover: stored checksums are checked again and the check is recorded; the checksum card says when and how the file was last checked.

## Requirements

### Requirement: stored checksums are checked again and the check is recorded

A daily job MUST hash each stored document's file again, a batch per run, compare it with the stored `integrity.value`, and record `integrity.status` (unchanged, changed, missing, unchecked) and `integrity.checkedAt` on the document. It MUST NOT rewrite the stored hash or its date.

#### Scenario: a file changed after it was stored
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentIntegrityVerifierTest.php::testRecordsTheOutcomeAndTimeOfEachCheck (phpunit)
- GIVEN a document whose file no longer hashes to its stored value
- WHEN the check runs
- THEN the document reads status `changed` with the time of the check, and the stored hash is the original

### Requirement: the checksum card says when and how the file was last checked

The file's checksum card MUST show the time of the last check and its outcome in words, the outcome in the error tone when the file changed or is gone.

#### Scenario: DqManageDocuments
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentIntegrityVerifierTest.php::testRecordsTheOutcomeAndTimeOfEachCheck (phpunit) and tests/vitest/integrityStatusFormatter.spec.js::names each outcome and leaves an unknown one as it is (vitest)
- GIVEN a document checked this morning at 06:00 and unchanged
- THEN the card reads "Laatst gecontroleerd: vandaag, 06.00" and "Ongewijzigd"

### Requirement: a document without a stored checksum gets one on its first check

When the daily check meets a document that has a file but no stored `integrity.value`, it MUST hash the file and store that checksum with the time it was taken as `integrity.date`, status unchanged and `integrity.checkedAt`. A document without a file, or whose file is too large to hash, MUST stay without a checksum.

#### Scenario: an example set document
@e2e exclude covered by tests/Unit/Service/CaseDocuments/DocumentIntegrityVerifierTest.php::testADocumentWithoutAHashGetsOneOnItsFirstCheck (phpunit); the card reading the stored checksum is the Controlegetal card of the document page
- GIVEN "Offerte herplant essen.pdf" was written by the example set and has no checksum
- WHEN the daily check runs
- THEN the document carries its SHA-256 checksum, dated that check, with outcome unchanged
- AND the Controlegetal card shows it
