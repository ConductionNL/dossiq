# The consultation report as a report template

## Why

Dossiq computes its two advice request reports in its own code: `ConsultationReportController`, `Service/Consultation/ConsultationReports` and `ConsultationTerms`, behind `/api/consultations/due-soon` and `/api/consultations/bottlenecks`. OpenRegister's report engine lists rows, counts under a condition and groups, so the figures can be a template that the engine computes, exports and schedules (ConductionNL/dossiq#10439, epic ConductionNL/.github#1208).

## What changes

- Dossiq ships the report template `consultation` as a seed object in OpenRegister's `report-templates` register (`lib/Settings/register.d/99-consultation-report-template.json`). It has a row list of the waiting requests due in the period, the requests per advisory body, and the late requests per advisory body.
- The period is the render's own. The due-soon list takes the deadline as its date, so a render for today until today plus the warning offset gives the old list. The per-body sections take the creation date, so a render for the last 30 days gives the old window.
- A parity test compares the template's figures with the old code's output on one fixture.
- A follow-up story points the screen and routes at the engine and removes the old classes (the second half of the split named in the story).

## Deliberate differences

1. **The warning offset and the 30-day window are the caller's period.** The old code reads the offset from the setting `consultation_warning_offset_days` and fixes the window at 30 days. The engine has no setting-driven date offset, so whoever renders passes the period.
2. **Share and flag.** The old report gives each body's late share and whether it passes the threshold setting. The template gives the counts; the share and the flag wait on an engine option for the share of a conditional count against a threshold.
3. **Task store.** Where `advice_store` names the task store, the old code reads consultations from tasks. The template reads the `consultation` schema only; the task store waits on the move of the advice requests onto tasks.
4. **Closing day.** The old code compares calendar days; the engine compares `closedAt` with the deadline as stored, so an answer on the deadline day itself counts as on time in both only when `closedAt` carries no later time of day.

## Impact

No schema changes. A new register.d fragment forces the re-import by itself, so the register version stays. The routes and the screen do not change in this change.
