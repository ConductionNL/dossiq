---
kind: code
depends_on: [case-access-declared-not-guarded]
---

# Document clearance is declared on the schema, not guarded in dossiq

## Why

OpenRegister now enforces a classification block on a schema (openregister `classification-clearance-on-an-object`,
handed over by or-12 on 5 Dec 2026 as 6.1 and 6.2): an ordered label, a clearance per group, a default, a ceiling per
scope and a floor. It compares in SQL on the list path and refuses on the find path.

dossiq does the same thing itself in `Service/InformatieobjectAccessGuard`:

- the eight ZGW levels as the constant `HIERARCHY`;
- a clearance per group from the app-config key `dossier_clearance_group_map` (`group:level` pairs), the highest
  wins, a user in no mapped group takes `dossier_default_clearance` (fallback `intern`), an administrator takes the top;
- `filterDossierForUser()` removes documents after the query has returned, so a page of twenty can arrive as four
  and every count is wrong (the bug only OpenRegister can fix);
- `canPublish()`: no public share at or above `vertrouwelijk`;
- `isClassificationAllowed()`: a write may not lower a document below its document type's default.

Only dossiq's own endpoints apply it. A document read through OpenRegister's object API is not limited by clearance
at all today.

## Why not delete the guard in one step

The handover asks dossiq to declare the block and delete the guard. Doing that in one PR would be unsafe here:

1. **The clearance map is tenant configuration, the block ships in the register.** The register's
   `informatieobject` schema is re-imported whenever its version moves. If the import replaces the schema's
   configuration, every upgrade wipes a tenant's clearances and the shipped `default` applies to everyone. That is a
   silent narrowing for most users, and a widening when the shipped default is higher than the tenant's. Whether
   OpenRegister's importer keeps a block's `clearances` across a re-import is not settled (asked of the OpenRegister
   lane, task 0.1).
2. **Not every read is the caller's.** dossiq reads many objects as the system (`_rbac: false`), so OpenRegister's
   comparison does not run on them. Each path that ends in `filterDossierForUser()` or `assertCanRead()` must first
   read as the caller. That is the same move `case-access-declared-not-guarded` makes for cases, so this change
   follows it.
3. **The guard also applies the document access exception** (`DocumentAccessExceptionRule`: only named people,
   groups and the case's handler). That rule is not about classification. It stays until the case access change
   moves it.

## What changes

- The `informatieobject` schema declares `x-openregister-classification`: `property: vertrouwelijkheidaanduiding`,
  the eight ZGW levels lowest first, `default: intern`, a `public` ceiling at `vertrouwelijk`, and the floor read
  from the document type (`informatieobjecttype`).
- A repair step writes the tenant's `dossier_clearance_group_map` and `dossier_default_clearance` into the block on
  every upgrade, after the register import. The settings page stays where an administrator sets them. If
  OpenRegister keeps `clearances` across a re-import (0.1), the step runs once instead.
- The dossier list, the single read, the zip export and the ZGW reads read as the caller and drop
  `filterDossierForUser()` / `assertCanRead()`. Paging and counts become true.
- `isClassificationAllowed()` gives way to OpenRegister's floor, keeping dossiq's 422 wording.
- `InformatieobjectAccessGuard`, its interface and its tests are deleted. `ClassificationSchemes` reads the levels
  from the schema's enum instead of `HIERARCHY`.

## What does not change

- Who may read the case a document belongs to.
- The document access exception (named people), until `case-access-declared-not-guarded` moves it.
- The settings an administrator sees.
