# The processing-time summary gives its average to one decimal

## Why
A dashboard figure such as "3,4 werkdagen doorlooptijd" reads `summary.avgDays` of `/api/doorlooptijd/metrics`. That
average is rounded to a whole number before it leaves the server, so a page that formats it with one decimal can only
ever show 3,0, 4,0 and so on. The KvK team lead page (board kvk/LpTeamLead) shows 3,4; the live page shows 3,0 although
its cases average 116 / 34 = 3,41 calendar days.

## What changes
- `summary.avgDaysDecimal` (new, additive): the same average as `avgDays` (calendar days of the cases closed in the past
  12 months), rounded to one decimal; null when no case closed.
- `summary.avgDays` keeps its whole-number value, so every page reading it today shows exactly what it showed before.

Generic: any page or widget that wants the fraction reads the new field. KvK uses it by pointing its launchpad figure
(`valueField`) at `summary.avgDaysDecimal` in launchpad's kvk board seed; Zuiddrecht and La Frankendesk do not change.
