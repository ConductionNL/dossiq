## ADDED Requirements

### Requirement: My cases draws Kolommen and Exporteren as text buttons
The frankendesk example set's `my-caseload` view SHALL declare, beside the title and in this order, the column chooser
and the export button as text buttons (variant tertiary) and the add button as the primary button.

#### Scenario: Opening My cases
- GIVEN the frankendesk example set is installed
- WHEN a Dutch reader opens My cases (`savedView=default:my-caseload`)
- THEN Kolommen, Exporteren and Nieuwe zaak show beside the title in that order
- AND Kolommen and Exporteren are text buttons without a border
- AND Kolommen opens a menu with one checkbox per column of the list
