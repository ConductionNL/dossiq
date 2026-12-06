# Tasks: organisation-role-answers-a-flow-step

- [x] 1 `lib/Flow/OrganisationRolePrincipalResolver.php`: type `role`; id or case-insensitive name; current group
      members; nobody for admin, unbound, unknown or unconfigured.
- [x] 2 `lib/Flow/DossiqPrincipalResolverListener.php`, registered in `CrossAppListenerRegistrar::registerFlowNodes()`
      by name behind a `class_exists` guard; a type another app already claims is left to it.
- [x] 3 Test: `tests/Unit/Flow/OrganisationRolePrincipalResolverTest.php` (8), with stubs of the two OpenRegister types
      in `tests/Stubs/Flow/Principal`.
