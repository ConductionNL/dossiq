# Co-applicant shared cases

## Why

Portaliq's `capability-rows-said-and-planned` T05 (row `dem-tnd-joint-case-partner`) asks that a co-applicant's own portal subject reaches the case they share. A `via` on "Mijn zaken" would REPLACE its `portalSubject` scope, so the applicant's own list would then depend on role rows. The coordinator decided (FINISH-ORDER DECISIONS 2026-11-30T10:50Z, option c): "Mijn zaken" keeps its scope; a second collection reads role rows of the co-applicant role type only; no backfill.

## What changes

- The `role` schema gets `portalSubject` (the resident the row seats, pseudonymous) and `genericRole` (copied from the role type).
- `RoleGenericRoleStampListener` stamps `genericRole` from the role type on every pre-persist save of a role row, so the portal's join can filter on the row itself and a row cannot be typed into a grant.
- The citizen and client manifests declare `sharedCases` ("Gedeelde zaken"): a `via` over role rows whose `portalSubject` is the resident and whose `genericRole` is `co_initiator`, with its own page.

## Not in this change

- Writing `portalSubject` onto a co-applicant's role row. No dossiq or portaliq flow names a co-applicant with their portal identity yet; until one does, "Gedeelde zaken" lists nothing. The write belongs with the intake that names the co-applicant.
- The live check with two DigiD dev sessions (portaliq T05).
- Merging both lists into one (option a), later if one list is wanted.
