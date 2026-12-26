# complaint-management (delta)

## MODIFIED Requirements

### Requirement: Frequency analysis MUST detect patterns in complaints
The system SHALL detect patterns in complaints, as recurring complaints about the same subject, department, or employee signal systemic issues that require management attention.

#### Scenario: Employee complaint threshold alert
- **GIVEN** 3 complaints in the last 6 months reference the same `betrokkenMedewerker`
- **WHEN** the threshold of 3 complaints per employee per 6 months is exceeded
- **THEN** the system MUST alert the HR coordinator and the department head
- **AND** the alert MUST include: employee reference (anonymized in the notification), complaint count, categories, and periods
- **AND** the alert MUST NOT be visible to the regular complaint handlers (privacy protection)
- **AND** the employee is the case property `betrokkenMedewerker` of a case of the complaint case type, compared case-insensitively, and a complaint counts on its start date (else the day it was received)
- **AND** the check runs daily, and an employee is alerted again only when their count rises above the count of the last alert
- **AND** the anonymized reference is a pseudonym, the same for the same employee on every alert, from which the employee cannot be read
