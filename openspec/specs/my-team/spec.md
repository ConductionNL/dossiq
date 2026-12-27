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
@e2e exclude covered by tests/Unit/Service/Team/PrimaryTeamServiceTest.php::testTheTeamIsTheDeepestRoleThatBindsAGroupOfTheUser (phpunit)

- **GIVEN** Pieter in `zuiddrecht-medewerkers` (Gemeente Zuiddrecht) and `zuiddrecht-woo-en-informatie` (Informatie en
  Woo, under Bedrijfsvoering)
- **THEN** his team is `zuiddrecht-woo-en-informatie`

### Requirement: The team queue opens on the reader's team

The team queue view SHALL filter on `assignedGroup: @myTeam`, which dossiq resolves through `GET /api/me/team`. The
filter SHALL show as a removable chip naming the team, and SHALL be absent for a reader in no team.

#### Scenario: DqTeamQueue
@e2e exclude covered by tests/Unit/Settings/ZuiddrechtWooTeamQueueTest.php::testTheWooTeamHasThreeUnassignedRequests and tests/vitest/myTeamQueue.spec.js::filters on the reader's team and tests/vitest/myTeamQueue.spec.js::names every team in the count line (phpunit, vitest)

- **GIVEN** Pieter in Woo en informatie
- **WHEN** he opens Wachtrij
- **THEN** the list shows Woo en informatie's unassigned cases and the Active line reads "Team: Woo en informatie"

### Requirement: A team may include its sub-teams in its queue

An organisation role MAY set `queueIncludesSubTeams`. For a reader whose team is that role, the team queue SHALL hold
the role's own group and the group of every role whose parent chain reaches it. A role without the flag SHALL hold its
own group only. The team's name SHALL stay the role's own name.

#### Scenario: a team that includes its sub-teams
@e2e exclude covered by tests/Unit/Service/Team/PrimaryTeamServiceTest.php::testATeamMayIncludeItsSubTeamsInItsQueue and tests/Unit/Controller/MyTeamControllerTest.php::testATeamWithSubTeamsAnswersTheirGroups (phpunit)
- GIVEN role "Team registratie" (group kvk-registratie, `queueIncludesSubTeams` true) with roles UBO-register and
  Deponeringen below it
- WHEN a member of kvk-registratie reads `GET /api/me/team`
- THEN `groupId` is kvk-registratie, `name` is "Team registratie" and `groupIds` is kvk-registratie, kvk-ubo-register,
  kvk-deponeringen

#### Scenario: a member of a sub-team
@e2e exclude covered by tests/Unit/Settings/KvkTeamQueueTest.php::testASubTeamMemberKeepsTheSubTeam (phpunit)
- GIVEN the same roles
- WHEN a member of kvk-ubo-register (only) reads `GET /api/me/team`
- THEN `groupIds` is kvk-ubo-register only

#### Scenario: no flag
@e2e exclude covered by tests/Unit/Service/Team/PrimaryTeamServiceTest.php::testATeamMayIncludeItsSubTeamsInItsQueue (phpunit)
- GIVEN a role tree without `queueIncludesSubTeams`
- WHEN any member reads `GET /api/me/team`
- THEN the answer is the same as before this change

#### Scenario: the kvk team queue
@e2e exclude covered by tests/Unit/Settings/KvkTeamQueueTest.php::testTeamRegistratieQueueHoldsAllFortyTwoOpenCases (phpunit)
- GIVEN the `kvk` example set is installed
- WHEN sanne.verhoeven opens the Werkvoorraad
- THEN her team is "Team registratie" and its queue covers the groups of all 42 open cases

### Requirement: A flow step can name an organisation role

Dossiq SHALL contribute the `role` principal type to OpenRegister's flow engine (`IPrincipalResolver`, registered on
`RegisterPrincipalResolversEvent`), so a step's performer may be `{type: 'role', id}`. The id SHALL be an organisation
role's object id or its `roleName`, a name matched without regard to case, so two spellings of one role are one role.
The reference SHALL resolve to the users in the matching roles' `ncGroupId` groups at the moment it is asked, never to a
stored list, so whoever holds the role now may answer. A role bound to `admin` or to no group, an unknown role and an
instance without a configured role schema SHALL resolve to nobody. The roles SHALL be read regardless of the caller, as
a task is also created from a background job; only user ids leave the resolver.

#### Scenario: Afdelingshoofd
@e2e exclude covered by tests/Unit/Flow/OrganisationRolePrincipalResolverTest.php::testANameResolvesEverySpellingToItsGroupsMembers and tests/Unit/Flow/OrganisationRolePrincipalResolverTest.php::testTheRoleIsReResolvedAfterAMembershipChange (phpunit)

- **GIVEN** the roles `Afdelingshoofd` (group `afdelingshoofden`: Wouter, Annemiek) and `afdelingshoofd` (group
  `hoofden-oud`: Annemiek, Daan)
- **WHEN** a step names `{type: 'role', id: 'Afdelingshoofd'}`
- **THEN** Annemiek, Daan and Wouter may answer it
- **AND** when Wouter leaves `afdelingshoofden`, he may not answer it any more
