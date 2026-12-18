# An organisation role answers a flow step

## Why
OpenRegister's flow engine reads a step's performer as a typed reference `{type, id}` and asks the app that owns a type
to resolve it (OpenRegister change flow-typed-principals). Task 8.1 there: dossiq contributes `role`. The 30
`dossiq.askPerson` steps in the shipped flows name roles such as `Afdelingshoofd`, `teamleider` and `Griffier`, in two
spellings at times; those are dossiq's organisation roles (`organisatieRol`), each bound to a Nextcloud group.

## What changes
- `OrganisationRolePrincipalResolver` resolves `{type: 'role', id}` (a role's id or name, case-insensitive) to the
  current members of the matching roles' groups, read on every question.
- `DossiqPrincipalResolverListener` registers it on `RegisterPrincipalResolversEvent`, by name and guarded, so an
  instance without OpenRegister boots without the type.

## Not in scope
Retiring `dossiq.askPerson` onto OpenRegister's user-task node (flow-typed-principals 8.2), its own change.
