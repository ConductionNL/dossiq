# Tasks: document-clearance-declared-on-the-schema

## 0. Open

- [x] 0.1 OpenRegister lane: does a re-import of a schema keep its `x-openregister-classification.clearances` and
      `default` set after the first import? The answer decides whether 2.1 runs on every upgrade or once.
      > queued 2026-12-05 by helper-dossiq-1 (NOTE in COORDINATOR-QUEUE.md).
      > Answered from OpenRegister main (lane thematiq, 5 Dec): the shipped-baseline guard
      > (`ShippedSchemaBaseline` / `GuardedAnnotations`) merges `configuration` annotations path by path against
      > the recorded baseline, so a `clearances` list the app never ships and a `default` it does not change stay
      > local. It only holds where the guard is wired and a baseline exists, so 2.1 runs on every upgrade anyway:
      > it is idempotent (`unchanged` when the block already holds the settings).

## 1. Declaration (handover 6.1, first half)

- [x] 1.1 Declare `x-openregister-classification` on `informatieobject` (levels, `property`, `default: intern`,
      ceiling `{scope: public, atOrAbove: vertrouwelijk}`, floor from `informatieobjecttype`), version moved and
      digest recorded. Check the floor's `sourceRelation` against OpenRegister's `ClassificationDeclarationValidator`.
      > `lib/Settings/register.d/99-document-clearance.json`, informatieobject 1.8.0, digest recorded.
- [x] 1.2 Unit test over the merged register: the block validates by OpenRegister's rules and its levels equal the
      property's enum.
      > `tests/Unit/Settings/DocumentClearanceDeclarationTest.php`.

## 2. The tenant's map (handover 6.2)

- [x] 2.1 Repair step: write `dossier_clearance_group_map` and `dossier_default_clearance` into the block after the
      register import; a settings save does the same.
      > `Repair/WriteDocumentClearanceIntoSchema` (after InitializeSettings, upgrade and install) and
      > `SettingsService::updateSettings` through `CaseDocuments/DocumentClearanceSync`; a mapping below the default
      > is left out so the answer equals the guard's. Tests: `DocumentClearanceSyncTest`.
- [ ] 2.2 Live: a tenant with `juristen:geheim` keeps reading a `geheim` document after an upgrade, through both
      dossiq and OpenRegister's object API.
      > Open: a live upgrade on Nextcloud 34 + OpenRegister main, together with 3.2's live check.

## 3. The reads (handover 6.1, second half; after case-access-declared-not-guarded)

> Blocked on `case-access-declared-not-guarded` (lane dossiq-2), which moves the case reads to caller reads first.

- [ ] 3.1 Inventory every path that calls `assertCanRead()`, `canRead()` or `filterDossierForUser()` and whether
      it reads as the caller or as the system.
- [ ] 3.2 Move each to a caller read and drop the guard call; a page of twenty stays twenty (live).
- [ ] 3.3 Replace `isClassificationAllowed()` with OpenRegister's floor, keeping dossiq's 422 wording.
- [ ] 3.4 Delete `InformatieobjectAccessGuard`, its interface, its binding and its tests;
      `ClassificationSchemes` reads the levels from the schema.
