---
status: done
status-note: Reverse-synced 2026-06-13 from an archived fully-implemented change; capability code confirmed present on development.
---
# dwangsom-calculation Specification

## Purpose
Calculates the statutory dwangsom (AWB 4:17) due when a decision is not taken in time, applying the daily staffel (€23/€35/€45 per tier) after a 14-day grace period and capping the cumulative amount at the €1.442 plafond without retroactive recalculation. When a beschikking is registered, accrual stops, the final amount is locked, the termijn is marked voltooid, and a payment preparation is triggered.
## Requirements
### Requirement: Dwangsom-staffel berekening volgens AWB 4:17 (REQ-TERM-006)

The system SHALL apply the statutory daily tariff — €23/day (days 1–14), €35/day (days 15–28), €45/day (days 29+) — with a 14-day grace period and a €1.442 plafond per case, without retroactive recalculation.

#### Scenario: Grace period accrues nothing and first tier is €23/day
@e2e exclude covered in part by tests/Unit/Service/Money/AccrualNoticeServiceTest.php::testValidNoticeCreatesBerekeningWithCorrectGrace and tests/Unit/Settings/PenaltyPaymentCalculationSchemaTest.php::testFiveDaysAtTheAwbBandsAccrueElevenThousandFiveHundred (phpunit): the new calculation starts on the day after the grace period (startDate) with the 144200 ceiling, and the first band is 2300 cents a day, so five days accrue 11500; the daily evaluation over ten days is OpenRegister's materialised calculation and is not run here

- **GIVEN** an ingebrekestelling with a 14-day grace period ending on a known date
- **WHEN** the daily calculation runs 10 days after grace ends
- **THEN** the grace period SHALL accrue no dwangsom
- **AND** days 1–10 SHALL accrue €23/day for `cumulatievBedrag` = €230 with `dagtarief` = €23

#### Scenario: Tier transitions are not retroactive
@e2e exclude covered in part by tests/Unit/Settings/PenaltyPaymentCalculationSchemaTest.php::testTheAmountIsGraduatedOverRateBandsUntilStopped (phpunit): the declared bands are 2300 up to day 14, 3500 up to day 28 and 4500 after, counted per whole day; that a later band never reprices earlier days is the graduated operator's behaviour in OpenRegister and is not run here

- **GIVEN** accrual has reached day 14 with `cumulatievBedrag` = €322
- **WHEN** the calculation runs on day 15
- **THEN** `dagtarief` SHALL switch to €35
- **AND** `cumulatievBedrag` SHALL remain €322 with no retroactive recalculation of the first 14 days
- **AND** on day 29 `dagtarief` SHALL switch to €45

#### Scenario: Plafond is enforced
@e2e exclude covered in part by tests/Unit/Settings/PenaltyPaymentCalculationSchemaTest.php::testTheAmountIsGraduatedOverRateBandsUntilStopped and ::testFiveDaysAtTheAwbBandsAccrueElevenThousandFiveHundred (phpunit): the amount is capped at the ceiling, 144200 cents unless the row sets its own; the capping and plafondBereikt being set are evaluated by OpenRegister and are not run here

- **GIVEN** accrual is approaching the €1.442 plafond
- **WHEN** a daily calculation would exceed €1.442
- **THEN** `cumulatievBedrag` SHALL be capped at €1.442 and `plafondBereikt` SHALL be set true
- **AND** no further accrual SHALL occur on subsequent days

#### Scenario: Beschikking stops accrual and locks the amount
@e2e exclude covered in part by tests/Unit/Service/Money/AccruingAmountSettlerTest.php::testADecisionStopsThePenaltyAndLocksItsAmount (phpunit): a decision sets the status gestopt-wegens-decision, stops the clock on the decision day and locks the definitive amount; completing the TermijnInstance with a voltooi event and preparing the payment are not tested here

- **GIVEN** a running `DwangsomBerekening`
- **WHEN** a beschikking is registered
- **THEN** `DwangsomBerekening.status` SHALL be set to `gestopt-wegens-beschikking`
- **AND** `definitievBedrag` SHALL be locked at the current `cumulatievBedrag` with no further accrual
- **AND** the `TermijnInstance.status` SHALL be set to `voltooid` with a `voltooi` event, and a payment preparation SHALL be triggered

