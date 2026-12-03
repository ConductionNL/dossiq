# Design: kvk-waiting-terms-paused

- One `deadlineInstance` per waiting case (HR-2026-0405 waits on its accounts, 0410, 0393, 0392 and 0391 on a
  supplement), `kind` statutory, `status` paused.
- `startDate` is the case's start date at 09:00; `endDateCalculated` = `endDateCurrent` = start + the case type's
  `processingDeadline` (P4W, P2W, P2W, P2W, P8W), the same date the case's own deadline has, so "Termijnen in gevaar"
  does not change.
- `pauzeStartDatum` is the day the case entered its waiting status (`currentStatusEnteredAt`), as the seed step did.
- The workspace-demo seed's pause step becomes a no-op for these cases; it is left in place (it still pauses a term a
  later release binds by listener).
