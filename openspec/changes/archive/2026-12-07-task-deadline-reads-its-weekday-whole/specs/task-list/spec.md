## MODIFIED Requirements

### Requirement: The task list columns take the board's widths

The task list SHALL draw Taak at 150px, Onderwerp at 168px, Status at 185px, Prioriteit at 133px and Deadline at 153px.
The handler column SHALL take the rest. Deadline is 20px wider than the board's 133px so that a deadline written as its
weekday reads whole.

#### Scenario: DqTasks

- **THEN** "Prioriteit" starts 563px after the title column, as on the board

#### Scenario: A weekday deadline reads whole

- **GIVEN** a task due this Thursday, in Dutch, at 1440px
- **THEN** its Deadline cell reads "Donderdag" with the day and month, not cut with an ellipsis
