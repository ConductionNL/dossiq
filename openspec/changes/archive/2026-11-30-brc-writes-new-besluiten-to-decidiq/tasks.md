# Tasks: brc-writes-new-besluiten-to-decidiq

## 1. Write new besluiten to decidiq

- [x] 1.1 `BrcController::create('besluiten')` writes to decidiq's `decision` schema through `ContractDecisionDelegationService` when decidiq is present, also with a local `decision_schema` configured; the brc-006 case sync runs on the new record
  - Spec ref: specs/zgw-brc/spec.md, REQ-BRC-022
  - Test: unit test with a configured local schema asserts the write lands on decidiq's schema, and one without decidiq asserts the local write
  - Built: `ZgwService::storeCreated()` hands a new besluit to `lib/Service/Zgw/DecidiqDecisionStore.php` when decidiq carries its `decision` schema (`SettingsService::decidiqDecisionSchemaId()`). The store raises it through `ContractDecisionDelegationService::raiseRecordedDecision()` as decision type `zgw-besluit` with the ZTC besluittype and the other BRC fields in the `record` block (decision 29 Nov 2026, option (a); decidiq side decidiq#2558), reads the decision back and answers it as a besluit, so the outbound mapping and the brc-006 case sync in `BrcController` run unchanged. `BesluitMigrationService` writes the same shape (`zgw-besluit`, `besluittype`, `decided`). Tests: `tests/Unit/Service/ZgwServiceDecisionToDecidiqTest.php`, `tests/Unit/Service/Zgw/DecidiqDecisionStoreTest.php`, `BesluitMigrationServiceTest::testAMigratedBesluitIsATakenZgwBesluit`.
- [x] 1.2 A refused or unanswered delegation answers the ZGW client with an error and writes nothing locally (fail closed, REQ-PDCD-002)
  - Built: `ZgwService::storeInDecidiq()` answers 503 and saves nothing locally; `ZgwServiceDecisionToDecidiqTest::testARefusedDelegationAnswers503AndWritesNothing`, `DecidiqDecisionStoreTest::testARefusedDelegationFailsClosed`.

## 2. Read both stores

- [x] 2.1 show/update/patch/destroy/audit trail look a UUID up in decidiq's register first, then in the local schema
  - Spec ref: specs/zgw-brc/spec.md, REQ-BRC-023
  - `lib/Service/Zgw/DecidiqBesluitRecords.php` finds a ZGW besluit (decisionType `zgw-besluit`) in decidiq's schema and answers it in the BRC's names; `ZgwService::findShown()` and `readExisting()` ask it first. An update or patch of a besluit decidiq holds is written over that decision (its type, lifecycle, provenance and subject block kept), never locally; destroy deletes by UUID in either store. The audit trail needs no change: OpenRegister's logs are read by the object UUID, whichever schema holds it. Without decidiq, for other resources, or when the mapping already points at decidiq's schema (REQ-BRC-020, one store) every route reads the mapped schema alone.
- [x] 2.2 index merges both stores, decidiq first; a migrated besluit (`externalReference` `dossiq:<uuid>`) is listed once
  - `DecidiqBesluitRecords::pageOverBothStores()`: decidiq's rows fill the window first, the local schema the rest (offset shifted by decidiq's total); local rows whose UUID a decidiq `externalReference` names are excluded with `@self.uuid notIn`; the total is the sum.
- [x] 2.3 Unit tests for each route with a record in only one of the two stores
  - `tests/Unit/Service/ZgwServiceBesluitBothStoresTest.php` (show, update, patch, destroy, index, no decidiq, other resource), `tests/Unit/Service/Zgw/DecidiqBesluitRecordsTest.php` (projection, correction keeps decidiq's fields, window paging, migrated dedup).

## 3. Verification

- [x] 3.1 Newman: the ZGW BRC collection still passes with a configured local schema and decidiq installed (written, runs in nightly when no live instance)
  - Live 30 Nov 2026 (own Nextcloud 34 on MariaDB, OpenRegister main, decidiq/integriq/dossiq development, local besluiten mapping + decidiq's `decision` schema present; the new besluiten land in decidiq as `zgw-besluit` decisions): the run found three routes that still read the local schema alone, so a besluit written to decidiq answered 404 or slipped past a rule. Fixed: the besluit DELETE and the audit trail list find it through `DecidiqBesluitRecords::mappingFor()` (`BrcController`), brc-002 counts an identificatie decidiq already holds (`ZgwBrcRulesService`), and `zaken/{uuid}/besluiten` lists decidiq's besluiten of the zaak first (`ZrcCaseDecisions`, brc-006). After the fix: ZGW OAS `setUp`+`BRC` 33 requests, 12 assertions, 0 failed (2 failed before: audit trail 404, delete 404); ZGW business rules `brc` 72 requests, 35 assertions, 6 failed, the same six as with decidiq disabled (brc-005a x3, brc-007a, brc-008a, brc-009b: pre-existing, not decidiq's), so decidiq adds no red. Tests: `DecidiqBesluitRecordsTest` (mappingFor, readsBeside), `ZgwBrcUniquenessLookupTest` (decidiq's identificatie is taken), `ZrcCaseDecisionsTest` (decidiq first).
