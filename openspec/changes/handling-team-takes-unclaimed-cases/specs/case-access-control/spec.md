# case-access-control delta

## ADDED Requirements

### Requirement: A case type may let its handling team handle a case nobody has claimed

A case type MAY declare `handling.teamHandlesUnclaimed: true`. For such a type the members of its
handling teams (`CaseTypeHandling::teams()`) SHALL hold `handle` on a case of that type while the
case has no `assignee`, and SHALL read its grants (`readGrants`). The rule SHALL be declared on the
case schema and evaluated by OpenRegister (REQ-ACC-01). A case with an assignee SHALL stay its
assignee's. A case type that does not declare the switch SHALL keep claim before acting (REQ-ACC-10).

#### Scenario: A team member moves a portal intake case of an opted-in type
- **GIVEN** a case type whose handling team is `team-x` and which declares `teamHandlesUnclaimed`
- **AND** a case of that type filed through the portal, with no assignee
- **WHEN** a member of `team-x` asks to handle it
- **THEN** OpenRegister SHALL allow it

#### Scenario: A non-member is still refused
- **GIVEN** the same case
- **WHEN** a signed in user outside the handling teams asks to handle it
- **THEN** OpenRegister SHALL refuse it

#### Scenario: An assigned case stays its assignee's
- **GIVEN** a case of the same type assigned to somebody else
- **WHEN** a member of `team-x` asks to handle it
- **THEN** OpenRegister SHALL refuse it

#### Scenario: A type without the switch keeps claim before acting
- **GIVEN** an unclaimed case of a type that does not declare `teamHandlesUnclaimed`
- **WHEN** a member of its handling team asks to handle it
- **THEN** OpenRegister SHALL refuse it
