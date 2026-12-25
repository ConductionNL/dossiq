## MODIFIED Requirements

### Requirement: Deterministic Urgency Scoring [MVP]

The system MUST provide a pure, deterministic scoring function that maps
(deadline, priority, last-activity date, thresholds, weights) to a deadline
tier, a numeric score and a score breakdown. The deadline tier (termijnstatus)
is decided by working days until the resolved deadline against the effective
thresholds: `overdue` below 0, `critical` from 0 up to and including the
critical threshold, `warning` above that up to and including the warning
threshold, `inSight` above that up to and including the in-sight window (10
working days by default, never below the warning threshold), `normal` above
that or when there is no deadline. `inSight` scores on the same tier base as
`normal`; it only tells the queue that the deadline is coming. The score is
`tierBase - workingDaysLeft + priorityWeight * priorityPoints + idleWeight *
min(idleDays, 60)`, with tier bases 1000, 750, 500 and 250 and priority points
urgent 3, high 2, normal 1, low 0 (anything else 1). The weights are bounded so
the priority and idle parts never lift an item above an item one tier up. The
function MUST NOT perform I/O. The internal concept is named the deadline tier
(`deadlineTier`) in code and on the wire, so it cannot be confused with the
ITIL `urgency` field of a case.

@e2e exclude A pure function with no browser surface; asserted by tests/Unit/Service/WorkQueueServiceTest.php.

#### Scenario: No deadline
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testNoDeadlineScoresNormalTierWithNullDays (phpunit)
- GIVEN an item with no resolvable deadline
- WHEN it is scored
- THEN its deadline tier MUST be `normal` and `daysUntilDeadline` MUST be `null`

#### Scenario: Overdue tier
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testOverdueDeadlineScoresOverdueTier (phpunit)
- GIVEN an item whose deadline is 2 working days in the past
- WHEN it is scored
- THEN its deadline tier MUST be `overdue`

#### Scenario: Critical tier boundary
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testCriticalTierAtThreeBusinessDaysBoundary (phpunit)
- GIVEN no threshold is configured anywhere
- AND an item whose deadline is exactly 3 working days away
- WHEN it is scored
- THEN its deadline tier MUST be `critical`
- AND an item whose deadline is exactly 4 working days away MUST be `warning`

#### Scenario: Warning tier boundary
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testWarningTierAtSevenBusinessDaysBoundary, tests/Unit/Service/WorkQueueServiceTest.php::testInSightTierAtEightBusinessDaysBoundary and tests/Unit/Service/WorkQueueServiceTest.php::testNormalTierPastTheDefaultInSightWindow (phpunit)
- GIVEN no threshold is configured anywhere
- AND an item whose deadline is exactly 7 working days away
- WHEN it is scored
- THEN its deadline tier MUST be `warning`
- AND an item whose deadline is exactly 8 working days away MUST be `inSight`, because the default in-sight window is 10 working days
- AND an item whose deadline is exactly 11 working days away MUST be `normal`

#### Scenario: Configured thresholds move the boundaries
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testConfiguredThresholdsMoveTheBoundaries (phpunit)
- GIVEN the critical threshold is 5 and the warning threshold is 10
- WHEN items 5, 6, 10 and 11 working days from their deadline are scored
- THEN their deadline tiers MUST be `critical`, `warning`, `warning` and `normal`

#### Scenario: Priority increases score within a tier
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testHigherPriorityScoresHigherWithinSameTier (phpunit)
- GIVEN two items in the same deadline tier, one `priority: urgent` and one
  `priority: low`, and a priority weight above 0
- WHEN both are scored
- THEN the `urgent` item's score MUST be strictly higher

#### Scenario: A weight of zero switches its part off
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testZeroWeightsSwitchTheirPartsOff (phpunit)
- GIVEN the priority weight is 0 and the idle weight is 0
- WHEN two items with the same deadline but different priority and idle days are scored
- THEN their scores MUST be equal

#### Scenario: The tier always outranks the weights
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testTheTierAlwaysOutranksTheWeights (phpunit)
- GIVEN both weights at their maximum
- AND an urgent item in the `warning` tier that has been lying still for 90 days
- AND a low-priority item in the `critical` tier touched today
- WHEN both are scored
- THEN the `critical` item's score MUST be higher

#### Scenario: Default weights keep today's priority points
@e2e exclude covered by tests/Unit/Service/WorkQueueServiceTest.php::testDefaultWeightsKeepTodaysPriorityPoints (phpunit)
- GIVEN no weight is configured
- WHEN items with priority urgent, high, normal and low are scored
- THEN their priority parts MUST be 30, 20, 10 and 0
