# The lead time per case type can count only recently closed cases

## Why
The lead-time chart on a team page ("Doorlooptijd per zaaktype", footnote "afgesloten in de afgelopen maand") reads
`caseTypeBreakdown` from `GET /apps/dossiq/api/doorlooptijd/metrics?period=1m`. The breakdown ignores `period`: it
averages every closed case ever, so one long case closed a year and a half ago sets a bar of 126,0 working days
(kvk board LpTeamLead wants averages of 1,2 to 6,5 for the cases closed in the past month).

## What changes
- New optional query parameter `breakdownClosedWithin` on the metrics endpoint: `<n>m` (months) or `<n>d` (days).
  When set, `caseTypeBreakdown` counts only closed cases whose end date is on or after today minus that window.
  A malformed value is refused with 400.
- Without the parameter nothing changes: every closed case counts, as today. `period` keeps its meaning for the
  compliance series; the other figures are untouched.
- Generic: any dashboard widget can pass the window. The KvK demo sets it in launchpad's kvk board seed
  (`"breakdownClosedWithin": "1m"`); Zuiddrecht and other sets keep the old behaviour.
