# The kvk team lead reads the appeals of his sub-team, and HR-2026-0401 falls on the board's date

## Why
Board kvk/LpTeamLead counts 42 open cases for team registratie; Ruud Hofstede's queue showed 40. The two missing are
the appeals BR-2026-0031 and BR-2026-0034 (case type beroep, group kvk-juridische-zaken). Team registratie's queue
includes its sub-teams (`queueIncludesSubTeams`), but reading a case comes from the handling team rules: every
handelsregister case type names team registratie in `handling.teams`, the generic bezwaar-beroep package names none.
Measured on the KvK stack (3 Dec 09:45Z): as admin BR-2026-0031 is open and visible, as ruud.hofstede it is not.

Boards kvk/Dashboard and kvk/LpStart list Sanne Verhoeven's work by deadline with HR-2026-0401 (Uitschrijving vof,
Groenwerk) third, after HR-2026-0412 and HR-2026-0380 and before HR-2026-0393 (Dashboard's fourth row, waiting on the
entrepreneur). Live (3 Dec) 0401 fell due on day +12, behind 0393 (+8), 0396 and 0403 (+10).

## What changes
Configuration only (example set `kvk`, no code):
- a set change appends team registratie (`{{cast:registratie.gid}}`) to `handling.teams` of the beroep case type, as
  zuiddrecht's woo handling team change does; the save re-projects the handling team rules (CaseTeamAccessListener)
  and removing the set takes it off. The shipped package stays as it is.
- HR-2026-0401's startDate moves from day -2 to day -6 (deadline +8, P2W), and HR-2026-0393's startDate and its paused
  term from day -6 to day -5 (deadline +9). The set's rule stands: startDate is chosen so the computed deadline falls
  where the board wants it. Both stay outside "termijnen deze week" (deadline <= today + 7), so Sanne keeps two.

The fourth row differs between the two boards (Dashboard: the waiting 0393; LpStart: 0414); that is widget config,
not data, and is left to the board lanes.
