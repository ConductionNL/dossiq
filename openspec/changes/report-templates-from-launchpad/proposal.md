# Case reports from launchpad become Dossiq report templates

## Why

Launchpad computed two case reports itself, from its `lib/Settings/reports.json`.
Ruben ruled that launchpad stops running a second report engine: each report
becomes a template of OpenRegister's engine in the app that owns the data it
reads. For these two, that app is Dossiq. The full mapping is launchpad's change
`report-definitions-to-templates`; story ConductionNL/launchpad#4749.

## What changes

`lib/Settings/register.d/40-launchpad-report-templates.json` seeds two templates
in OpenRegister's `report-templates` register:

- `dossiq-open-cases-by-handler`: cases without a final status, counted per
  assignee, of any age.
- `dossiq-cases-per-area`: cases started in the period (`startDate`), in total
  and per district. A case without a district counts in the total and in the
  group "No location", as launchpad's `noLocation`, and each area carries its
  share of the total (`emptyLabel` and `share`, ConductionNL/openregister#22266).

No schema changes, so the register version stays.
