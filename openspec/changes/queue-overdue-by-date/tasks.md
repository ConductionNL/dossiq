# Tasks: queue-overdue-by-date

## 1. Overdue by date (decision 246)

- [x] 1.1 (`tests/Unit/Service/Queue/UrgencyScorerTest.php`) characterisation of the old reading, its own commit: a weekend or holiday deadline just past read `critical` with zero days.
- [x] 1.2 (`lib/Service/Queue/UrgencyScorer.php`) a deadline before today is overdue with at least one day late (REQ-WQ-OVERDUE-DATE).
  - `UrgencyScorerTest` "a deadline is overdue the day after its date", with the weekend, holiday and same-day cases; `WorkQueueServiceTest` follows.

## 2. Live

- [ ] 2.1 (live pass, decision 139) A case whose deadline fell on the weekend reads "Te laat" in the work queue on the Monday, as it does on the case.
