## ADDED Requirements

### Requirement: La Frankendesk's My cases draws the Status and Sortering selects
The frankendesk example set's my-caseload view MUST declare, after its case type filter select, a `quickFilters`
select labelled Status and a `sort` select labelled Sort with the one option Deadline.

#### Scenario: The toolbar of board DqCases
- GIVEN the frankendesk example set's overlay over the simple structure profile
- WHEN the my-caseload view of the Cases page is read
- THEN its `filterSelects` MUST be the case type select, `{ kind: 'quickFilters', label: 'Status' }` and
  `{ kind: 'sort', label: 'Sort', options: [{ value: 'deadline', label: 'Deadline' }] }`
- AND Status, Sort and Deadline MUST have Dutch translations in Dossiq's catalogue
