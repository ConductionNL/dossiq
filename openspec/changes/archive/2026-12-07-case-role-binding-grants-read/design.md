# Design: case-role-binding-grants-read

## D-1 Declared, not guarded

Dossiq asks OpenRegister whether a caller may read a case (REQ-CADG-001) and keeps no guard of its own, so the read is
a rule in the case schema's `authorization` block (fragment `register.d/99-case-role-binding-grants-read.json`):

```json
{ "group": "authenticated",
  "match": { "_uuid": { "$memberOf": {
    "schema": "role", "register": "dossiq", "property": "case", "match": "holderUid" } } } }
```

OpenRegister resolves `$memberOf` into `$in` over the case uuids of the caller's role rows, read without the role
schema's own RBAC, once per request, capped at 500 rows. The list, its counts and the single read evaluate the same
rule (`ConditionMatcher` and `MagicRbacHandler`); `_uuid` is record metadata (the uuid column), so the rule needs no
case field. Removing the role row removes the read at the next request.

Like every conditional rule other than `_organisation`, a caller it admits is not held to the organisation filter on
the case schema; this is the same as the assignee rule beside it.

## D-2 Why a stamped holderUid

Participants are written as `user:<uid>` (CaseSeats), as bare uids (seeds, the API), as contact references or as
e-mail addresses. The operand compares one field to the caller's uid. A stamped `holderUid` (pre-persist, as
`genericRole` is stamped) holds the bare uid only when the participant is an existing Nextcloud user, and is replaced on
every save, so it cannot be typed into a grant. Existing rows get it once through a repair step.

## D-3 Read only

`update`, `handle`, `readFiles`, `addFiles`, `deleteFiles`, `readGrants` and the declared actions keep their rules.
`CaseRoleBindingReadDeclarationTest` fails when a `$memberOf` reaches any verb but `read`.
