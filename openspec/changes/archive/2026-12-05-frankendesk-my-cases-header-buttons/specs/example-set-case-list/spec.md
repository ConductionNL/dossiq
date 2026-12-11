## ADDED Requirements

### Requirement: My cases draws Export and New case beside the title
The frankendesk example set's `my-caseload` view SHALL declare the header buttons of board DqCases: an export
button labelled Export with the upload icon, and the add button as the primary button.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens My cases (`savedView=default:my-caseload`)
- THEN Exporteren and Nieuwe zaak show beside the title
- AND no Downloaden button and no Acties menu show
