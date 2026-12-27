## MODIFIED Requirements

### Requirement: REQ-001: Appointment backends SHALL implement one interface

Two implementations SHALL ship with Dossiq: `JccBackend` (JCC Afspraken) and `QmaticBackend` (Qmatic Orchestra). The local backend was retired.

#### Scenario: Every shipped backend implements the contract
- **GIVEN** the two shipped backends `JccBackend` and `QmaticBackend`
- **WHEN** the autoloader resolves each class
- **THEN** each SHALL be `instanceof AppointmentBackendInterface`

## REMOVED Requirements

#### Scenario: LocalBackend short-circuits external calls
The local backend no longer exists.
