# Design

- `CaseTypeThroughputCalculator::computeCaseTypeBreakdown()` takes an optional `closedOnOrAfter` (`Y-m-d`) and
  skips closed cases whose normalised `_endDate` is earlier (string compare on `Y-m-d`).
- `DoorlooptijdService::closedOnOrAfter(within, today)` turns `1m` / `30d` into that date, counting back from today
  (injectable for tests). Anything else yields null = no filter.
- `DoorlooptijdController::metrics()` reads `breakdownClosedWithin`, refuses a value not matching `^\d+[dm]$` with
  400 and passes a valid one on.
- A separate parameter instead of honouring `period` in the breakdown: `period` defaults to `12m` and is already
  sent by every existing widget, so reusing it would change the Zuiddrecht and La Frankendesk charts.
