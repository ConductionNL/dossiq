---
kind: config
---

# Proposal: organisation-onboarding-package

## Summary

A generic case type for bringing an organisation onto a shared environment (a shared workplace, a tenant, a
platform): request, intake with its checks, set-up, delivery and the organisation's acceptance. La Frankendesk's
board DqCase (design-system `screens-src/frankendesk`) draws one: Stadt Freiburg's onboarding, step 2 of 5, with
Afbreken and Aanvulling vragen in the header and Intake afronden as the primary button.

## Scope

- Package `lib/Settings/packages/organisatie-onboarding` (on request): case type `organisatie-onboarding` with six
  statuses (palette names, board step titles as phases), eight fields, three roles, two results, `stepProgress`,
  `transitionActions` (abort-onboarding with a reason, complete-intake), `headerActions`, `primaryAction`, a pause
  reason for waiting on the organisation, and a published flow with the six intake checks as steps.
- Fragment `lib/Settings/example-sets/frankendesk.json`: the case 2026-0412 for Stadt Freiburg, handled by Inês, in
  its intake, started six days before the install day so the computed deadline lands on the board's day 4 of 10.

## Out of scope

Installing the package and the set in the La Frankendesk image (frankendesk PR).
