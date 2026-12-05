## MODIFIED Requirements

### Requirement: The policy note shows its sign-off route
The beleidsnota case type MUST list the generic Overview card `case-approval-route`, which draws the route the case
travels for sign-off as board `rijkshuisstijl/DqNota` draws Parafen: one row per step in order, with the signer's
name and role, when they signed or since when the step waits, the step's state, and the signer's remark. The route
MUST be read from decidiq (its route engine's stages for the case and its approval actions) and MUST NOT be stored on
the case. `GET /api/cases/{caseId}/approval-route` MUST answer `{routed, yourTurn, steps}` to a user who may read the case and
404 to one who may not.
The voorbeeldzaken example set MUST seed the Wdto note's route as optional decidiq objects: the approval route with the
board's five steps, the five decision stages (two decided, the director's active, the DG's and the minister's pending)
and Wouter's and Daan's approval actions; every one of them MUST be found after the install, also when dossiq was
enabled before decidiq (workspace-demo's ministry order).

#### Scenario: The Wdto note's route
- GIVEN an instance with decidiq, the beleidsnota package and the voorbeeldzaken example set installed
- WHEN Annemiek opens MVZ-2026-4021
- THEN the Overview tab MUST show Parafen with Wouter Dijkstra (submitted), Daan Mulder (approved with a remark, and
  the remark under his row), Annemiek Vos (your turn), De directeur-generaal and De minister (not yet)
- AND the card header MUST read 2 of 5 signed
- AND another reader MUST see Annemiek's step as waiting, not as theirs

#### Scenario: No decidiq or no route
- GIVEN an instance without decidiq, or a case decidiq holds no route for
- WHEN a user opens a case whose type lists `case-approval-route`
- THEN the endpoint MUST answer `routed: false` with no steps and the card MUST say the case is not on a sign-off route
- AND the voorbeeldzaken example set MUST install without the route on an instance without decidiq

#### Scenario: Other case types unchanged
- GIVEN a case type that does not list `case-approval-route`
- WHEN a user opens a case of that type
- THEN its Overview tab MUST NOT show the Parafen card

#### Scenario: The ministry builds with the stages
- GIVEN workspace-demo's ministry setup, dossiq enabled before decidiq, on PostgreSQL
- WHEN the voorbeeldzaken set is installed
- THEN the install MUST report the five decision stages found afterwards and every declared object on the instance
