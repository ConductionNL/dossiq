# La Frankendesk's My cases without a row actions column or column-head filters

## Why
compdiff frankendesk 20261205-0545 (board DqCases): the live list draws a "..." row actions column and a filter button
on every column head; the board draws neither. Its header reads Kolommen, Exporteren, Nieuwe zaak; live drew Exporteren
first.

## What changes
Configuration only, in `lib/Settings/example-sets/frankendesk.json` (the my-caseload view's `overrides`): `actions: []`,
`showEditAction`, `showCopyAction`, `showDeleteAction` false and `headerFilters: false`. These override keys and the
column chooser's place before Export under the board look come from nextcloud-vue #2821 (dev release, lock bumped).
Other case-list views and other example sets are unchanged.
