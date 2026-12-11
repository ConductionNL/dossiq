# Iris Brouwer's paused UBO-opgave is past its deadline, as board kvk/LpTeamLead counts it

## Why
Board kvk/LpTeamLead draws Iris Brouwer in "Werkvoorraad per medewerker" as "1 | 6" (one of her six open cases past
its deadline) and its header says "Zes termijnen lopen deze week af, twee daarvan zijn al over tijd" with the figure
"6 termijnen deze week, 2 al over tijd". Live (report 20261203-1134) Iris reads 6 without an overdue case and only
HR-2026-0349 is late, so the team lead page counts one late case.

The board's own "Termijnen in gevaar" holds the same six cases; the only one of Iris's there that can be the late one
without adding a seventh case to "this week" is HR-2026-0410, the UBO-opgave of Nordlicht Handels GmbH whose clock
the board shows paused for 12 days ("klok gepauzeerd, 12 dagen").

## What changes
Configuration only (example set `kvk`, no code): HR-2026-0410 and its paused statutory term start on day -16 instead
of day -8, so the UBO-opgave term (P2W) ended on day -2; it entered "Wacht op aanvulling" on day -12 (waitingSince,
the term's pauzeStartDatum), so the clock has stood still for 12 days as the board says. Received day -16, in
behandeling day -14.

Result on the team lead page: Iris "1 | 6", two cases late (HR-2026-0349 and HR-2026-0410), still six deadlines up to
today + 7, still five terms paused.
