## ADDED Requirements

### Requirement: La Frankendesk's My cases draws no row actions and no column-head filters
The frankendesk example set's my-caseload view MUST override `actions` to `[]`, `showEditAction`, `showCopyAction` and
`showDeleteAction` to `false` and `headerFilters` to `false`.

#### Scenario: The list of board DqCases
- GIVEN the frankendesk example set's overlay over the simple structure profile
- WHEN the my-caseload view of the Cases page is read
- THEN its overrides MUST carry `actions: []`, the three built-in toggles false and `headerFilters: false`
