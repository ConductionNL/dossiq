# La Frankendesk My cases draws no view switch

## Why
Board frankendesk/DqCases draws no view switch. Measured on 4 Dec (report frankendesk/20261204-0722) the live
page still draws one: the table segment and three disabled segments (cards, board, map). The `viewModes: ["table"]`
override of #8125 leaves one mode the page can open, but in the board look nextcloud-vue also lists the modes a
page cannot open, as disabled segments, unless `viewSwitch` names the segments.

## What changes
The frankendesk example set's `my-caseload` view also overrides `viewSwitch: ["table"]` (a nextcloud-vue
saved-view override key). Configuration only: the page's own config, and every other set, are unchanged.
