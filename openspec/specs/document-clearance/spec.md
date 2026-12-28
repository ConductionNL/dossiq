---
status: done
status-note: Synced 2026-12-05 from the archived change document-clearance-declared-on-the-schema.
---
# document-clearance Specification

## Purpose

Who may read a case document is declared on the informatieobject schema as an OpenRegister classification rule; dossiq keeps no clearance guard of its own.

## Requirements

### Requirement: A document's clearance rule is declared on its schema (REQ-DCL-001)

The `informatieobject` schema SHALL declare `x-openregister-classification` with `property:
vertrouwelijkheidaanduiding`, the eight ZGW levels from `openbaar` to `zeer_geheim`, the tenant's group clearances
and default (from `dossier_clearance_group_map` and `dossier_default_clearance`, default `intern`), a `public`
ceiling at `vertrouwelijk` and a floor read from the document type. The tenant's clearances SHALL survive an upgrade.

#### Scenario: a cleared lawyer still reads a secret document after an upgrade
@e2e exclude covered in part by tests/Unit/Service/CaseDocuments/DocumentClearanceProjectorTest.php::testTheTenantsClearanceIsWrittenOnceBesideTheOtherKeys (phpunit): the tenant's juristen to geheim mapping is written into the informatieobject schema's clearance block on every reapply, once and beside the other keys; listing the documents through dossiq and through OpenRegister's object API after an upgrade is not run here

- **GIVEN** a tenant mapping `juristen` to `geheim` and a document labelled `geheim`
- **WHEN** dossiq is upgraded and a member of `juristen` opens the case's documents
- **THEN** the document is listed, through dossiq and through OpenRegister's object API

#### Scenario: a page of documents is not silently short
@e2e exclude covered in part by tests/Unit/Service/CaseDocuments/DossierRecordsTest.php::testTwelveHiddenDocumentsLeaveTwentyEightNotAPageOfTwenty (phpunit): forty joins of which twelve resolve to no readable document list twenty-eight in one read, and the read fails when its limit drops to twenty; the dossier is not paged, so there is no page size of twenty to ask for, and which twelve OpenRegister hides by clearance is its own filter, not run here

- **GIVEN** a case with forty documents of which twelve rank above the caller's clearance
- **WHEN** the caller lists the dossier with a page size of twenty
- **THEN** the page holds twenty documents and the total is twenty-eight

#### Scenario: a classified document cannot be shared publicly
@e2e exclude covered in part by tests/Unit/Settings/DocumentClearanceDeclarationTest.php::testTheBlockSaysWhatTheGuardDoes (phpunit): the schema's clearance block declares no public share from vertrouwelijk; the refusal of an actual share link is OpenRegister's enforcement and is not run here

- **GIVEN** a document labelled `vertrouwelijk`
- **WHEN** someone opens a public share link to it
- **THEN** the link is refused
