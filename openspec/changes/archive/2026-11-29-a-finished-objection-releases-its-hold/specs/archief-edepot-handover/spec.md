## MODIFIED Requirements

### Requirement: Legal proceedings MUST suspend archival via OR legal holds

#### Scenario: A proceeding that ends without a decision releases the hold

- **GIVEN** a case on legal hold for an objection proceeding
- **WHEN** the proceeding is written with status Handled, Inadmissible or Withdrawn
- **THEN** dossiq MUST release the hold, also when no decision record exists
- **AND** an update that leaves the proceeding in a running status MUST NOT change the hold
