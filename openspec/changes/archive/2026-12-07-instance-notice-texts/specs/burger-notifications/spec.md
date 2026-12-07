## ADDED Requirements

### Requirement: A declared moment without a case-type template gets the instance text (REQ-NTX-002)

When a case reaches a status change or a decision, and its case type has no active e-mail message template on that
moment, the system SHALL send the instance-wide notice text for that moment to the applicant, but only when the case
type declares the moment in its notification moments (status-changed, case-decided) and has it switched on. A case type
that has its own template on the moment SHALL send its template and not the instance text. A case type that does not
declare the moment SHALL send nothing. The instance text SHALL go out once per case, moment and occurrence, and SHALL be
recorded on the case's public timeline.

#### Scenario: the case type's template wins

- **GIVEN** a case type with an active e-mail template on status-changed that also declares status-changed
- **WHEN** a case of that type moves to another status
- **THEN** the template is sent and the instance text is not

#### Scenario: a declared moment without a template

- **GIVEN** a case type without a template on status-changed that declares status-changed, switched on
- **WHEN** a case of that type moves to another status
- **THEN** the applicant is sent the instance status-change text once for that status entry

#### Scenario: an undeclared moment

- **GIVEN** a case type without a template on decision-made that does not declare case-decided
- **WHEN** a decision is added to a case of that type
- **THEN** nothing is sent to the applicant

#### Scenario: a declared moment switched off

- **GIVEN** a case type that declares status-changed with enabled false and has no template on it
- **WHEN** a case of that type moves to another status
- **THEN** nothing is sent to the applicant
