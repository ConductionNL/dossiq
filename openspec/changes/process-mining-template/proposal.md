# Process mining figures as a report template

## Why

Dossiq computes its process mining figures in its own code: `ProcessMiningController`, 17 classes under `lib/Service/ProcessMining/` and the route `/api/reports/process-mining`, about 3,500 lines. OpenRegister's report engine now reads a status field's history (`statusHistory`), computes medians and percentiles, and buckets date differences. So the figures can be a template that the engine computes, exports and schedules, and the app stops carrying report code (ConductionNL/dossiq#10441, epic ConductionNL/.github#1208).

## What changes

- Dossiq ships the report template `process-mining` as a seed object in OpenRegister's `report-templates` register (`lib/Settings/register.d/99-process-mining-report-template.json`). It has sections for the time per status, the visits per status, the transitions, the weekly throughput and the throughput time (mean, median and P90). The case type is a run-time parameter and the period is the render's own period, so one template serves every case type, as the old per-case-type grouping did.
- A parity test compares the template's figures with the current code's output on one fixture.
- A follow-up story points the screen, the route, the csv export and the schedules at the engine and removes the old classes. That is the second half of the split named in the story.

## Deliberate differences

The engine does not reproduce everything the current code does. Each difference below is either accepted or waits on an engine story:

1. **Source of the history.** The current code reads `statusRecord` objects. The engine reads the audit trail of the case's `status` field. They agree when every status change writes both, which `CaseMoveLedger` does for moves through the app. A status set by an import without a `statusRecord` is counted by the engine and not by the old code.
2. **The current status.** The old code counts an open case's current status up to now, and a closed case's last status up to its `endDate`. The engine counts only finished visits. Waits on an engine option.
3. **Median and P90 per status.** The old code gives a nearest-rank median and P90 per status. The engine's status history metrics are count, avg, sum, min and max. Waits on an engine story. The throughput time per case does get a median and P90, interpolated as PERCENTILE.INC does, where the old code takes the nearest rank.
4. **Rework.** The old code flags a transition into a status the case had visited before. The engine counts transitions but has no rework flag. Waits on an engine story.
5. **Bottleneck score and working clock.** The score (median hours times visits) and the working-hours clock have no engine equivalent yet. They stay out of the template until the engine has them.

## Impact

- No schema changes. A new register.d fragment forces the re-import by itself (register.d README), so the register version stays.
- The route and the screen do not change in this change.
