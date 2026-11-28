# Tasks: penalty-is-a-stored-calculation

- [x] 1.1 `rateBands`, `stoppedOn` and the four calculations on `penaltyPaymentCalculation` in `register.d/60-termijnbewaking.json` and `dossiq_mock_register.json` (REQ-ACA-001). Verify: `PenaltyPaymentCalculationSchemaTest`; the expressions evaluated with OpenRegister's `CalculationEvaluator` at openregister#4571 for 0 to 60 days match the retired service.
- [x] 1.2 `Money\AccruingAmountSettler`, used by `DwangsomController::beschikking`; `registerBezwaar` sets `stoppedOn` (REQ-ACA-002). Verify: `AccruingAmountSettlerTest`, `DeadlineMonitoringEndToEndTest`.
- [x] 1.3 Delete `DwangsomCalculationService` and `syncPenaltyAccrual`. Verify: `TermijnTimerFiredListenerTest::testFireLeavesThePenaltyCalculationToOpenRegister`.
- [ ] 1.4 Live: after openregister#4571 lands, import the register and read a running penalty's `cumulativeAmount` through the API on two days.
  - Day 1, 2026-11-28 (UTC), NC 34.0.6 + PostgreSQL 16, OpenRegister main 4d96808d (#4571 merged 11 Oct), dossiq development: the register imports
    with `penaltyPaymentCalculation` 1.2.0 and its four calculations (no unknown-operator refusal). Seven running or stopped
    penalties created through `POST /api/objects/{register}/{schema}`, read back with `GET` and in the schema's table columns
    (materialised):

    | startDate (days ago) | stoppedOn | currentDag | dailyRate | cumulativeAmount | plafondBereikt | retired service |
    |---|---|---|---|---|---|---|
    | 10 | - | 10 | 2300 | 23000 | false | 23000 |
    | 14 | - | 14 | 2300 | 32200 | false | 32200 |
    | 15 | - | 15 | 3500 | 35700 | false | 35700 |
    | 28 | - | 28 | 3500 | 81200 | false | 81200 |
    | 29 | - | 29 | 4500 | 85700 | false | 85700 |
    | 60 | - | 60 | 4500 | 144200 | true | 144200 (cap) |
    | 20 | 5 days ago | 15 | 3500 | 35700 | false | 35700 |

    `TemporalCalculationSweepJob` is registered and ran clean (`occ background-job:execute --force-execute`).
  - Day 2: read after 00:00 UTC on the same instance, before and after the sweep (below). Not ticked until then.
