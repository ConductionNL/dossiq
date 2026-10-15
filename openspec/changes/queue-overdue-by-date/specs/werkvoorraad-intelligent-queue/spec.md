# werkvoorraad-intelligent-queue

## ADDED Requirements

### Requirement: A deadline is overdue the day after its date (REQ-WQ-OVERDUE-DATE)

The work queue SHALL read a deadline as overdue from the calendar day after its date, also when that date or the days since are weekend days or holidays. Its `deadlineTier` SHALL be `overdue` and its `daysUntilDeadline` SHALL be at most -1. On the date itself the deadline SHALL NOT be overdue.

The queue SHALL read the deadline as stored. A term whose end the rules move to the next working day carries the moved date, and that date is the deadline. The queue SHALL agree with the overdue verdict every other surface takes from `isOverdue()` (REQ-OTE-07).

#### Scenario: A deadline on the Saturday just past
<!-- @e2e exclude Needs a case whose deadline fell on the weekend before the run; proven by UrgencyScorerTest "a deadline is overdue the day after its date". -->
- **GIVEN** a case whose deadline is Saturday 11 July 2026
- **WHEN** the queue is read on Monday 13 July 2026
- **THEN** its deadline tier is `overdue` and `daysUntilDeadline` is -1

#### Scenario: A deadline on a holiday the calendar does not count
<!-- @e2e exclude Needs an administered holiday on the instance; proven by UrgencyScorerTest. -->
- **GIVEN** a case whose deadline is a day the organisation calendar marks as a holiday
- **WHEN** the queue is read the day after
- **THEN** its deadline tier is `overdue`

#### Scenario: A deadline on its own date
<!-- @e2e exclude Proven by UrgencyScorerTest "a deadline is overdue the day after its date". -->
- **GIVEN** a case whose deadline is today, a Saturday
- **WHEN** the queue is read
- **THEN** its deadline tier is `critical` and `daysUntilDeadline` is 0
