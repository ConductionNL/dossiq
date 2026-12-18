## MODIFIED Requirements

### Requirement: Every statutory term computes on the engine calendar (REQ-TERM-018)

Every path under `lib/` that computes a statutory term date SHALL reach
the organisation's working calendar for the day the term lands on, and
SHALL NOT decide a statutory end date from raw date arithmetic alone. The
bezwaar term, the ingebrekestelling grace period and the pause credit and
remainder SHALL each roll an end date on a Saturday, Sunday or recognised
holiday to the next ordinary day, through the same rule
`deadlineDefinition.rollToWorkingDay` declares. The arithmetic that
computes `endDateCurrent` SHALL stay case data, as REQ-TOT-002 requires;
only the day it lands on SHALL be rolled.

#### Scenario: The bezwaar term lands on Koningsdag
@e2e exclude unit fixture pair on the seeded calendar; ObjectionTermDatesTest

- **GIVEN** a bekendmaking six weeks before 27 April
- **WHEN** `ObjectionTermDates::computeTermijn()` runs with the roll on
- **THEN** the bezwaar term SHALL end on the next ordinary day
- **AND** the reminder a week earlier SHALL also land on an ordinary day

#### Scenario: The ingebrekestelling grace ends on a Sunday

- **GIVEN** a receipt date whose grace period of the regime ends on a Sunday
- **WHEN** `AccrualNoticeService` computes the start of the dwangsom window
- **THEN** the date SHALL move to the following Monday
- **AND** the regime's validity rules SHALL be unchanged

#### Scenario: A pause credit lands on a holiday

- **GIVEN** a suspension whose credited days put `endDateCurrent` on Second Christmas Day
- **WHEN** the pause is resolved
- **THEN** `endDateCurrent` SHALL be the next ordinary day
- **AND** the same SHALL hold when an unused remainder is taken off

#### Scenario: A term without the roll is unchanged
@e2e exclude `rollToWorkingDay` is not on a definition until `terms-on-the-engine-calendar` lands, so the off half of every fixture pair is a unit case; TermijnTimerRollTest and ObjectionTermDatesTest

- **GIVEN** a definition with `rollToWorkingDay` false
- **WHEN** any of the three paths computes a date
- **THEN** the date SHALL be the raw one, as it is today
