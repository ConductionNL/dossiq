# Tasks: co-applicant-shared-cases

- [x] 1. Add `portalSubject` and `genericRole` to the `role` schema in fragment `register.d/99-role-portal-subject.json` (register 0.20.119, role 1.3.0, digests recorded)
- [x] 2. `RoleGenericRoleStampListener`: stamp the role type's generic role on every pre-persist save of a role row, fail closed; registered in `PersonListenerRegistrar` (test `RoleGenericRoleStampListenerTest`)
- [x] 3. `SharedCaseCollection`: declare `sharedCases` with a `via` over co-applicant role rows on the citizen and client manifests, with a page of its own and no action (tests `SharedCaseCollectionTest`, the manifest goldens, `PortalContributionProviderTest`, `PortalCasePageTest`)

Follow-up (separate change, not a task of this one): Write `portalSubject` onto the role row of a co-applicant the intake names, then the live check with two DigiD dev sessions (portaliq T05)
