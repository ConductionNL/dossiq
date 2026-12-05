# La Frankendesk's My cases draws the board's Status and Sortering selects

## Why
compdiff frankendesk 20261205-0545 (board DqCases): the toolbar row draws 5 controls, the board 7. After "Zaaktype:
Alle" the board draws "Status: Open" (the state tab in force) and "Sortering: Termijn" (the order).

## What changes
Configuration only, in `lib/Settings/example-sets/frankendesk.json` (the my-caseload view's `overrides.filterSelects`):
after the case type entry, `{ kind: 'quickFilters', label: 'Status' }` and `{ kind: 'sort', label: 'Sort', options:
[{ value: 'deadline', label: 'Deadline' }] }`. The kinds come from nextcloud-vue #2823 (dev release, lock bumped). The
English source string Sort gets its Dutch Sortering. Other views and other example sets are unchanged.
