# procesanalyse-access

## Why

Live on the Zuiddrecht set (live-dossiq-4, 6 Dec 2026 23:27Z), the Procesanalyse page is blank for a user outside
`controllers`/`beheerders`: both of its reports (`GET /api/reports/process-mining` and `GET /api/complaints/patterns`)
answer 403, every card is hidden, and the page says nothing. Board DqProcessAnalysis draws the Woo-coordinator
(Pieter Jansen) reading the page, and the page's own bottleneck notice already goes to the coordinator.

Decided under the delegation (FINISH-ORDER.md DECISIONS 2026-12-06T23:35:28Z): both. The page always states a
refusal sentence when its reports refuse the reader, never a blank page, and the coordinator role gets READ on the
two Procesanalyse reports. Read-only; no write right widens; reversible by reverting the PR.

## What changes

- `ReportingAudience::PROCESS_ANALYSIS_GROUPS` = the reporting audience plus `dossiq-coordinators`, with
  `isInProcessAnalysisAudience()`. `ProcessMiningController` gates on it; `ComplaintPatternsController` asks it
  instead of the wider reporting audience. Every other fleet-wide report (deadlines, lead time, processing time,
  ending first) keeps the reporting audience unchanged.
- A refused caller reads `Process analysis covers every case, so it is for the controller, beheerder and coordinator roles.`
- The page's 18 cards declare `dossiq-coordinators` beside the three roles, so the visibility endpoint opens them for
  a coordinator. A banner `pm-refused` states the refusal sentence when the first card is not visible to the reader;
  the Download header action shows only when it is.
- `RoleActs`: `dossiq-coordinators` also allows `read-process-analytics`, so the roles screen says so.

The Woo-coordinator is a coordinator: the Zuiddrecht set already puts Pieter in `dossiq-coordinators`; no new group.
