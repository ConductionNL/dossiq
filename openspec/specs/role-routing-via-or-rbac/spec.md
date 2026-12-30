# role-routing-via-or-rbac Specification

## Purpose
Route case work by role through OpenRegister's group authorisation. A role type names its Nextcloud group, and publishing and transitions enforce it.

## Requirements

### Requirement: roleType Schema Carries an ncGroupId Bridge Field

The `roleType` schema in `dossiq_register.json` MUST include a nullable
`ncGroupId` string property that binds a dossiq role to a Nextcloud group id,
the canonical OR RBAC role identifier. A null/empty `ncGroupId` means the role is
unmapped and imposes no group restriction (open to all authenticated users),
matching the pre-migration default.

#### Scenario: roleType declares ncGroupId

@e2e exclude covered by tests/Unit/Settings/RoleTypeNcGroupIdDeclarationTest.php::testRoleTypeDeclaresNcGroupIdAsNullableString and testRoleEditorExposesNcGroupId (phpunit)

- GIVEN the `roleType` schema in `dossiq_register.json`
- WHEN its `properties` are inspected
- THEN `ncGroupId` MUST be declared as a nullable string
- AND the admin roleType editor MUST expose an editable "NC Group ID" field
  bound to it

@e2e exclude covered by tests/Unit/Settings/RoleTypeNcGroupIdSchemaTest.php::testRoleTypeDeclaresNcGroupIdAsANullableString and tests/Unit/Settings/RoleTypeNcGroupIdSchemaTest.php::testTheRoleTypeDetailPageExposesNcGroupId (phpunit)

---

### Requirement: Publish Resolves Roles to Group Authorization on Transitions

`WorkflowDefinitionService::publish()` MUST resolve each transition's assignee
role (`assigneeRole` / `allowedRoles` / `routingRule`) to its `roleType.ncGroupId`
and write the resolved literal NC group id(s) into that transition's
`authorization` list before freezing the published (immutable) definition. A
transition whose role maps to no group MUST carry no `authorization` entry.

#### Scenario: Published transition carries resolved group ids

- GIVEN a draft workflowTemplate whose transition references roleType
  `rt-vergunningverlener` with `ncGroupId: "vergunningverleners"`
- WHEN the definition is published
- THEN the published transition's `authorization` list MUST contain
  `"vergunningverleners"`

#### Scenario: Unmapped role leaves the transition open

- GIVEN a draft transition whose roleType has `ncGroupId: null`
- WHEN the definition is published
- THEN the published transition MUST NOT carry an `authorization` key
- AND the transition MUST remain executable by any authenticated user

---

### Requirement: Transition Execution Enforces the OR Group Authorization

`StatusTransitionService::execute()` MUST enforce a transition's resolved
`authorization` group list using OpenRegister's single trusted membership check
(`IGroupManager`), with the same semantics as OR's
`PermissionHandler::isTransitionAuthorized`: an empty/absent list is open, an
anonymous caller is denied, admins bypass, otherwise the caller MUST belong to at
least one listed group. Dossiq MUST NOT use a bespoke role-resolution scheme to
make this group decision.

#### Scenario: Unauthorized group is rejected
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceEnforcementTest.php::testOutsiderIsRefusedAndTheCaseIsNotSaved (phpunit)

- GIVEN a published transition with `authorization: ["vergunningverleners"]`
- AND user "jan" is NOT in group `vergunningverleners`
- WHEN "jan" attempts to execute the transition
- THEN the execution MUST be rejected (`transition_unauthorized`)

#### Scenario: Authorized group passes
@e2e exclude covered by tests/Unit/Service/StatusTransitionServiceEnforcementTest.php::testMemberMovesTheCaseAndItsActionsAreDispatched (phpunit)

- GIVEN the same transition
- AND user "piet" IS in group `vergunningverleners`
- WHEN "piet" executes the transition
- THEN the group gate MUST pass and execution proceeds to guard evaluation

#### Scenario: Empty authorization is open and admins bypass
@e2e exclude covered by tests/Unit/Service/StatusTransitionGroupAuthTest.php::testEmptyAuthorizationIsOpen (phpunit)

- GIVEN a transition with an empty or absent `authorization` list
- WHEN any authenticated user executes it
- THEN the group gate MUST pass
- AND a member of the `admin` group MUST pass even a non-empty gate

---

### Requirement: KpiCacheInvalidationListener Makes No Access Decisions

`KpiCacheInvalidationListener` MUST listen only on `OCA\OpenRegister\Event\*`
classes, MUST NOT call `IGroupManager::isInGroup()` (or any access check), and
MUST NOT write to a parallel audit or permission store. Its IUserSession use MUST
be limited to keying the per-user KPI cache version.

#### Scenario: Listener fires without an access check
@e2e exclude covered by tests/Unit/Listener/KpiCacheInvalidationListenerTest.php::testAnObjectChangeInvalidatesTheKpiCacheWithoutAnAccessCheck (phpunit)

- GIVEN `KpiCacheInvalidationListener` registered on OR object events
- WHEN any dossiq-register object is mutated
- THEN the listener invalidates the KPI cache
- AND its body MUST NOT call `$groupManager->isInGroup()` or write a permission store

---

### Requirement: No Parallel Permission Store for OR-Owned Objects

Dossiq MUST NOT introduce a database table or OR schema whose purpose is to
store access permissions for OR-owned objects. Access configuration lives in the
`roleType.ncGroupId` bridge and the transition `authorization` lists.

#### Scenario: No permission store added
@e2e exclude covered by tests/Unit/Architecture/RetiredSurfacesStayGoneTest.php::testNoPermissionStoreOfItsOwn (phpunit)

- GIVEN the dossiq app after this change
- WHEN its schemas and tables are inspected
- THEN no new `*Permission*` / `*AccessRule*` schema or `*_perm*` table MUST exist

### Requirement: Cases and tasks carry a team assignment

You assign a case or a task to a team, not only to a person. Assigning a team
SHALL NOT clear the personal assignee. A team is a Nextcloud group (one-team-model).

**The case half.** Schema `case` carries `assignedGroup`, a Nextcloud group id
declared `{"type": "string", "referenceType": "nextcloud-group"}`, titled
Team, facetable, optional. It SHALL NOT declare a `$ref` or a `format`. The
Cases index SHALL show a Team column that reads `assignedGroup` itself, and
the form a case is created or edited in SHALL offer the team as a picker over
Nextcloud groups.

**The task half moved to the engine and changed shape.** `caseTask` is
deleted, so there is no schema property to declare. The engine's equivalent is
`candidateGroups`, and it is a LIST, not a single reference. That is a wider
idea rather than a rename: a task offered to two teams is two rows on the
engine and could only ever be one on the register.

dossiq still writes one team. `CreateTaskHandler` carries the case's
`assignedGroup` onto the task it creates, read through `referenceId()` so a
client that still sends an expanded object does not write the literal
"Array", and `EngineTaskGateway::toEnginePayload()` puts that one value into
`candidateGroups` as a list of one. The engine's candidate groups are
Nextcloud groups, so the case's team and the task's pool are now the same
kind of thing.

What a reader lost is the column and the facet. The Tasks index has neither,
and this is a gap rather than a tidy-up. Both stood on one `$ref` per row:
a column that reads one name has nothing to read on a list, and the sidebar's
facets are computed by OpenRegister for a register and a schema, which the
page no longer declares. `TaskDetailView` SHALL show the teams on the task
page instead, comma separated, because a handler deciding whether to pick a
task up needs to know whose queue it is in.

The second scenario below asserts the Team column on the Tasks index. It is
false as written, and left byte-identical: gate 19 asks every modified
scenario for a Playwright citation and this change ships no test for it.

#### Scenario: Assign a case to a team
@e2e tests/e2e/case-parties.spec.ts

- **GIVEN** a Nextcloud group Team Permits exists
- **WHEN** you set Team Permits as the team of a case
- **THEN** the case SHALL store the group id of Team Permits in `assignedGroup`
- **AND** the Cases index SHALL show it in the Team column for that case
- **AND** the Team facet SHALL list it with a count of one

#### Scenario: Assign a task to a team
@e2e tests/e2e/case-parties.spec.ts

- **GIVEN** an open task on a case
- **WHEN** you set its team to Team Permits
- **THEN** the Tasks index SHALL show the team on that row and the assignee SHALL stay as it was

### Requirement: Mine is a quick filter on both indexes

You switch to your own work with one click. The `Cases` and `Tasks` indexes
SHALL carry a `quickFilters` chip Mine. On `Cases` it filters
`assignee = @me`, over the register. On `Tasks` it filters `scope: assigned`,
which is the engine's own answer to the same question, because that page reads
the task engine and no longer binds a schema.

A Team chip waits for the platform to resolve the signed-in handler's teams.
Until then the Team column on `Cases` is the way to read a team off a list.
The Team facet is not: `useObjectStore` normalises a facet bucket as
`{ value, count }` and OpenRegister's bucket carries `results` rather than
`count`, so every option reads 0, and the same normalisation drops the label,
so a `$ref` facet lists uuids. Both are one-line defects in the library, and
neither is coverage for the Team chip. On `Tasks` there is no column and no
facet at all: see the requirement above.

#### Scenario: Mine shows only my cases
@e2e tests/e2e/case-parties.spec.ts

- **GIVEN** cases assigned to you and to a colleague
- **WHEN** you press the Mine chip on Cases
- **THEN** only the cases assigned to you SHALL remain in the list

### Requirement: An organisation role names its Nextcloud group (REQ-TEAM-02)

`organisatieRol` SHALL carry `ncGroupId`, the Nextcloud group the role belongs
to, declared `{"type": "string", "referenceType": "nextcloud-group"}`. It is
the only link between an organisation role and a team; dossiq SHALL NOT infer
one from `team`, `roleName` or a display name.

Two readers use it. A refusal destination (department and role on the case
type) SHALL resolve to the `ncGroupId` of the organisation role matching that
department and role name, and a matching role without one SHALL leave the
refused case unassigned and log it. The resident's team name
(`assignedGroupPublicName`) SHALL be the `publicName` of the organisation role
whose `ncGroupId` equals the case's `assignedGroup`, and SHALL be empty when no
role is bound to that group or the case has no team.

#### Scenario: A refused case goes to the group of the destination role
@e2e exclude covered by tests/Unit/Service/Routing/RefusalOutcomeTest.php::testARefusedCaseLandsAtItsDeclaredDestination (phpunit)
- **GIVEN** a case type whose refusal destination is department Burgerzaken, role Intake
- **AND** an organisation role Intake in Burgerzaken with `ncGroupId` `burgerzaken-intake`
- **WHEN** a case of that type is refused
- **THEN** the case's `assignedGroup` SHALL be `burgerzaken-intake`

#### Scenario: A destination role without a group leaves the case unassigned
@e2e exclude covered by tests/Unit/Service/Routing/RefusalOutcomeTest.php::testADestinationRoleWithoutAGroupLeavesTheCaseUnassigned (phpunit)
- **GIVEN** the same destination, and the role carries no `ncGroupId`
- **WHEN** a case of that type is refused
- **THEN** the refusal SHALL be recorded
- **AND** the case's `assignedGroup` SHALL NOT be written

#### Scenario: The resident reads the public name of the role bound to the team
- **GIVEN** an organisation role with `ncGroupId` `vergunningen` and public name Team Vergunningen
- **WHEN** a case with `assignedGroup` `vergunningen` is saved
- **THEN** its `assignedGroupPublicName` SHALL be Team Vergunningen
- **AND** a case with no team SHALL carry an empty `assignedGroupPublicName`

### Requirement: Existing cases move to the group their role names (REQ-TEAM-03)

A case stored before this change holds an organisation role uuid in
`assignedGroup`. dossiq SHALL convert it to that role's `ncGroupId` when the
role names one and the group exists, through one service run by the repair
step `MigrateCaseTeamsToGroups` on upgrade and by `occ dossiq:teams:migrate`.

dossiq SHALL NOT guess. A case whose role has no `ncGroupId`, whose role names
a group that does not exist, or whose value is neither a group nor a role
SHALL keep its value and SHALL be reported: the command lists each such case
with its value, the role name and the reason, and the repair step logs how
many there are and which command lists them. The command MAY show groups whose
id or display name matches the role as a hint, and SHALL NOT apply a hint.
`--dry-run` SHALL report without writing. Running the migration again SHALL
change nothing it already changed.

#### Scenario: A case whose role names a group is converted
@e2e exclude A repair step over stored cases; asserted in tests/Unit/Service/Team/CaseTeamMigrationTest.php with a store fake and a group manager mock.
- **GIVEN** a case whose `assignedGroup` is the uuid of a role with `ncGroupId` `vergunningen`
- **AND** the group `vergunningen` exists
- **WHEN** the migration runs
- **THEN** the case's `assignedGroup` SHALL be `vergunningen`

#### Scenario: A role without a group is reported, not guessed
@e2e exclude Same seam; asserted in tests/Unit/Service/Team/CaseTeamMigrationTest.php.
- **GIVEN** a case whose `assignedGroup` is the uuid of a role Team Handhaving with no `ncGroupId`
- **AND** a group `handhaving` exists
- **WHEN** the migration runs
- **THEN** the case SHALL keep the role uuid
- **AND** the report SHALL list the case with reason `role-has-no-group` and `handhaving` as a hint only

#### Scenario: Running it twice changes nothing more
@e2e exclude Same seam; asserted in tests/Unit/Service/Team/CaseTeamMigrationTest.php.
- **GIVEN** the migration ran and converted one case
- **WHEN** it runs again
- **THEN** it SHALL write nothing
- **AND** it SHALL count that case as already a group

#### Scenario: A dry run writes nothing
@e2e exclude Same seam; asserted in tests/Unit/Service/Team/CaseTeamMigrationTest.php.
- **GIVEN** a case that would be converted
- **WHEN** the migration runs with `--dry-run`
- **THEN** the report SHALL count it as converted
- **AND** the stored case SHALL be unchanged

### Requirement: The Team column shows the team's name

The Team column on the Cases index SHALL use nextcloud-vue's group cell
(`widget: group`), so it shows the Nextcloud group's display name, and the
group id while the name loads or when the group cannot be found.

#### Scenario: A case in Toezicht reads Toezicht

- **GIVEN** a case with `assignedGroup: toezicht` and a group `toezicht` whose display name is "Toezicht en handhaving"
- **WHEN** a handler opens the Cases index
- **THEN** the Team cell SHALL read "Toezicht en handhaving"


### Requirement: An administrator edits the role matrix as a grid (REQ-CRS-15)

An administrator SHALL be able to edit, in one grid, which role may do which act on which object type. A changed cell SHALL take effect for the next request of every user holding that role.

Rows: `13.16` (dossiq matrix).

#### Scenario: A cell is switched off
@e2e exclude provided by OpenRegister's schema Rights grid, not a dossiq screen; verified live 3 Dec 2026 (tasks.md 1.8): delete 204 with the cell on, 403 after unticking it
- **GIVEN** the grid allowing handlers to delete documents
- **WHEN** an administrator switches that cell off and saves
- **THEN** a handler's next delete of a document is refused
