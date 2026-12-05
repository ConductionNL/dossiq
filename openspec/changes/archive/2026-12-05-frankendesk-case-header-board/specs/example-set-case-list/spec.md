## ADDED Requirements

### Requirement: The La Frankendesk set draws the case page header as board DqCase
The frankendesk example set MUST configure the case page header with the breadcrumb above, plain facts (number, step
progress, handler), the record's description as the line under the name, the actions under that line and edit in
the menu.

#### Scenario: The onboarding case
- GIVEN the frankendesk example set is loaded
- WHEN a reader opens case 2026-0412
- THEN the header reads "2026-0412 · stap 2 van 5 · behandelaar Inês Carvalho" above the name and the actions sit under the description line
