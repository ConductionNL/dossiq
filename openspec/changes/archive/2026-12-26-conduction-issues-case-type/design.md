# Design

The package follows `werkplek-beheer` and `organisatie-onboarding`: `case-type.json` (case type, property definitions, status types, role types, result types), a flow with steps and transitions, and `package.json` with `install: on-request`. Ids are uuid5 values, so a reinstall is idempotent. The example set resolves case type, statuses and fields by lookup, like `frankendesk`, so it installs only after the package.

Transitions: Nieuw to Opgepakt or In behandeling; Opgepakt to In behandeling; In behandeling to In review or Opgelost; In review to Opgelost or back; Opgelost to Gesloten or back to In behandeling; Nieuw and Opgepakt to Gesloten. The issue's key is the case identifier, so searching for WOO-589 finds it.

The launchpad Issues KPI filters register `dossiq`, schema `case`, case type identifier `conduction-issue`, status not Gesloten, assignee the current user.
