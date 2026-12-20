## Purpose

A handler registers a notice of default (ingebrekestelling) on a case whose decision is late, the penalty accrues from it, and a definitive penalty is prepared for payout.

## Requirements

### Requirement: A handler registers a notice of default on the case (REQ-ING-CASE-01)

On a case whose case type carries a penalty on a late decision, the case page SHALL offer "Ingebrekestelling registreren", which records the date the notice was received and who sent it, links the notice to the case and its running decision term, and starts the accruing amount. A notice on a case whose term has not passed SHALL be refused with the reason.

#### Scenario: A notice after the term starts the accrual
@e2e exclude covered by tests/Unit/Service/Money/AccrualNoticeServiceTest.php::testValidNoticeCreatesBerekeningWithCorrectGrace and tests/Unit/Controller/AccrualNoticeControllerTest.php::testANoticeAfterTheTermIsRegisteredOnTheCasesTerm (phpunit)

- **GIVEN** a case whose decision term ended 3 days ago
- **WHEN** the handler registers a notice received today from the applicant
- **THEN** the notice SHALL be stored and linked to the case
- **AND** an accruing amount SHALL start two weeks after the notice, per Awb 4:17
- @e2e tests/e2e/notice-of-default.spec.ts

#### Scenario: A notice before the term ends is refused
@e2e exclude covered by tests/Unit/Controller/AccrualNoticeControllerTest.php::testANoticeWhileTheTermRunsIsRefused and tests/Unit/Service/Money/AccrualNoticeServiceTest.php::testPrematureNoticeIsRejected (phpunit)

- **GIVEN** a case whose decision term has 10 days left
- **WHEN** the handler registers a notice
- **THEN** the dialog SHALL say the term has not passed and store nothing
- @e2e tests/e2e/notice-of-default.spec.ts

### Requirement: A definitive penalty is prepared for payout from its notice (REQ-ING-CASE-02)

A notice whose accruing amount is definitive SHALL offer "Uitbetaling voorbereiden", which raises the payout with the finance app through the existing payout route, and the notice SHALL show the payout state (prepared, signal sent, paid).

#### Scenario: Preparing the payout sends the signal

- **GIVEN** a notice with a definitive amount of 1.442 euro
- **WHEN** the handler prepares the payout
- **THEN** the payout SHALL be raised with the finance app and the row SHALL read "Betaalsignaal verstuurd"
- @e2e tests/e2e/notice-of-default.spec.ts

### Requirement: One penalty calculation per term (REQ-ING-CASE-03)

Only the first valid notice of default on a decision term SHALL start the penalty calculation; the term records that notice as its basis (`relevantIngbrekes`). A later valid notice on the same term SHALL still be stored, for the record, but SHALL NOT start a second calculation.

#### Scenario: A second notice on the same term starts no second calculation
@e2e exclude covered by tests/Unit/Service/Money/AccrualNoticeServiceTest.php::testSecondNoticeDoesNotSpawnSecondBerekening (phpunit)

- **GIVEN** a term whose first valid notice already started a penalty calculation
- **WHEN** a second valid notice is registered on that term
- **THEN** the second notice SHALL be stored as valid
- **AND** no second penalty calculation SHALL be created, and the first notice stays the basis
- @unit tests/Unit/Service/Money/AccrualNoticeServiceTest.php
