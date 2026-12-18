# The kvk set's closed cases give board LpTeamLead's processing times

## Why
Board kvk/LpTeamLead draws "Doorlooptijd per zaaktype" with seven case types (Inschrijving eenmanszaak 1,2, Wijziging
gegevens 2,0, Uitschrijving 2,3, Functionaris 3,1, Inschrijving bv via notaris 3,8, UBO-opgave 4,1, Buitenlandse
rechtspersoon 6,5 working days) and a figure "3,4 werkdagen doorlooptijd". The measured live page (report
20261202-1215) showed eight types with whole and half values up to 7,0, and 5,0. The closed cases used plain day
offsets, so their working days changed with the install weekday, and one case per type cannot give a value such as 1,2.

## What changes
Configuration only (example set `kvk`, no code):
- Every case closed in the past month starts on a pinned weekday (`{{date:-A@mon}}`) and ends on the matching weekday a
  fixed number of calendar days later. Its working days are then the same on every install day.
- 18 new closed cases (HR-2026-0330..0347) give each case type enough cases for the board's averages.
- Groenwerk's bv registration and continuation (HR-2026-0378/0379) close 35 days ago, so Voortzetting drops out of the
  past-month chart. Nordlicht's 2026 registration (HR-2026-0207) takes three days, so the 12-month average reads 3,4.

Nothing generic changes. The chart (launchpad bar-list, `avgWorkingHours` x 0,125, `breakdownClosedWithin` 1m) and the
figure (`summary.avgDays`) read the cases as before.
