# Proposal: kvk-team-caseload

## Summary

Board kvk/LpTeamLead draws team registratie Utrecht with 42 open cases: Yusuf Demir 9, Sanne Verhoeven 7, Iris Brouwer
6, Petra Kwakman 5, Marco Hendriks 4, Lotte de Graaf 3, Noor El Idrissi 2, Thomas Akkerman 2 and 4 not yet assigned.
Dossiq's part of the `kvk` example set had 13 open cases, so the team lead's workload chart and KPI row showed a
different team. The fragment now carries 29 more open cases on the Handelsregister and appeal (beroep) case types, spread
over the cast as the board draws it, and HR-2026-0380 (Wijziging functionaris, Stichting Buurtkracht Oost) is Sanne's
with its term three days after the seed day, as in the board's at-risk deadlines.

## Scope

`lib/Settings/example-sets/kvk.json` only, and a unit test. No code: the workload chart, the deadline and the cases list
are generic and exist. All companies are fictional, all dates are offsets from the install day.

## Out of scope

Display names in the workload chart (nextcloud-vue CnChartWidget `groupBy.users`, launchpad config), news items and
presence (kvk-demo seed, openregister cast).
