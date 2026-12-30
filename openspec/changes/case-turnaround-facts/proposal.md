# Completed cases carry their turnaround and whether they were decided within the term

## Why

A dashboard outside dossiq (launchpad board LpManagement, the "Vergunningen deze maand" tiles) needs the average turnaround and the number of cases decided on time. A stat tile can average or count a stored field, but the case has no field for either, so the tiles have nothing to read.

## What changes

- The case schema gets two stored calculations, declared in `lib/Settings/register.d/99-case-turnaround-facts.json`: `turnaroundDays` (calendar days from `startDate` to `endDate`) and `decidedWithinTerm` (`endDate` on or before `deadline`).
- Both are empty while the case is open; `decidedWithinTerm` is also empty without a deadline.
- The case schema version moves to 1.98.0 so an existing instance re-imports the schema.

No PHP code changes: OpenRegister computes and stores the values on save (ADR-031, behaviour as schema declaration).

## Impact

Existing cases get the values when they are saved again, or after `occ openregister:rematerialise-calculations`.

Tracking: ConductionNL/dossiq#10846
