---
status: done
status-note: Synced 2026-11-29 from the archived change penalty-is-a-stored-calculation; read live on two days (tasks 1.4).
---
# accruing-amount Specification

## Purpose

A daily-accruing amount (the Awb 4:17 penalty) is a stored OpenRegister calculation; dossiq only stops the clock and locks the result.

## Requirements

### Requirement: The penalty accrues as a stored calculation (REQ-ACA-001)

`penaltyPaymentCalculation` SHALL compute `currentDag`, `cumulativeAmount`, `dailyRate` and `plafondBereikt` as materialised calculations under `configuration.x-openregister-calculations`, counting whole days from `startDate` to `stoppedOn` (today while empty), accruing over `rateBands` (the Awb bands 2300/3500/4500 cents at 14 and 28 days when empty), capped at `plafondCalculated`.

#### Scenario: Five days at the Awb bands
@e2e exclude covered by tests/Unit/Settings/PenaltyPaymentCalculationSchemaTest.php::testFiveDaysAtTheAwbBandsAccrueElevenThousandFiveHundred (phpunit)

- GIVEN a running penalty whose start date was five days ago, without rate bands
- WHEN OpenRegister materialises it
- THEN `currentDag` is 5 and `cumulativeAmount` is 11500

### Requirement: Settling stops the clock and locks the amount (REQ-ACA-002)

`AccruingAmountSettler::settle()` SHALL write `stoppedOn` (keeping an earlier one) and the new status, and SHALL lock the amount OpenRegister materialised on that save into the definitive field.

#### Scenario: A decision stops the penalty
@e2e exclude covered by tests/Unit/Service/Money/AccruingAmountSettlerTest.php::testADecisionStopsThePenaltyAndLocksItsAmount (phpunit)

- GIVEN a running penalty that accrued 11500
- WHEN the decision is filed on 2026-04-03
- THEN the penalty reads status `gestopt-wegens-decision`, `stoppedOn` 2026-04-03 and `definitiveAmount` 11500

### Requirement: Each lifecycle step only follows the step before it (REQ-ACA-003)

A step the accruing amount's state does not allow SHALL answer 409 with a rule slug and change nothing:
reconsidering needs a running objection (`no-objection-lodged`); an objection needs an amount that is
neither frozen by one already (`objection-already-lodged`) nor reconsidered after one (`amount-already-decided`);
settling an amount whose definitive amount another step locked is refused (`amount-already-locked`), and
settling one already settled with the same status answers it unchanged. A made-up amount id answers 404.

#### Scenario: Reconsidering without an objection
@e2e exclude covered by tests/Unit/Service/Money/AmountObjectionServiceTest.php::testReconsiderWithoutAnObjectionIsRefused (phpunit)

- GIVEN a penalty a decision settled at 50000, with no objection lodged
- WHEN `POST /api/accruing-amounts/{id}/objection/reconsider` asks for 30000
- THEN it answers 409 `no-objection-lodged` and the penalty still reads `gestopt-wegens-decision` and 50000

#### Scenario: Settling a reconsidered amount
@e2e exclude covered by tests/Unit/Service/Money/AccruingAmountSettlerTest.php::testSettlingAReconsideredPenaltyKeepsItsDecidedAmount (phpunit)

- GIVEN a penalty reconsidered after an objection to 30000 (status `completed`)
- WHEN `POST /api/accruing-amounts/{id}/settle` is called
- THEN it answers 409 `amount-already-locked` and `definitiveAmount` stays 30000

#### Scenario: An objection against a decided amount
@e2e exclude covered by tests/Unit/Service/Money/AmountObjectionServiceTest.php::testAnObjectionAgainstAFrozenOrDecidedAmountIsRefused (phpunit)

- GIVEN a penalty reconsidered after an objection (status `completed`)
- WHEN a new objection is posted
- THEN it answers 409 `amount-already-decided` and the penalty stays `completed`
