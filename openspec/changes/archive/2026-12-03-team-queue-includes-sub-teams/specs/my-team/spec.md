## ADDED Requirements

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
