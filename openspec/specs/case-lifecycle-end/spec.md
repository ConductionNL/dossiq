# case-lifecycle-end Specification

## Purpose
OpenRegister knows when a case has ended, read from the status row, so its archival process can start there.

## Requirements

### Requirement: A case ends where its status row says so (REQ-CLE-001)

The `case` schema's `x-openregister-lifecycle` SHALL declare `final` in the reference form
`{ from: statusType, field: isFinal }`, so OpenRegister treats a case as ended when its status row's `isFinal` is true
and runs its archival nomination at that moment (openregister archiving-as-a-process-with-sign-off REQ-APS-007).
The case SHALL NOT declare `x-openregister-archival`, because that annotation also arms OpenRegister's retention
sweep, which deletes rows whose term has run out, while a case leaves only through a signed-off destruction list.

#### Scenario: closing a case reaches OpenRegister as an end
@e2e exclude a declaration read; covered by tests/Unit/Settings/CaseLifecycleFinalDeclarationTest.php::testFinalIsTheStatusRowsIsFinal (phpunit)

- **GIVEN** a case type whose status Afgehandeld has `isFinal` true
- **WHEN** a handler moves a case to Afgehandeld
- **THEN** OpenRegister reads the case as having reached a terminal state and nominates it

#### Scenario: no case is swept away
@e2e exclude covered by tests/Unit/Settings/CaseLifecycleFinalDeclarationTest.php::testTheCaseArmsNoRetentionSweep (phpunit)

- **GIVEN** a closed case whose retention period has run out
- **WHEN** OpenRegister's retention sweep runs
- **THEN** the case is not deleted by it
