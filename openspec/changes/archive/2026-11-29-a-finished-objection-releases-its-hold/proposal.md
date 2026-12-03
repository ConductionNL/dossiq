# Proposal: a finished objection releases its hold

## Why

`BezwaarLegalHoldListener` places an OpenRegister legal hold on a case when an
objection or appeal is registered, and released it only when a
`bezwaarDecision` or `appealDecision` record was created. An objection
proceeding that ends **Withdrawn**, or **Inadmissible** without a decision
record, never produces one, so its case stayed on legal hold forever and could
never be destroyed at the end of its retention (found live by live-dossiq-1,
29 Nov 2026).

Decided 29 Nov 2026 (FINISH-ORDER DECISIONS, option a): release the hold when
the proceeding reaches any final status (Handled, Inadmissible, Withdrawn),
through an update listener, as the listener's own docblock promises. Releasing
a hold deletes nothing; destruction still goes through the approved
destruction list.

## What changes

- The legal-hold listener is also subscribed to `ObjectUpdatedEvent` on the
  same schemas.
- An `objectionProceeding` written (created or updated) with status
  `Handled`, `Inadmissible` or `Withdrawn` releases its case's hold. A
  proceeding created in a running status still places one; an update that
  leaves a proceeding running changes nothing.
- The release stays idempotent: a case without an active hold is left alone.
