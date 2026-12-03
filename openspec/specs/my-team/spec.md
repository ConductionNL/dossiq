# my-team Specification

## Purpose
The team queue is the reader's team's queue: the reader's primary team comes from the organisation roles, and the queue opens on it.

## Requirements

### Requirement: The current user's primary team is read from the organisation roles

`GET /api/me/team` SHALL answer `{ groupId, name }` for the signed-in user only: the `ncGroupId` and `roleName` of the
organisation role, among those whose `ncGroupId` the user is a member of, that lies deepest in the `parentRoleId` tree,
the first by role name among equally deep ones. It SHALL answer `{ groupId: null, name: null }` when no role binds a
group of the user, and SHALL never answer another group of the user instead. It SHALL take no user or object id.

#### Scenario: Pieter

- **GIVEN** Pieter in `zuiddrecht-medewerkers` (Gemeente Zuiddrecht) and `zuiddrecht-woo-en-informatie` (Informatie en
  Woo, under Bedrijfsvoering)
- **THEN** his team is `zuiddrecht-woo-en-informatie`

### Requirement: The team queue opens on the reader's team

The team queue view SHALL filter on `assignedGroup: @myTeam`, which dossiq resolves through `GET /api/me/team`. The
filter SHALL show as a removable chip naming the team, and SHALL be absent for a reader in no team.

#### Scenario: DqTeamQueue

- **GIVEN** Pieter in Woo en informatie
- **WHEN** he opens Wachtrij
- **THEN** the list shows Woo en informatie's unassigned cases and the Active line reads "Team: Woo en informatie"

### Requirement: A team may include its sub-teams in its queue

An organisation role MAY set `queueIncludesSubTeams`. For a reader whose team is that role, the team queue SHALL hold
the role's own group and the group of every role whose parent chain reaches it. A role without the flag SHALL hold its
own group only. The team's name SHALL stay the role's own name.

#### Scenario: a team that includes its sub-teams
- GIVEN role "Team registratie" (group kvk-registratie, `queueIncludesSubTeams` true) with roles UBO-register and
  Deponeringen below it
- WHEN a member of kvk-registratie reads `GET /api/me/team`
- THEN `groupId` is kvk-registratie, `name` is "Team registratie" and `groupIds` is kvk-registratie, kvk-ubo-register,
  kvk-deponeringen

#### Scenario: a member of a sub-team
- GIVEN the same roles
- WHEN a member of kvk-ubo-register (only) reads `GET /api/me/team`
- THEN `groupIds` is kvk-ubo-register only

#### Scenario: no flag
- GIVEN a role tree without `queueIncludesSubTeams`
- WHEN any member reads `GET /api/me/team`
- THEN the answer is the same as before this change

#### Scenario: the kvk team queue
- GIVEN the `kvk` example set is installed
- WHEN sanne.verhoeven opens the Werkvoorraad
- THEN her team is "Team registratie" and its queue covers the groups of all 42 open cases
