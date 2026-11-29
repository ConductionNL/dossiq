# Tasks: brc-writes-new-besluiten-to-decidiq

## 1. Write new besluiten to decidiq

- [x] 1.1 `BrcController::create('besluiten')` writes to decidiq's `decision` schema through `ContractDecisionDelegationService` when decidiq is present, also with a local `decision_schema` configured; the brc-006 case sync runs on the new record
  - Spec ref: specs/zgw-brc/spec.md, REQ-BRC-022
  - Test: unit test with a configured local schema asserts the write lands on decidiq's schema, and one without decidiq asserts the local write
  - Built: `ZgwService::storeCreated()` hands a new besluit to `lib/Service/Zgw/DecidiqDecisionStore.php` when decidiq carries its `decision` schema (`SettingsService::decidiqDecisionSchemaId()`). The store raises it through `ContractDecisionDelegationService::raiseRecordedDecision()` as decision type `zgw-besluit` with the ZTC besluittype and the other BRC fields in the `record` block (decision 29 Nov 2026, option (a); decidiq side decidiq#2558), reads the decision back and answers it as a besluit, so the outbound mapping and the brc-006 case sync in `BrcController` run unchanged. `BesluitMigrationService` writes the same shape (`zgw-besluit`, `besluittype`, `decided`). Tests: `tests/Unit/Service/ZgwServiceDecisionToDecidiqTest.php`, `tests/Unit/Service/Zgw/DecidiqDecisionStoreTest.php`, `BesluitMigrationServiceTest::testAMigratedBesluitIsATakenZgwBesluit`.
- [x] 1.2 A refused or unanswered delegation answers the ZGW client with an error and writes nothing locally (fail closed, REQ-PDCD-002)
  - Built: `ZgwService::storeInDecidiq()` answers 503 and saves nothing locally; `ZgwServiceDecisionToDecidiqTest::testARefusedDelegationAnswers503AndWritesNothing`, `DecidiqDecisionStoreTest::testARefusedDelegationFailsClosed`.

## 2. Read both stores

- [ ] 2.1 show/update/patch/destroy/audit trail look a UUID up in decidiq's register first, then in the local schema
  - Spec ref: specs/zgw-brc/spec.md, REQ-BRC-023
- [ ] 2.2 index merges both stores, decidiq first; a migrated besluit (`externalReference` `dossiq:<uuid>`) is listed once
- [ ] 2.3 Unit tests for each route with a record in only one of the two stores

## 3. Verification

- [ ] 3.1 Newman: the ZGW BRC collection still passes with a configured local schema and decidiq installed (written, runs in nightly when no live instance)
