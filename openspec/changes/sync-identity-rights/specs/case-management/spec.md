## ADDED Requirements

### Requirement: The sync group may write, assign and note cases

The shipped register SHALL grant the group `integriq-sync` `create`, `read`, `update`, `assign`
and `noteAs` on the case schema, and SHALL grant it nothing else on case and nothing on any other
schema. `assign` and `noteAs` on case SHALL name only `integriq-sync`. Every grant the case
carried before SHALL stay.

#### Scenario: The sync group holds what the issue sync needs
- **GIVEN** the shipped register merged as the import does
- **WHEN** the case block is read
- **THEN** it grants `integriq-sync` `create`, `read`, `update`, `assign` and `noteAs`
- @e2e exclude register configuration without UI of its own; covered by PHPUnit (CaseSyncIdentityRightsTest)

#### Scenario: The sync group holds nothing more
- **GIVEN** the shipped register
- **THEN** `integriq-sync` holds no other verb on case and appears on no other schema
- @e2e exclude register configuration without UI of its own; covered by PHPUnit (CaseSyncIdentityRightsTest)

#### Scenario: Everyone else keeps what they had
- **GIVEN** the shipped register with and without the sync fragment
- **THEN** every grant from without the fragment is still there, and `assign` and `noteAs` name nobody but `integriq-sync`
- @e2e exclude register configuration without UI of its own; covered by PHPUnit (CaseSyncIdentityRightsTest)
