# Design: organisation-onboarding-package

- Generic: nothing names La Frankendesk; the package is any service's onboarding of an organisation.
- Status names come from the shared palette (`Aanvraag ontvangen`, `In behandeling`, `In uitvoering`,
  `Ter goedkeuring`, `Afgerond`, `Beëindigd`), so the colour tests hold and no palette entry is added; the board's step
  titles are the statuses' `phase`.
- Buttons are case-type configuration (`transitionActions`, `headerActions`, `primaryAction`), following
  case-type-transition-actions. Aanvulling vragen reuses the generic `request-information` header action.
- Ids are UUIDv5 of the package path, so a reinstall yields the same rows.
