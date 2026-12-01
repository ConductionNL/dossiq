# Design

- Deadlines cannot be written, only caused (DemoCaseloadSeedDataService): the start date is the lever.
- `receivedAt` and the status history stay as they were, so "Inschrijvingen vandaag" and every timeline keep their
  board text; only the clock start moves. For HR-2026-0412 that means the clock start lies before the receipt, which
  no page draws.
- Calendar-day arithmetic, as the live count of four confirmed (0393 at +6 in, 0410 at +8 out).
- Live pass (1 Dec): HR-2026-0412's case type (kvk-inschrijving-eenmanszaak) declares a `deadlineRule`, so
  CaseAnchoredDeadlineListener sets its deadline to `datumIngang` plus seven days (Hrw 20), not startDate plus P8W.
  Moving its startDate to -56 did nothing (live deadline +8, out of the list). The lever for 0412 is `datumIngang`:
  -7 (deadline today); its startDate goes back to -5 and the description says she filed two days after her start
  date. The vitest models the anchored rule.
