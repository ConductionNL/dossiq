# My work: drop the dashboard preview scenario

## Why
The scenario "Dashboard preview panel" in the my-work spec names `src/views/dashboard/MyWorkPreview.vue`, which no longer exists. The dashboard summary is the "Mijn werk" widget (`lib/Dashboard/MyOpenWorkWidget.php`), and the scenario "My Tasks / Overdue widgets" already describes it. The preview scenario repeats it and points at a removed file.

## What changes
- The scenario "Dashboard preview panel" is removed from the requirement "Personal-Workload Dashboard Widgets".
- The implementation note that lists the dashboard widgets names the widgets that exist, without the removed file and the two retired widgets.

Story: ConductionNL/dossiq#10792
