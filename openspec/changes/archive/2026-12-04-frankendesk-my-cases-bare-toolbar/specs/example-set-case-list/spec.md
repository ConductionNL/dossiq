## ADDED Requirements

### Requirement: My cases draws no idle bulk band, view switch or Filter button
The frankendesk example set's `my-caseload` view SHALL hide the bulk band until a selection, the view switch
and the Filter button, as board DqCases draws none of them.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a reader opens My cases (`savedView=default:my-caseload`)
- THEN no bulk band, no view switch and no Filter button show above the table

#### Scenario: Selecting rows
- WHEN the reader selects a row
- THEN the bulk band appears with its actions
