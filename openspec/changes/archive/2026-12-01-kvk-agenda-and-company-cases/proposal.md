# Proposal: kvk-agenda-and-company-cases

## Summary

Two gaps of the KvK board comparison (1 Dec) are data in dossiq's part of the `kvk` example set:

- **DqCompany**: Groenwerk Van Dijk B.V. showed no cases. The company page lists the cases whose `requester` is the
  company, and the bv's registration (HR-2026-0378) and continuation (HR-2026-0379) named the notary's office and the
  vof as requester. Both cases are about the bv, so the bv becomes their requester; the notary's office and the vof stay
  named as `initiatorDisplayName`, the filer.
- **LpStart / Dashboard**: the agenda said "Geen afspraken vandaag". The board draws Sanne's day: 09:30 weekstart,
  11:00 Fenna Roelofs, 14:00 Sem de Bruijn, 15:30 UBO. The fragment now declares those as `appointments` (an
  OpenRegister example-set row kind), each on its case, plus the weekstart for Ruud and the UBO meeting for Iris.

## Scope

`lib/Settings/example-sets/kvk.json` only, and a unit test. No code: the appointment row kind and the company page's
case list are generic and exist.

## Out of scope

Intranet news and recent files (the kvk-demo seed), the team lead's dashboard (launchpad).
