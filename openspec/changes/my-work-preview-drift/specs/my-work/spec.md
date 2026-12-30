## MODIFIED Requirements

### Requirement: Personal-Workload Dashboard Widgets [MVP]

Independently of the My Work index, the system MUST provide Nextcloud dashboard
widgets that summarise the user's workload at a glance.

@e2e exclude NC dashboard widget IWidget PHP classes + Vue bundle loading;
covered by PHPUnit + smoke tests, not Playwright browser assertions.

#### Scenario: My Tasks / Overdue widgets
- GIVEN the Nextcloud dashboard is displayed
- THEN the Dossiq "Mijn werk" widget MUST summarise the user's open work in
  one widget, as the board `DqNextcloudDashboard` draws it: open cases on the
  user's name, open tasks with how many are late, cases in the user's queue
  and archive reviews, read from the same source as My Work
- AND late cases and tasks MUST be shown in red
- AND "Naar Mijn werk" MUST navigate into the app
