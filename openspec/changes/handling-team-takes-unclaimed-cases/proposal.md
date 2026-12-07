# A case type may let its handling team handle an unclaimed case

## Why
The KvK movie (7 Dec 2026, take 47794157458) ends falsely: Sanne cannot finish Fenna's move case.
The portal intake files the case into the case type's team queue (`handling.defaultGroup`,
`CaseOpeningDefaults`) with no assignee. Handling a case is the declared `handle` verb, which is the
assignee's only (case-access-declared-not-guarded, Ruben 5 Dec 2026, option b). So nobody may handle
a case that arrives unclaimed: `GET /api/case/{id}/lifecycle` answers 403 to every team member, the
case page keeps loading, the moves never take and the portal keeps showing Ontvangen. Reading the
case's grants (`readGrants`, assignee only) is refused the same way.

## What changes
- A case type gains the handling switch `teamHandlesUnclaimed` (boolean, default false).
- For the case types that switch it on, `CaseTeamAccessRules` adds to the case schema's
  authorization, per handling team: `handle` while the case has no assignee
  (`{"group": <team>, "match": {"caseType": {"$in": [...]}, "assignee": null}}` and the same with
  `""`), and `readGrants` on the team's cases. OpenRegister evaluates them; dossiq decides nothing.
- An assigned case stays its assignee's: the rule names the empty assignee, so a case handled by
  somebody else still refuses the team.
- The KvK package `handelsregister-mutaties` switches it on for its case types (configuration).

## Out of scope
- A move that claims the case for the mover (OpenRegister's lifecycle action context names no user).
- Case types that do not declare the switch: unchanged, claim before acting (REQ-ACC-10).
