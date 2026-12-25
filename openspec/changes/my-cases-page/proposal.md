# Mijn zaken: my cases, my team and today's tasks on one page

## Why

The conduction-Shell board draws a Mijn zaken page: the reader's own cases in a plain list, status tabs with their counts, the team's workload and today's tasks beside it. Dossiq has no such page. Its menu leads to the generic case list, which carries filters, saved views and bulk actions the board does not draw. Tracked in ConductionNL/dossiq#10350.

## What changes

- A new index page `MyCases` at `/my-cases`, declared in `src/manifest.d/90-my-cases.json`. Configuration only, over existing widgets.
- The list is fixed to cases assigned to the reader (`assignee: @me`), five columns: case (title with its number under it), requester, status, deadline, case handler.
- Four quick filters with counts: Open, Waiting on the applicant, Closed, All.
- A side panel with the team's workload (the `team-workload` card the team queue already uses) and the reader's tasks (the library `tasks` card).
- An eyebrow over the title and a counted subtitle.

## Out of scope

- The menu entries with counts and the team caption: ConductionNL/dossiq#10351.
- Pointing the demo measurement at this page: ConductionNL/workspace-demo#385.
- A tasks card limited to tasks due today, with its own empty-state title: the library `tasks` card has no such option yet; a nextcloud-vue story if the board needs it exactly.

## ADRs

ADR-037 (manifest fragments), ADR-022 (OpenRegister abstractions), the app rule that pages are manifest configuration.
