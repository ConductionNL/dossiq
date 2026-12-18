# OpenRegister knows when a case has ended

## Why
OpenRegister nominates a record for archiving when it reaches a terminal lifecycle state (openregister
archiving-as-a-process-with-sign-off, handed over by or-11 on 5 Dec 2026 as 7.1; its task 8.5 names this
declaration). A case's lifecycle field is `status`, a `$ref` to a statusType row each tenant creates, so no static
list of final states can name it, and OpenRegister never saw a case close.

## What changes
- The `case` lifecycle declares `final: { from: statusType, field: isFinal }` in the register fragment
  `lib/Settings/register.d/99-case-lifecycle-final.json`, case at 1.82.0.

## Not in this change, and why
The handoff also asks for the result type's archive nomination and retention period to reach the nomination.
OpenRegister reads those only from the schema's `archive` block or from `x-openregister-archival`; the second also
arms the hourly retention sweep that deletes rows whose term ran out, which would destroy cases outside a signed-off
destruction list. Dossiq already writes `archiveNomination`, `archiveActionDate` and `selectionListClass` onto the
case from its result type at close (zrc-021). Queued for the OpenRegister lane: let the nomination read those
properties (or the `archive` block's `classificationProperty`) without arming the sweep.
