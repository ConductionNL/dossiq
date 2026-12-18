# A policy dossier case type, and the Wdto as one in the voorbeeldzaken set

## Why
Board `rijkshuisstijl/DqDossier` draws a dossier page: Beleidsdossier DOS-2026-014 on the Wdto, in
phase 3 of 6 (Verkenning, Hoofdlijnen, Internetconsultatie, Advies Raad van State, Tweede Kamer,
Eerste Kamer), with the trajectory's notes, Kamervragen, documents, notes and parties. The
voorbeeldzaken set has no dossier: the measurement lands on the nota MVZ-2026-4021, a different page.

## What changes
- New package `beleidsdossier` (`lib/Settings/packages/beleidsdossier/`): one generic case type for
  the dossier of a policy or legislative trajectory, six phases with step progress, two final
  statuses off the main path (In werking getreden, Ingetrokken), roles owner / commissioner / legal
  adviser / party involved, fields beleidsterrein, opdrachtgever, beoogde inwerkingtreding,
  rubricering, and tabs labelled as the board (Overzicht, Documenten, Nota's en Kamervragen,
  Notities, Betrokkenen, Verloop). Installed on request.
- `voorbeeldzaken.json`: the dossier DOS-2026-014 with its parties and a change relating it to the
  hoofdlijnennota and both Wdto Kamervragen.
- No code changes: a package is configuration, read by the existing package installer.
