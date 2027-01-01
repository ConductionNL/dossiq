## ADDED Requirements

### Requirement: A completed case carries its turnaround and whether it was decided within the term

The case schema SHALL declare `turnaroundDays` and `decidedWithinTerm` as materialised OpenRegister calculations, so any dashboard can average the turnaround and count the cases decided on time from the case register.

#### Scenario: The turnaround is the days from start to end

@e2e exclude covered by tests/Unit/Settings/CaseTurnaroundCalculationTest.php::testTurnaroundIsTheDaysFromStartToEnd (phpunit); the value is a schema calculation OpenRegister evaluates on save

- **GIVEN** a case started on 3 November and ended on 26 November
- **WHEN** it is saved
- **THEN** `turnaroundDays` SHALL be 23
- **AND** a case without an end date SHALL have no `turnaroundDays`

#### Scenario: A case ended on or before its deadline was decided within the term

@e2e exclude covered by tests/Unit/Settings/CaseTurnaroundCalculationTest.php::testWithinTermComparesTheEndWithTheDeadline (phpunit); the value is a schema calculation OpenRegister evaluates on save

- **GIVEN** a case with deadline 29 December
- **WHEN** it ends on 29 December
- **THEN** `decidedWithinTerm` SHALL be true
- **AND** a case that ends on 30 December SHALL have `decidedWithinTerm` false
- **AND** a case without an end date or without a deadline SHALL have no `decidedWithinTerm`
