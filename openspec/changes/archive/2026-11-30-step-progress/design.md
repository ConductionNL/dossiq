# Design: step-progress

All three surfaces read one source: `GET /apps/dossiq/api/case-types/{caseType}/blueprint?case={id}`, which the stage
strip already reads. It carries the case type's statuses with `order`, `offPath` and, per case, `reachedAt`, plus the
effective case type itself. So:

- the position is the case's `status` among the main-path statuses by `order` (a side status counts only while the
  case is on it);
- a status before the current one without `reachedAt` was skipped, and reads as missed where the blueprint's
  `caseType.stepProgress` is true. The policy lives on the case type, not in the page: a Woo case that jumps statuses is
  not flagged, a KvK annual-account case that never received its filing is.

The list column reads the blueprint per case, because only the per-case read carries the reached dates. That is one
small request per row, so the column is hidden by default and shown only by the lists that want it.

The header chip is gated by `visibleWhen: { field: "@context.caseType.stepProgress", op: "eq", value: true }`, read
through the page's existing `visibilityContext.caseType`.

Older nextcloud-vue releases ignore all of it: an unknown chip format is dropped, an unknown cell widget shows the raw
value of a hidden column, and the stages widget ignores the unknown key.
