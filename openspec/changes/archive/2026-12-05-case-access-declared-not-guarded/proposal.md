# Case access is declared, not guarded

## Why
OpenRegister's change `an-app-declares-object-access-rather-than-guarding-it` (handed over by or-10 on 5 Dec 2026 as
its task 6.1) asks dossiq to let the case schema's `authorization` block decide access, delete
`Service/Sharing/CaseAccessPolicy` and `Service/CaseAccessGuard`, and turn their call sites into ordinary
`ObjectService` reads. Ruben ruled on 2026-09-19 that extra access control on an object is an OpenRegister feature.

The handoff's picture of the guard is from September. Measured on development (5 Dec 2026):

- The case schema already carries a full `authorization` block in the installer: `read`, `update`, `readGrants`,
  `readFiles`, `addFiles`, `deleteFiles` and two lifecycle verbs on `assignee == $userId`, the background service,
  `create` for `dossiq-medewerkers`, `delete` for admin only, roles, and a `matrix` on `assignedGroup` whose rows come
  from each case type's rights matrix (`CaseTypeRightsMatrixRows`, `AssignedGroupReadRows`,
  `CaseTypeRightsRowsListener`). So "write the block in the installer" is done; what is left is the deletion.
- `CaseAccessGuard` answers 88 `hasCaseReadAccess`, 88 `hasCaseMutationAccess` and 7 `assertCaseMutationAccess`
  calls; `CaseAccessPolicy` 18 `canUserAccessCase`. 125 files in `lib/` (93 controllers, 26 services, 4 kernel
  contracts) and 182 test files name one of the two.
- The guard's READ is: administrator, or an OpenRegister grant (inherited over the case hierarchy), or named as
  `assignee` (the `assignees` branch reads a property the case schema does not have), or a member of a handling team
  of the case type, or a member of the case's `assignedGroup` up to `vertrouwelijk`.
- The guard's MUTATION is narrower on purpose: administrator or the `assignee`, nothing else (row Q13.23, D-3 of
  `deelzaken-inherit-the-parent-grants`: a right to see is not a right to change).

## The decision this needs (queued as a QUESTION)
The declared `update` verb is WIDER than the guard's mutation: the case type's rights matrix gives a team edit
verbs in the row's statuses, so OpenRegister would let a matrix holder change a case that dossiq's gestures refuse
today. Deleting the guard therefore either (a) widens every dossiq gesture to the matrix holders, which is what the
rights matrix says and what OpenRegister already allows on its own object API, or (b) keeps the assignee-only rule for
gestures, which then has to become a declared verb (for example a `handle` action on `assignee == $userId`) that the
gestures ask OpenRegister for, instead of a guard. (b) keeps today's behaviour; (a) changes who may act on a case and
is Ruben's.

## What changes
- Every read call site asks OpenRegister: an `ObjectService` read as the caller, with no dossiq check after it.
- Every mutation call site asks OpenRegister for the verb the decision above picks, through the one
  "may this principal do this to this object" question OpenRegister publishes (its REQ for apps that cannot express a
  rule declaratively), never a dossiq rule.
- `CaseAccessGuard`, `CaseAccessGuardInterface`, `CaseAccessPolicy` and their contract aliases are deleted last.
- `CaseAccessPolicy`'s share-minter rule moves to OpenRegister's "an issuer keeps the access they issued from".

## Out of scope
`InformatieobjectAccessGuard` (the confidentiality lattice), which belongs to OpenRegister's
`classification-clearance-on-an-object`.
