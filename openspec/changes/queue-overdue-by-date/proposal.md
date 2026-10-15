---
kind: code
depends_on: []
---

# Proposal: queue-overdue-by-date

## Summary

In the work queue a deadline is overdue the day after its date, weekend or holiday or not. A term the rules move to the next working day carries the moved date as its deadline, so the queue reads that date.

- Decision: Ruben, 2026-10-15, decision 246 (Q-dossiq-L11-4).

## Why

The queue decided the tier by the working days between today and the deadline. A deadline on a Saturday has no working day between it and the Monday, so on the Monday the case read `critical` with zero days left while the case itself, and every other surface that asks `isOverdue()` (REQ-OTE-07), showed it as late. Working days decide how long a term is, not whether its date is behind us. Moving a deadline that falls on a day off is the term engine's job (the Algemene termijnenwet roll), done when the deadline is set.

## What changes

1. `UrgencyScorer::scoreItem()` reads a deadline whose date is before today as overdue, with at least one day late. The days late are still counted in working days, so the order among overdue items does not change.
2. Before its date and on it, nothing changes: the tiers still count working days left.

## Release notes

- The work queue marks a case late from the day after its deadline, also when the deadline fell on a weekend or a holiday.
