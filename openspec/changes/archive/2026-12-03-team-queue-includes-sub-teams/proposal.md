# A team's queue may include its sub-teams

## Why
The team queue (`@myTeam`, `GET /api/me/team`) holds the cases of the reader's own team group only. Some
organisations run one queue over several specialist teams: on board kvk/DqWorkQueue "Team registratie" shows 42 open
cases that sit with seven groups (registratie, UBO-register, kwaliteit, handhaving, juridische zaken, afscherming,
deponeringen). The case's group also drives its rights (the matrix keys on `assignedGroup`), so moving the cases into
one group is not an option. And the kvk set declared no organisation roles at all, so `/api/me/team` answered no team
and the Werkvoorraad listed and counted every open case.

## What changes
- Generic: an organisation role may set `queueIncludesSubTeams` (boolean, default false). A member's team then answers
  `groupIds` with its own group first and the group of every role below it (any depth). Names stay the teams' own.
  Without the flag nothing changes, so existing role trees (Zuiddrecht, La Frankendesk) read as before.
- `GET /api/me/team` `groupIds` and the reader's team cases (`ReaderTeamCases`) use those groups.
- Configuration, kvk example set: eight organisation roles. Team registratie (`kvk-registratie`,
  `queueIncludesSubTeams` true, team lead Ruud) with UBO-register, Kwaliteit Handelsregister, Handhaving
  Handelsregister, Juridische zaken, Afscherming en privacy and Deponeringen below it; Klantcontactcentrum (`kvk-kcc`)
  on its own. No `publicName`, so the cases' team label is unchanged.

## Impact
- organisatieRol schema 1.6.0 (fragment `register.d/98-organisation-role-queue-includes-sub-teams.json`).
- `PrimaryTeamService`, `MyTeamController`, `ReaderTeamCases`; no frontend change (the library already sends several
  groups as `assignedGroup[]`).
