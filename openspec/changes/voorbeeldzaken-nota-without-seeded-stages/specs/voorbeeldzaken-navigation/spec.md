## MODIFIED Requirements

### Requirement: The policy note shows its sign-off route
The beleidsnota case type MUST list the generic Overview card `case-approval-route`, which draws the route the case
travels for sign-off as board `rijkshuisstijl/DqNota` draws Parafen. The voorbeeldzaken example set MUST seed the Wdto
note's approval route template with the board's five steps and Wouter's and Daan's approval actions, and MUST NOT seed
its decision stages until a seeded stage survives the demo build's example-set check.

#### Scenario: The Wdto note's route in the set
- GIVEN the voorbeeldzaken example set
- WHEN its decidiq objects are read
- THEN they MUST be the approval route with the steps opsteller, medeparaaf juridisch adviseur, directeur Beleid, De
  directeur-generaal and De minister, and two approval actions
- AND they MUST NOT include a decision-stage

#### Scenario: The ministry builds
- GIVEN workspace-demo's ministry setup with decidiq installed
- WHEN the voorbeeldzaken set is installed
- THEN the example-set check MUST pass, and MVZ-2026-4021's Parafen card MUST say the case is not on a sign-off route
