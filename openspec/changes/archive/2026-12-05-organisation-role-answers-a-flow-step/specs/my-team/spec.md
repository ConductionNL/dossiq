## ADDED Requirements

### Requirement: A flow step can name an organisation role

Dossiq SHALL contribute the `role` principal type to OpenRegister's flow engine (`IPrincipalResolver`, registered on
`RegisterPrincipalResolversEvent`), so a step's performer may be `{type: 'role', id}`. The id SHALL be an organisation
role's object id or its `roleName`, a name matched without regard to case, so two spellings of one role are one role.
The reference SHALL resolve to the users in the matching roles' `ncGroupId` groups at the moment it is asked, never to a
stored list, so whoever holds the role now may answer. A role bound to `admin` or to no group, an unknown role and an
instance without a configured role schema SHALL resolve to nobody. The roles SHALL be read regardless of the caller, as
a task is also created from a background job; only user ids leave the resolver.

#### Scenario: Afdelingshoofd

- **GIVEN** the roles `Afdelingshoofd` (group `afdelingshoofden`: Wouter, Annemiek) and `afdelingshoofd` (group
  `hoofden-oud`: Annemiek, Daan)
- **WHEN** a step names `{type: 'role', id: 'Afdelingshoofd'}`
- **THEN** Annemiek, Daan and Wouter may answer it
- **AND** when Wouter leaves `afdelingshoofden`, he may not answer it any more
