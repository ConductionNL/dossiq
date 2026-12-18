---
kind: code
depends_on: []
---

# Proposal: case-role-binding-grants-read

A person a case binds by a role cannot read that case. Seen live on 7 December 2026 (helper-dossiq-5, while checking
complaint-reply-letter): on the seeded complaint cases the Klachtencoördinator, the role that `overdueEscalation` and
`findingApproval` name, gets 403 'You may not read this case.'; only the assignee and the rights-matrix groups read.
The shipped flow notifies that person and asks them to approve, and then refuses them the case.

Decided (FINISH-ORDER DECISIONS, coordinator 2026-12-07T07:36:45Z under Ruben's delegation): a case role binding grants
READ (not write) on that one case to the bound person; their role actions keep their own checks; rights-matrix groups and
the assignee are unchanged.

## What changes

1. The case schema's `read` gains one rule: OpenRegister's `$memberOf` over dossiq's role rows. A case is admitted when
   its uuid is among the `case` values of the role rows that bind the caller. Nothing else follows a role binding:
   not `update`, not `handle`, not the case's files or its grants list.
2. A role row carries `holderUid`, the bare Nextcloud uid behind its participant (`user:<uid>` or a uid), stamped on
   every save by `RoleHolderUidStampListener` and never typed. A contact or an e-mail address leaves it empty, so such
   a row grants nobody. The `$memberOf` operand matches one field against the caller's uid and cannot strip the
   `user:` prefix, which is why the uid is stamped.
3. `BackfillRoleHolderUid` fills `holderUid` once on role rows saved before the field existed.

## Out of scope

- A delegate (`delegate`, `delegateFrom`, `delegateUntil`) gets no read from this change; the decision names the bound
  person.
- Write rights, the case's files, and the role actions' own checks.
