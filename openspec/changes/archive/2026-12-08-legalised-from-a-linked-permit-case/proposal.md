# The violation says whether it is legalised

## Why

Board DqEnforcement shows "Gelegaliseerd: Nee, geen aanvraag ingediend" in the
card "De overtreding" of an enforcement advice: whether a permit application
could still end the violation. Dossiq's card showed What, Where, Established
and Result only, and no record held legalisation (dossiq#6065). Ruben decided
on 8 December 2026 that "legalised" is derived from a linked permit case, not
typed by hand.

## What changes

- `caseType.legalisesViolations` (boolean, schema 1.74.0): a case of this type
  is an application that can legalise a violation.
- `resultType.grantsRequest` (boolean, schema 1.2.0): a case closed with this
  result got what it asked for.
- `CaseLegalisation` derives `legalised`, `pending`, `refused` or `none` from
  the enforcement case's linked cases (`relatedCases`, any kind of relation).
- `GET /api/lhs/recommendations/{id}/violation` (`ViolationFactsController`,
  `ViolationFacts`) answers the inspection's fields with `legalisation` and
  `legalisationCase` beside them, for a reader of the advice's case.
- The card "The violation" on `LhsRecommendationDetail` reads that endpoint
  and adds the rows Legalised and Application.
