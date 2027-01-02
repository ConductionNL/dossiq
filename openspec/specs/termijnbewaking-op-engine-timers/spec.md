# termijnbewaking-op-engine-timers Specification

## Purpose

One clock. The AWB termijnbewaking keeps its domain rules and its case data in dossiq, but the
measuring of time — durable firing, escalation rungs, opschorting arithmetic, catch-up after
downtime — is done by armed OpenRegister FlowTimers instead of app-local cron sweeps.

## Requirements

### Requirement: REQ-TOT-001 — Every active beslistermijn is an armed FlowTimer

dossiq SHALL arm exactly one OpenRegister FlowTimer per active TermijnInstance
(subjectType `object`, purpose `due`, legalEffect `wettelijk`, SLA in `calendarDays`, ladder
`nl-termijn-default`, anchored at the instance's `startDate`), store the timer uuid on the
instance as `engineTimerId`, and cancel every open timer of the instance when the term completes.
The timer SHALL NOT carry an enforcing outcome: reaching the beslistermijn never transitions the
case.

#### Scenario: Creating a termijn arms a timer
@e2e exclude covered by tests/Unit/Service/TermTimerServiceTest.php::testArmBeslistermijnMapsTheTermOntoTheEngine (56 calendarDays SLA, anchored per REQ-OTE-05 at the day after the start) and tests/Unit/Service/TermServiceCoverageTest.php::testAStartArmsTheEngineTimerAndStoresTheInstanceOnce (engineTimerId stored) (phpunit)

- **GIVEN** a zaaktype with an active TermijnDefinitie of 56 days
- **WHEN** a TermijnInstance is created for a case
- **THEN** a FlowTimer MUST be armed with a 56 `calendarDays` SLA anchored at the start date
- **AND** the instance MUST carry the timer uuid as `engineTimerId`

#### Scenario: Completing the term cancels its timers
@e2e exclude covered by tests/Unit/Service/TermServiceCoverageTest.php::testACompletionKeepsItsOwnReason and tests/Unit/Service/TermTimerServiceTest.php::testCancelForInstanceCancelsBySubject (phpunit)

- **GIVEN** an instance with an armed beslistermijn timer
- **WHEN** the term is marked completed
- **THEN** every open timer of the instance MUST be cancelled with a recorded reason

### Requirement: REQ-TOT-002 — Opschorting maps onto engine suspend and resume

`registerPauze()` SHALL suspend the beslistermijn timer (basis `Awb 4:5`, the rationale as the
recorded reason) and `resumeAfterPauze()` SHALL resume it, while the instance's own
`endDateCurrent` arithmetic (extend by the pause, pull back the unused days) stays unchanged as
case data. The two arithmetics SHALL agree: after a pause of which C days were consumed, both the
instance's `endDateCurrent` and the engine's re-projected fire moment equal the pre-pause
deadline plus C days.

#### Scenario: Pause and resume keep both clocks equal
@e2e exclude covered by tests/Unit/Service/TermPauseResumeKeepsBothClocksEqualTest.php::testAnEarlyAnswerPullsTheEndBackAndResumesTheEngine (a 14-day pause answered after 7 days ends on 3 August and the engine resume is called once; no UI) (phpunit)

- **GIVEN** a 56-day term started 1 June, paused for 14 days, resumed after 7
- **WHEN** both the case data and the engine mapping are computed
- **THEN** `endDateCurrent` MUST be 3 August
- **AND** the engine resume MUST have been called so its re-projection lands on the same date

#### Scenario: The hersteltermijn itself is watched

- **GIVEN** a paused instance whose pause deadline passes without an aanvulling
- **WHEN** the helper timer's rung fires
- **THEN** a `pause-expired` TermijnGebeurtenis (basis `AWB 4:5`) MUST be recorded
- **AND** a fire arriving after the instance already resumed MUST be ignored
- @e2e exclude background job: the engine timer's rung fires without a user session; asserted by TermTimerFiredListener unit tests

### Requirement: REQ-TOT-003 — Escalation is the engine ladder, bookkeeping stays case data

Threshold escalation SHALL be driven by `FlowTimerFiredEvent` rung fires from the seeded
`nl-termijn-default` ladder (14/7/2/0), not by an app-local sweep. The listener SHALL map the
rung messages `termijn-14d`/`termijn-7d`/`termijn-2d`/`termijn-overschreden` to the existing
threshold buckets and route them through `DeadlineEscalationService::notifyThreshold()`, so the
instance's `notificatiesVerstuurd` list remains the domain dedup source and the case data stays
readable exactly as today. The `slaBreached:0` rung SHALL flip the instance to `exceeded` and
record the `exceeded` event (basis `AWB 4:13`); a rung for an instance already terminal SHALL be
ignored.

#### Scenario: A rung fire dispatches one escalation

- **GIVEN** an armed dossiq termijn timer whose 7-day rung fires
- **WHEN** the listener handles the event
- **THEN** threshold 7 MUST be dispatched once and recorded in `notificatiesVerstuurd`
- **AND** a second fire of the same rung MUST dispatch nothing
- @e2e exclude background job: the engine timer's rung fires without a user session; asserted by TermTimerFiredListener unit tests

#### Scenario: The breach rung flips the instance

- **GIVEN** a `lopend` instance whose `slaBreached:0` rung fires
- **WHEN** the listener handles the event
- **THEN** the instance status MUST become `exceeded`
- **AND** an `exceeded` TermijnGebeurtenis MUST be recorded with basis `AWB 4:13`
- @e2e exclude background job: the engine timer's rung fires without a user session; asserted by TermTimerFiredListener unit tests

#### Scenario: The handler is told on the rungs the term definition names

- **GIVEN** a term definition with `tellHandlerAt: [7, 0]` (the seeded Woo request term) and a case held by a handler
- **WHEN** its 7-day rung or its end rung is dispatched
- **THEN** the case's assignee MUST get one Nextcloud notification (`term_nearing` with the days left, `term_exceeded` at the end)
- **AND** a rung the definition does not name, or a definition without `tellHandlerAt`, MUST tell nobody
- **AND** no procedure-specific job MAY send the same warning (the Woo daily check is retired)
- @e2e exclude a notification is server-side; covered by TermHandlerNoticeTest and DeadlineMonitoringSeedDataServiceTest, live pass owed (decision 139)

#### Scenario: An extension re-opens the rungs that lie ahead again
@e2e exclude covered by tests/Unit/Service/DeadlineExtensionLimitTest.php::testAnExtensionForgetsTheRungsThatLieAheadAgain (phpunit)

- **GIVEN** an instance that recorded rungs 14, 7 and 2 and is extended to nine days from today
- **WHEN** the extension is stored
- **THEN** `notificatiesVerstuurd` MUST keep 14 and drop 7 and 2, so the handler is told again a week before the new end

### Requirement: REQ-TOT-004 — No dossiq TimedJob computes deadline thresholds

dossiq SHALL NOT ship a TimedJob that computes deadline thresholds, days-left buckets or overdue
state; the engine sweep owns firing. `DailyDeadlineScanJob` and `DeadlineDailyScanService` are
retired. A structural test SHALL enforce this against every job under `lib/BackgroundJob/`, with
a reason-bearing allowlist naming, per remaining engine, the phase and task that retires it; the
allowlist SHALL shrink to empty as phases 2 to 4 land.

#### Scenario: The daily scan is gone
@e2e exclude covered by tests/Unit/Architecture/TimedJobDeadlineThresholdTest.php::testDailyDeadlineScanJobIsRetired (phpunit)

- **GIVEN** the dossiq source tree
- **WHEN** the structural test runs
- **THEN** `DailyDeadlineScanJob` MUST NOT exist and MUST NOT be registered in info.xml

#### Scenario: A new threshold-computing job is refused
@e2e exclude covered by tests/Unit/Architecture/TimedJobDeadlineThresholdTest.php::testTimedJobsDoNotComputeDeadlineThresholds, whose failure names the job and says to arm a FlowTimer (phpunit)

- **GIVEN** a TimedJob source containing deadline-threshold computation and no allowlist entry
- **WHEN** the structural test runs
- **THEN** it MUST fail naming the file and instructing the author to arm a FlowTimer

### Requirement: REQ-TOT-007 — Days between two dates are counted in one place

dossiq SHALL count the calendar days between two moments in one class,
`OCA\Dossiq\Service\Term\DayCount`, which names the two questions a caller can ask: `between()`
for a span, never negative, and `signed()` for days left or days overdue, negative when the second
moment precedes the first. Working days SHALL be asked of `WorkingDayRoll::daysBetween()`, which
answers from the administered calendar and uses `DayCount` for its calendar mode. No other class
under `lib/` SHALL call `DateTimeInterface::diff()`. A structural test SHALL enforce this with a
reason-bearing allowlist naming, per remaining file, the open change that takes it; an entry whose
file no longer counts SHALL fail as stale, so the list only shrinks. The capability is generic: it
knows no procedure and no case type.

#### Scenario: Days left carry a sign
@e2e exclude covered by tests/Unit/Service/Term/DayCountTest.php::testSignedCarriesTheDirection (phpunit)

- **GIVEN** today and a deadline three days in the past
- **WHEN** the days left are asked with `signed(from: today, to: deadline)`
- **THEN** the answer MUST be -3
- **AND** `between()` for the same two moments MUST answer 3

#### Scenario: A new ad hoc day count is refused
@e2e exclude covered by tests/Unit/Architecture/DayCountIsTheOnlyDiffTest.php::testOnlyDayCountCallsDiffUnlessAllowlisted and tests/Unit/Architecture/DayCountIsTheOnlyDiffTest.php::testTheScanSeesACallAndIgnoresAComment (phpunit)

- **GIVEN** a file under `lib/` that calls `->diff(` and is not on the allowlist
- **WHEN** the structural test runs
- **THEN** it MUST fail naming the file and pointing the author at `DayCount`

#### Scenario: Moving a count changes no number

- **GIVEN** a deadline countdown that counted days itself (the throughput dashboard, a stalled milestone)
- **WHEN** it asks `DayCount` instead
- **THEN** every count its characterisation test pinned beforehand MUST be unchanged

### Requirement: REQ-TOT-005 — Dwangsom accrual is a derivation, settled at decision time

Dwangsom accrual (AWB 4:17 tiers, plafond) SHALL stay dossiq domain arithmetic and SHALL be
computed as a derivation from the berekening's `startDate` and the clock
(`accrueThrough()`), idempotent per day and catch-up-safe, rather than advanced by cron ticks.
`stopForBeschikking()` SHALL settle the accrual through the stop moment before locking
`definitiveAmount`. The per-day tier arithmetic SHALL be unchanged: the derived value at day N
equals N applications of the legacy daily step.

#### Scenario: Catch-up equals the legacy daily series

- **GIVEN** a lopend berekening whose startDate lies 5 days in the past
- **WHEN** `accrueThrough()` runs once
- **THEN** `currentDag` MUST be 5 and `cumulativeAmount` MUST equal five daily tier-1 tariffs

#### Scenario: The decision settles the exact amount
@e2e exclude covered in part by tests/Unit/Service/Money/AccruingAmountSettlerTest.php::testADecisionStopsThePenaltyAndLocksItsAmount and ::testSettleStopsTheClockAndLocksTheMaterialisedAmount (phpunit): a running penalty that was never synced is stopped on the decision day and its definitive amount is the amount accrued through that stop day (1000 for a stop ten days after the start), not the amount stored at the last sync; the accrual sum itself is OpenRegister's and is taken from the test double

- **GIVEN** a lopend berekening that no fire has synced for days
- **WHEN** the beschikking stops it
- **THEN** `definitiveAmount` MUST reflect the accrual through the stop moment, not the last sync

### Requirement: REQ-TOT-006 — In-flight terms are migrated onto timers exactly once

A repair step SHALL arm timers for existing TermijnInstances that are `lopend`, `verlengd` or
`paused` and carry no `engineTimerId`, using `days(startDate → endDateCurrent)` as the SLA so the
engine fire moment equals the current deadline including past pauses and extensions; `paused`
rows SHALL be suspended immediately after arming. The step SHALL be idempotent, SHALL skip
terminal instances, and SHALL NOT cause duplicate escalations: catch-up rung fires are absorbed
by the `notificatiesVerstuurd` dedup.

#### Scenario: A verlengd instance arms at its current deadline
@e2e exclude covered by tests/Unit/Service/TermTimerServiceTest.php::testArmSpansTheCurrentDeadlineForInFlightInstances (phpunit)

- **GIVEN** an in-flight instance extended to a later `endDateCurrent`
- **WHEN** the repair step runs
- **THEN** the armed timer's SLA MUST span start to the CURRENT deadline

#### Scenario: Running the step twice arms nothing new
@e2e exclude covered by tests/Unit/Repair/ArmTermijnEngineTimersTest.php::testSecondRunArmsNothing (phpunit)

- **GIVEN** instances already carrying `engineTimerId`
- **WHEN** the repair step runs again
- **THEN** no timer MUST be armed
