# case-type-list-layout Specification

## Purpose
A case type carries the look of its own list: heading, count line, quick filters, add button, footer and a card under the list. The Cases page stays one generic page, and a municipality edits a case type's list where it edits the case type.

## Requirements

### Requirement: A case type carries the look of its own list (REQ-CTLL-2)

`caseType.x-index` SHALL accept, beside `columns`, `defaultSort` and
`searchFields`, the keys `title`, `countText`, `addLabel`, `footerNote`,
`breadcrumb`, `headerMeta`, `quickFilters` and `afterList`. While the Cases list
is narrowed to that case type it SHALL show them in place of the page's own.

#### Scenario: The complaints list reads as Complaints
@e2e exclude a declaration read; covered by tests/vitest/complaintsListLayout.spec.js ('heads the list Complaints and labels the add button Register a complaint', 'reads in Dutch too') (vitest); showing the keys while the list is narrowed is the Cases page's scope presentation in nextcloud-vue

- **GIVEN** the seeded complaint case type with its `x-index`
- **WHEN** you open the Cases list narrowed to that case type
- **THEN** the heading SHALL read Complaints and the add button Register a complaint
