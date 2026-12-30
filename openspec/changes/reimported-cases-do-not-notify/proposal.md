# Re-imported cases do not notify their handlers

## Why
A resync or backfill of thousands of Jira or GitHub cases must not flood handlers and applicants with notifications. OpenRegister lets a flow declare that its writes are quiet (ConductionNL/openregister#20690) and reports it as `isQuiet()` on the object event.

## What changes
- `QuietWrite` (already on main, from quiet-resync-notifies-nobody) reads that flag, duck-typed, so an older OpenRegister keeps every event audible.
- The listeners that tell a person something skip a quiet event. Main already covers the acknowledgement on create and the message templates sent on a case moment; this change adds the mandatory advice request on receipt.
- Listeners that derive data (deadlines, access, KPIs, timeline) are unchanged and still run.
- The declarative `caseAssigned` notification is skipped by OpenRegister's own notification listener for a quiet event.
