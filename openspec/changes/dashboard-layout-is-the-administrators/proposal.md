# Proposal: dashboard-layout-is-the-administrators

## Why

REQ-DASH-030 (a reader keeps their own arrangement of a dashboard) and REQ-DASH-031 (a reader adds two
lists through the add-widget modal) were never retired after Ruben's decision of 18 Oct 2026: no dossiq
page has `userLayout` or an in-page Edit, because a page's layout is the administrator's, changed through
buildiq and the same for every reader (manifest Dashboard `_layoutNote`). The e2e file asserting both,
`tests/e2e/a-dashboard-the-reader-arranges.spec.ts`, was red 2/2 on every live run (live-launchpad-1,
29 Nov 2026 20:13Z).

The coordinator decided on 29 Nov 2026 21:45Z (option (a), delegated by Ruben): an openspec change
removes REQ-DASH-030, moves REQ-DASH-031's presets to the administrator's buildiq palette, and retires the
e2e file.

## What changes

- REQ-DASH-030 is REMOVED.
- REQ-DASH-031 is MODIFIED: the presets in the Dashboard's `config.userWidgets` are offered to the
  administrator in the "Add widget" dialog under the buildiq button. That dialog is nextcloud-vue's
  (change `buildiq-adds-page-presets`, ConductionNL/nextcloud-vue#2525).
- REQ-DASH-029 is MODIFIED only in who adds the list and where its e2e would live.
- `tests/e2e/a-dashboard-the-reader-arranges.spec.ts` is deleted.
- The Dashboard's `_userWidgetsNote` says who is offered the presets.

## Impact

No behaviour a reader has today changes. The presets stay declared as they are; the administrator gets
them once dossiq runs on the nextcloud-vue release carrying #2525.

## Screens

dossiq/DqDashboard (unchanged: the board draws no reader Add widget or Edit).
