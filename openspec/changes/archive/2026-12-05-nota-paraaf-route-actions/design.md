# Design

- dossiq READS and RELAYS, decidiq DECIDES: the act goes through decidiq's `ApprovalRouteService::record`
  (its guards, its append-only actions, its task projection); dossiq adds only the case read check and
  the "your own step" check, because decidiq accepts anyone on a stage that names no person.
- The verb per stage type mirrors decidiq's `ApprovalStageGuard::STAGE_COMPLETING_VERBS`; a stage type
  without one completes with `approved`.
- The buttons are page configuration, gated by an endpoint `visibleWhen` on `yourTurn`, so any case type
  whose cases travel a decidiq route can place them with `headerActions` / `primaryAction`. They sit
  after the Woo actions, which must stay ahead of every endpoint-gated action.
- Remark and reason are asked by `CnActionDialog` (`reason.field: comment`); Paraaf zetten posts at once.
