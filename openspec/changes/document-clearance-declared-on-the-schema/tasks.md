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
- [ ] 2.2 Live: a tenant with `juristen:geheim` keeps reading a `geheim` document after an upgrade, through both
      dossiq and OpenRegister's object API.

## 3. The reads (handover 6.1, second half; after case-access-declared-not-guarded)

- [ ] 3.1 Inventory every path that calls `assertCanRead()`, `canRead()` or `filterDossierForUser()` and whether
      it reads as the caller or as the system.
- [ ] 3.2 Move each to a caller read and drop the guard call; a page of twenty stays twenty (live).
- [ ] 3.3 Replace `isClassificationAllowed()` with OpenRegister's floor, keeping dossiq's 422 wording.
- [ ] 3.4 Delete `InformatieobjectAccessGuard`, its interface, its binding and its tests;
      `ClassificationSchemes` reads the levels from the schema.
