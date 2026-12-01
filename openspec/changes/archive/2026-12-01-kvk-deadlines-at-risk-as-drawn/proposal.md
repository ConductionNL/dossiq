# The KvK set puts the board's six cases in "Termijnen in gevaar"

## Why

Board kvk/LpTeamLead lists six deadlines at risk for Ruud Hofstede: HR-2026-0349 (22 dagen te laat), 0409 (vandaag),
0412 (afspraak vandaag), 0380 (3 dagen), 0399 (4 dagen) and 0410 (klok gepauzeerd). Launchpad's widget lists open
cases with `deadline <= today + 7 days`. A case's deadline is `startDate` plus its case type's `processingDeadline`,
so with the set's start dates only four cases qualified (0409, 0380, 0399 and 0393, which the board does not list).

## What changes

Configuration only, in Dossiq's part of the `kvk` example set: five start dates move (offsets, no absolute dates).

| Case | Type (term) | startDate | Deadline |
| --- | --- | --- | --- |
| HR-2026-0349 | deponering jaarrekening (P12M) | -333 -> -387 | 22 days late |
| HR-2026-0409 | afscherming adres (P1D) | 0 -> -1 | today |
| HR-2026-0412 | inschrijving eenmanszaak (datumIngang + 7 days, Hrw 20) | datumIngang +1 -> -7 | today (the 11:00 counter appointment) |
| HR-2026-0410 | UBO-opgave (P2W) | -6 -> -8 | in 6 days |
| HR-2026-0393 | wijziging gegevens (P2W) | -8 -> -6 | in 8 days, out of the list |

Sanne's "Termijn deze week" then holds 0412 and 0380 (the board's two deadlines this week), and 0412 reaches her
"Vandaag eerst" (deadline today), as board kvk/LpStart draws it.
