# La Frankendesk My cases: state tabs as underlined tabs

## Why
Board frankendesk/DqCases (v2 tricolore, design-system main) draws Open, Waiting on the organisation, Completed and All
as underlined tabs with count pills, on a row of their own above the segment switch, the filter selects and the search.

## What changes
Configuration only, in dossiq's frankendesk example set: the My cases saved view (`default:my-caseload`) sets
`quickFilterStyle: "tabs"` (nextcloud-vue #2667, schema 2.216.0) and `quickFilterPlacement: "row"`.

## Impact
Only the La Frankendesk example set. Needs a nextcloud-vue release carrying #2667 and the lock bump in the same PR.
