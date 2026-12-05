# The Voorbeeldzaken set seeds the Wdto note's route without its stages

## Why
The ministry demo build (workspace-demo setup `ministry`) fails its example-set check three times in a row: the five
decidiq `decision-stage` objects the set seeds for MVZ-2026-4021 are created (OpenRegister answers each write with an
id) and then not found on read-back, without a read error. No other object of the set is affected. Every measurement of
the ministry boards is blocked by it. Ruben (5 Dec): if the cause is not fixable fast, drop the five seeded stages so
the ministry builds and board DqNota can be judged, and fix the cause in a later change.

## What changes
- `lib/Settings/example-sets/voorbeeldzaken.json` no longer seeds `mvz-nota-wdto-stap-1..5`. The approval route
  template (five steps) and Wouter's and Daan's approval actions stay.
- The Parafen scenario for the Wdto note is deferred: until the stages can be seeded, the note answers `routed: false`
  and the card says so.

## Not in scope
The cause (a stage row that is written and then gone). Suspected: the system-write transaction OpenRegister opens for
every example-set save is rolled back on PostgreSQL after a caught failed query in a decidiq decision-stage listener.
Tracked as a follow-up for decidiq/OpenRegister.

## Follow-up (task 3, 5 Dec)
The cause was OpenRegister's, not decidiq's: the inverse-relation write of a stage's `decision` reads a table that does not
exist (the `Decision` identifier resolves to dossiq's own schema when dossiq is enabled first), and on PostgreSQL that
failed statement rolls back the stage's save. openregister#11888 stops sending it. The stages are seeded again; the
ministry needs an OpenRegister pin that contains #11888.
