# The sync group may write, assign and note cases

## Why
Ruben decided on 28 Dec 2026 that the GitHub and Jira issue syncs must not run as an
administrator. The sync service account (ConductionNL/hydra#871) is a member of a group
`integriq-sync`. What the issue sync does on a case: create it, read it to match, update it, set
the owner and assignee to the mapped person and file issue comments as notes under the mapped
commenter. The case declares no `assign`, so OpenRegister refuses a non-admin owner change, a
non-admin run may not file a note under another account, and the group holds nothing else.

## What changes
- A `register.d` fragment grants `integriq-sync` `create`, `read`, `update`, `assign` and
  `noteAs` on case. No delete, export, file, grant or case action verb, and no other schema.
- `assign` and `noteAs` name only `integriq-sync`, so every other caller keeps the
  administrator-only behaviour.

## Impact
- The group `integriq-sync` must exist on the instance; the coordinator creates it and adds the
  sync account.
- `noteAs` needs OpenRegister with that governed verb (ConductionNL/openregister#20685)
  installed first: an older OpenRegister refuses a schema naming an unknown verb.
