## ADDED Requirements

### Requirement: A quiet write notifies nobody

A listener that notifies a person on an object event SHALL send nothing when the event is quiet, and listeners that derive data SHALL still run.

#### Scenario: A quiet case create
- **GIVEN** a case written by a flow run that suppresses events
- **WHEN** it has an assignee
- **THEN** `caseAssigned` sends nothing and no acknowledgement or advice request is queued

#### Scenario: A regular case create
- **GIVEN** a case written by the regular sync
- **WHEN** it has an assignee
- **THEN** `caseAssigned` notifies the assignee as today

#### Scenario: Data listeners keep running
- **GIVEN** a quiet event
- **WHEN** the listeners that derive deadlines, access or KPIs handle it
- **THEN** they run as before
