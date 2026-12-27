## MODIFIED Requirements

### Requirement: Milestone deadlines MUST be trackable with warnings
The system SHALL support trackable milestone deadlines with warnings, as milestones can have expected completion dates based on the case's start date and zaaktype configuration.

#### Scenario: Milestone deadline calculation
@e2e exclude covered by tests/Unit/Service/Milestone/MilestoneScheduleTest.php::testFiveWorkingDaysFromAMondaySkipTheWeekend (phpunit)

- **GIVEN** zaaktype `omgevingsvergunning` configures milestone 1 (`documenten_compleet`) with `expectedDurationWorkingDays` 5 and no `dependsOn`
- **AND** case `zaak-1` starts on Monday 2026-03-02
- **THEN** milestone 1's expected deadline MUST be calculated as Monday 2026-03-09 (5 working days, the weekend skipped)

#### Scenario: Milestone deadline warning
- **GIVEN** milestone 2 of case `zaak-1` has expected deadline 2026-03-08
- **AND** the current date is 2026-03-07 (1 day before deadline)
- **AND** milestone 2 is not yet reached
- **THEN** the milestone dot MUST change to amber color
- **AND** a notification MUST be sent to the assigned case worker

#### Scenario: Overdue milestone escalation
- **GIVEN** milestone 2 of case `zaak-1` has expected deadline 2026-03-08
- **AND** the current date is 2026-03-10 (2 days overdue)
- **AND** milestone 2 is still not reached
- **THEN** the milestone dot MUST change to red color
- **AND** a notification MUST be sent to both the case worker and the coordinator
- **AND** the case MUST appear in the "Verlopen mijlpalen" section of the dashboard

## ADDED Requirements

### Requirement: Milestone dependencies MUST order the timeline without gating reaching
The system SHALL read a milestone's `dependsOn` as a scheduling input: a milestone that names predecessors is dated from the latest of them (REQ-MST-01). A dependency SHALL NOT block marking a milestone as reached; milestones can be reached in any order, because a workflow or a status transition may reach them before the predecessor is recorded.

#### Scenario: Sequential milestone dependency
@e2e exclude covered by tests/Unit/Service/Milestone/MilestoneScheduleTest.php::testAMilestoneIsOffsetFromItsPredecessor (phpunit)

- **GIVEN** milestone 3 (`inhoudelijke_beoordeling`) names milestone 2 (`documenten_compleet`) in `dependsOn`
- **WHEN** the timeline is computed
- **THEN** milestone 3's expected date MUST be its own working-day duration after milestone 2's date, not after the case start

#### Scenario: Parallel milestone dependencies
@e2e exclude covered by tests/Unit/Service/Milestone/MilestoneScheduleTest.php::testTheLatestPredecessorWins (phpunit)

- **GIVEN** milestone 5 (`besluit_genomen`) names both milestone 3 (`inhoudelijke_beoordeling`) and milestone 4 (`advies_ontvangen`) in `dependsOn`
- **WHEN** the timeline is computed
- **THEN** milestone 5's expected date MUST be counted from the later of the two predecessors' dates

#### Scenario: A milestone can be reached before its predecessor
@e2e exclude covered by tests/Unit/Service/MilestoneServiceProgressTest.php::testMarkDoesNotWaitForAPredecessor (phpunit)

- **GIVEN** milestone 1 is reached and milestone 2 is still pending
- **WHEN** a case worker marks milestone 4 as reached
- **THEN** the system MUST record milestone 4 as reached
- **AND** milestones 1 and 4 MUST be reached, with 2 and 3 still pending

## REMOVED Requirements

### Requirement: Milestone dependencies MUST be enforceable
**Reason**: No code refuses a milestone reached before its predecessor, and REQ-MST-01 reads `dependsOn` as scheduling. Replaced by "Milestone dependencies MUST order the timeline without gating reaching".
**Migration**: None. Behaviour is unchanged; only the spec now describes it.
