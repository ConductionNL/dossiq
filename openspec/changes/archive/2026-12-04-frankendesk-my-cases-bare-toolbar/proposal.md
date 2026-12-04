# La Frankendesk My cases draws the board's bare toolbar

## Why
Board frankendesk/DqCases draws, under the state tabs, one row: the segment switch, the selects and the
search. Measured on 4 Dec (report frankendesk/20261204-0636) the live page adds the bulk band before any
selection, a row with the Filter button and the view switch (table, cards, board, map): two extra toolbars.

## What changes
The frankendesk example set's `my-caseload` view overrides `bulkBandAlways: false`, `viewModes: ["table"]`
and `sidebar: { enabled: false }` (nextcloud-vue saved-view override keys). Configuration only: the page's
own config, and every other set, are unchanged.
