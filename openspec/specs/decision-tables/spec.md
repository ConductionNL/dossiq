# decision-tables Specification

## Purpose
Dossiq keeps its decision tables in OpenRegister's decision-tables register and evaluates them there. The upgrade moves the tables it stored before, a translated decision step names its table, and the LHS recommendation and the simple LHS lookup read the stored table.

## Requirements

### Requirement: Dossiq's tables live in OpenRegister's decision-tables register (REQ-DTO-001)

The system SHALL store and read its decision tables in OpenRegister's `decision-tables` register under the key `dossiq.<key>` (lower case, OpenRegister's key pattern) with owner `dossiq`, and SHALL evaluate them through OpenRegister's `DecisionTableStore`. Without the store the system SHALL answer "no table", never an empty decision.

@e2e exclude unit only: no screen; StoredDecisionTablesTest validates every written row against OpenRegister's schema

#### Scenario: A free-text key
@e2e exclude covered by tests/Unit/Service/Dmn/StoredDecisionTablesTest.php::testKeysFollowOpenRegistersPattern ('LHS Matrix 2' becomes dossiq.lhs-matrix-2) and ::testASaveCreatesThenReplacesByKey (the stored row carries the key and the owner dossiq) (phpunit)

- GIVEN a dossiq table with key `LHS Matrix 2`
- WHEN it is stored
- THEN OpenRegister holds it as `dossiq.lhs-matrix-2`, owned by dossiq

### Requirement: The upgrade moves the stored tables (REQ-DTO-002)

On upgrade the system SHALL copy every enabled table from its own `decisionTable` schema into the register, SHALL keep a table already stored under its key, SHALL leave a disabled table in dossiq, and SHALL NOT delete the old rows. When the register cannot be read it SHALL move nothing and warn.

@e2e exclude repair step; MoveDecisionTablesToOpenRegisterTest

#### Scenario: Two runs
@e2e exclude covered by tests/Unit/Repair/MoveDecisionTablesToOpenRegisterTest.php::testASecondRunMovesNothing and tests/Unit/Repair/MoveDecisionTablesToOpenRegisterTest.php::testTablesMoveOnceAndDisabledOnesStay (phpunit)

- GIVEN an enabled table `toets` and a disabled table `uit`
- WHEN the upgrade runs twice
- THEN `dossiq.toets` is stored once and `uit` stays in dossiq

### Requirement: A translated decision step names its table (REQ-DTO-003)

A retired `dossiq.evaluateDecision` step SHALL translate to an `openregister.decision-table` step with `tableRef` set to the table's stored key, and SHALL be refused when the table is not in the register.


#### Scenario: Decision step
@e2e exclude covered by tests/Unit/Service/Flow/RetiredNodeTranslatorTest.php::testADecisionNamesItsStoredTableAndWritesItsOutputs (tableRef dossiq.toets, no inline table) (phpunit)

- GIVEN a retired step naming `toets`
- WHEN it is translated
- THEN the step carries `tableRef: dossiq.toets` and no inline table

### Requirement: The LHS recommendation evaluates the stored table (REQ-DTO-004)

The LHS recommendation SHALL evaluate `dossiq.lhs-matrix-<version>` through the store and the simple LHS lookup SHALL evaluate `dossiq.lhs-intervention` first, each falling back as before when the store or the table is absent.


#### Scenario: Version 3
@e2e exclude covered by tests/Unit/Service/Enforcement/LhsDecisionTableLookupTest.php::testTheStoredTableAnswers and ::testAnotherVersionsTableIsNotUsed (the table named dossiq.lhs-matrix-3 answers matrix version 3, another version's does not) (phpunit)

- GIVEN `dossiq.lhs-matrix-3` is stored
- WHEN a recommendation for matrix version 3 is asked
- THEN the intervention comes from that table

### Requirement: The simple LHS lookup answers the shipped grid (REQ-DTO-005)

The simple LHS lookup SHALL answer the intervention of the shipped grid cell for each of the 16 positions from every source it reads: the stored table `dossiq.lhs-intervention`, the grid cells in the register, and its embedded table. Without a stored table row it SHALL answer the grid cells as before. A shipped table row SHALL carry the same intervention and explanation as the grid cell on every position.


#### Scenario: No table row
@e2e exclude covered by tests/Unit/Service/LhsLookupAnswersTheGridTest.php::testWithoutATableRowTheCellsAnswer (phpunit)

- GIVEN the register holds the 16 grid cells and no `dossiq.lhs-intervention` row
- WHEN the lookup is asked for B and 2
- THEN it answers the cell's intervention and explanation

#### Scenario: The shipped table row
@e2e exclude covered by tests/Unit/Service/LhsLookupAnswersTheGridTest.php::testEveryShippedTableRowAnswersTheGrid (phpunit)

- GIVEN the `lhs-intervention` package's row is stored
- WHEN the lookup is asked for each of the 16 positions
- THEN every answer equals the grid cell on that position
