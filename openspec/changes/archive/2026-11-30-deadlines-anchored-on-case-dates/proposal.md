# Proposal: deadlines-anchored-on-case-dates

## Summary

A case type can declare its deadline as a rule over dates on the case, instead of the start date plus a processing duration. Two shapes: a window around one date (from one week before to one week after the start of business), and the earliest of several dated terms (eight days after adoption of the accounts, at the latest twelve months after the end of the financial year). The case page shows the window and says which rule produced the date.

## Why

Dossiq computes a case deadline as `startDate + processingDeadline`, or takes the end of a statutory term. Some legal terms do not work that way:

- A registration is due within a window around a date the applicant gives (start of business, one week before to one week after).
- A filing is due on the earliest of two dates, each counted from its own date on the case (adoption plus eight days, end of the financial year plus twelve months).

Packages work around it today with a hand-filled date property per case type and a `dateReached` guard on it, so the list, the countdown and the term signals still read the start-date deadline.

## What changes

- Case type property `deadlineRule` (object, optional): `terms`, a list of `{anchor, offset, label}`, and `opensAt`, one `{anchor, offset, label}`. `anchor` names a case field or an answered case property holding a date; `offset` is a signed ISO 8601 duration (`P8D`, `P12M`, `-P7D`).
- New listener `CaseAnchoredDeadlineListener` on every case create and update, after the calculation and the inherited deadline, before the statutory term. When the case type declares a rule it writes:
  - `deadline`: the earliest date over the terms whose anchor holds a date;
  - `deadlineOpensAt`: the start of the window, when `opensAt` is declared;
  - `deadlineBasis`: one row per declared edge and term (label, anchor, anchor date, offset, date, and whether it decided).
- Because it runs on every save, a changed anchor moves the deadline.
- A child case type inherits its parent's rule (`deadlineRule` joins the resolver's inherited fields).
- `GET /api/cases/{id}/terms` answers the case's rule as `rule`; the Terms tab on the case page shows the window and the rule rows, the deciding one marked.
- A case type without `deadlineRule` behaves exactly as today. A statutory term still wins over the rule (its listener runs last).

## Out of scope

- Rolling an anchored date onto a working day by default (the window is in calendar days by law); a case type opts in with `deadlineRule.rollToWorkingDay`, which goes through the one term-end roll.
- The KvK packages: a follow-up PR declares the rule on the registration and annual-accounts case types.
