## ADDED Requirements

### Requirement: My cases draws no disabled view segments
The frankendesk example set's `my-caseload` view SHALL name the table as the only view switch segment, so the
board look draws no switch with disabled cards, board and map segments.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a reader opens My cases (`savedView=default:my-caseload`)
- THEN no view switch shows above the table, neither enabled nor disabled segments
