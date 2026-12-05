# Tasks: document-clearance-declared-on-the-schema

## 0. Open

- [x] 0.1 OpenRegister lane: does a re-import of a schema keep its `x-openregister-classification.clearances` and
      `default` set after the first import? The answer decides whether 2.1 runs on every upgrade or once.
      > queued 2026-12-05 by helper-dossiq-1 (NOTE in COORDINATOR-QUEUE.md).
      > Answered from OpenRegister main by lane thematiq (5 Dec, closed #8233): the shipped-baseline guard
      > (`ShippedSchemaBaseline` / `GuardedAnnotations`) merges `configuration` annotations path by path against the
      > recorded baseline, so a `clearances` list the app never ships and a `default` it does not change stay local.
      > That holds only where the guard is wired and a baseline exists, so 2.1 runs on every upgrade anyway
      > (`DocumentClearanceProjector` is idempotent and records what it writes in the baseline).

## 1. Declaration (handover 6.1, first half)

- [x] 1.1 Declare `x-openregister-classification` on `informatieobject` (levels, `property`, `default: intern`,
      ceiling `{scope: public, atOrAbove: vertrouwelijk}`, floor from `informatieobjecttype`), version moved and
      digest recorded. Check the floor's `sourceRelation` against OpenRegister's `ClassificationDeclarationValidator`.
      > `lib/Settings/register.d/99-document-clearance.json`, informatieobject 1.7.0 -> 1.8.0, digest in
      > `tests/schemas/schema-version-digests.json`; also `administratorClearance: top` (the guard's rule) and
      > `clearances: []`. The validator checks a `sourceRelation` floor only for the reference on this schema
      > (`informatieobjecttype` is a property of it); the property sits on `informatieobjecttype`, whose
      > `vertrouwelijkheidaanduiding` has the same eight levels (openregister main ed2e4cdf).
- [x] 1.2 Unit test over the merged register: the block validates by OpenRegister's rules and its levels equal the
      property's enum.
      > `tests/Unit/Settings/DocumentClearanceDeclarationTest.php` (asks OpenRegister's validator itself when it
      > sits beside the app).

## 2. The tenant's map (handover 6.2)

- [x] 2.1 Repair step: write `dossier_clearance_group_map` and `dossier_default_clearance` into the block after the
      register import; a settings save does the same.
      > `DocumentClearanceProjector` (lib/Service/CaseDocuments): the shipped block plus the tenant's map and default,
      > written onto the live schema and recorded in its shipped baseline (`ShippedAnnotationBaseline`, shared with
      > `CaseTeamOnlyClassification`). It runs after EVERY import (`InitializeSettings`), so it is right whichever
      > way 0.1 is answered, and on every save of either key (`SettingsService::updateSettings`). Built in the same
      > PR as 1.1 (design D-2). Tests: `DocumentClearanceProjectorTest`, `ClearanceGroupMapTest`,
      > `ShippedAnnotationBaselineTest`, `SettingsServiceClearanceSaveTest`, `InitializeSettingsStepTest`.
- [x] 2.2 Live: a tenant with `juristen:geheim` keeps reading a `geheim` document after an upgrade, through both
      dossiq and OpenRegister's object API.
      > 5 Dec 2026 (helper-dossiq-4), live (NC 34.0.6 + PostgreSQL 16, OpenRegister main 1204c24a, dossiq development e01495d8 + this branch; tenant map `juristen:geheim` set through dossiq's settings save; users `jur` (dossiq-medewerkers, juristen) and `plain` (dossiq-medewerkers)). After `occ maintenance:repair` (which re-imports the register through
      > InitializeSettings, as an upgrade does) the block still carries `[{group: juristen, level: geheim}]`, default
      > `intern`; `jur` reads the `geheim` document through OpenRegister's object API (200) and through dossiq's
      > `InformatieobjectReader::loadReadable()` (the document); `plain` gets 404 from both.

## 3. The reads (handover 6.1, second half; after case-access-declared-not-guarded)

- [x] 3.1 Inventory every path that calls `assertCanRead()`, `canRead()` or `filterDossierForUser()` and whether
      it reads as the caller or as the system.
      > Every one reads as the caller. `assertCanRead()`: `InformatieobjectReader::loadReadable()` (and `guardReadable()`
      > on it), after `DossierRecords::find()`, a caller `find`; behind it: the document download, the ZGW
      > `enkelvoudiginformatieobjecten/{uuid}/download`, the access-exception controller, link/unlink/write/transition
      > guards and approval markers (`CaseDocumentsController`), linked documents, bulk metadata and bulk transition
      > (`BulkDocumentActions`), document copy (`DocumentCopier`). `filterDossierForUser()`: the dossier list
      > (`CaseDocumentsController::visibleDossier()`), completeness (`CaseCompleteness`) and the case ZIP
      > (`ZipManifestBuilder::filterByClearance()`), all over `CaseDocumentsService::getDossierForCase()`, which is
      > `DossierRecords::documentsOf()`: a caller search of the joins and one caller `_ids` search of the documents.
      > `canRead()` had no caller besides `assertCanRead()`. The guard's access-exception half
      > (`DocumentAccessExceptionRule::admits()`) is declared too: `RestrictedDocumentReaders` keeps `restricted`,
      > `accessUsers` (the exception's people plus each case's handler) and `accessGroups` on the record, and the
      > schema's read rule matches them, so on a caller read the guard only ever repeated OpenRegister's answer.
- [x] 3.2 Move each to a caller read and drop the guard call; a page of twenty stays twenty (live).
      > The reads were already the caller's (3.1); the guard calls are gone. `loadReadable()`/`guardReadable()` take
      > no user: a document OpenRegister hides is not found, 404 (was 403 "Insufficient clearance"; a 404 does not tell
      > the caller the document exists). `filterForUser()` and `ZipManifestBuilder::filterByClearance()` are deleted;
      > the ZIP result no longer carries `excluded`. The user parameters this left unused are gone from
      > `BulkDocumentActions`, `DocumentWriteGate::updateAll()`, `DossierZipExporter::buildZipData()`,
      > `ZipManifestBuilder::buildZip()` and `CaseCompleteness::forCase()`. DECISION (lane): completeness keeps its
      > rule that a document the reader may not read still counts as present without its name. Since 1.1 the
      > caller's dossier read already hid such a document, so it counted as missing; presence now comes from
      > `CaseDocumentsService::presentDocumentsOfCase()` (the joins and documents read with
      > `['_rbac' => false, '_multitenancy' => false]`, for a caller `CaseCompletenessController` already let read the
      > case) and the names from the caller's dossier. The guard keeps only `ordinalOf()` and
      > `isClassificationAllowed()` (3.3); `NoSecondPermissionEvaluatorTest` drops its `canRead` allowance.
      > Live (NC 34.0.6 + PostgreSQL 16, OpenRegister main 1204c24a, dossiq development e01495d8 + this branch; tenant map `juristen:geheim` set through dossiq's settings save; users `jur` (dossiq-medewerkers, juristen) and `plain` (dossiq-medewerkers)): the dossier read of a case with an `intern` and a `geheim` document answers `plain` [intern] and
      > `jur` and admin [geheim, intern], the presence read [geheim, intern] for all three; the single read answers
      > `plain` 404 on `geheim`, `jur` the document. Paging, on OpenRegister's object API over 40 documents of which 12
      > `geheim`, `_limit=20`: `plain` a full page of 20 with total 28 and no `geheim` row, `jur` 20 of 40 (dossiq's own
      > dossier endpoint is not paged: one `_ids` search, filtered in the query). Unit suite 20809 tests, 0 failures
      > (development in the same setup: 6 errors in `CaseTypeRightsRowsListenerTest`, not this change); phpcs, phpmd
      > and phpstan clean on the changed files, psalm 22 `MissingOverrideAttribute` against development's 23.
- [x] 3.3 Replace `isClassificationAllowed()` with OpenRegister's floor, keeping dossiq's 422 wording.
      > Done (integriq-2 overflow, 5 Dec): OpenRegister main now answers the floor before a write:
      > `ObjectService::validateObject()` runs `ClassificationFloorCheck` (rule `classification-floor`), the same guard
      > the save uses. `DossierRecords::uploadClassification()` asks it with `{vertrouwelijkheidaanduiding,
      > informatieobjecttype}` and refuses only on that rule, with dossiq's wording; it runs before
      > `UploadedDocumentWriter` stores the file. Without a validate call (older OpenRegister) nothing is refused
      > before the write and the save still refuses. `CaseDocumentsService` and `DossierRecords` no longer take the
      > guard. Tests: DossierRecordsTest (floor asked with the level and type, only the floor verdict refuses, no
      > validate call refuses nothing), CaseDocumentsServiceTest (refused upload saves nothing).
      > Live (NC 34.0.6, PostgreSQL 16.16, OpenRegister main 2.2.0-dev.71): `validateObject` on `informatieobject`
      > for a type at `vertrouwelijk` answers `classification-floor` for `intern` and nothing for `vertrouwelijk` and
      > `geheim`; `CaseDocumentsService::uploadDocument()` with `intern` throws "Classification may not be less
      > restrictive than the document type default" and leaves 0 informatieobjects; `geheim` and the default pass.
- [x] 3.4 Delete `InformatieobjectAccessGuard`, its interface, its binding and its tests;
      `ClassificationSchemes` reads the levels from the schema.
      > Done (dossiq-3 overflow, 5 Dec, on top of 3.3 from dossiq#8337; the 3.4 code is the app lane thematiq's from
      > dossiq#8290, which also carried a second 3.3). `InformatieobjectAccessGuard`, `InformatieobjectAccessGuardInterface`
      > and `InformatieobjectAccessGuardTest` are deleted (no binding was left). The level order comes from
      > `DeclaredClassificationLevels`, which reads `levels` from the informatieobject schema's
      > `x-openregister-classification` block (register.d/99-document-clearance.json); `ClassificationSchemes::shipped()`,
      > `ClearanceGroupMap::parse()`, `DocumentClearanceProjector`, `DossierRecords::defaultClassification()` and the
      > ZGW scope check in `ZgwAuthMiddleware` read it. `DocumentAccessExceptionRule::admits()` and its group walk are
      > deleted with the `IGroupManager` it needed; `handlesACaseOf()` stays (`FileRestrictionAdmitListener` asks it).
      > Verified: CaseDocuments (361), CaseDocumentsService (24), Middleware (89), Intake classification, Settings
      > clearance and DocumentAccessExceptionController tests green; phpcs, phpmd, phpstan clean on the changed files.
