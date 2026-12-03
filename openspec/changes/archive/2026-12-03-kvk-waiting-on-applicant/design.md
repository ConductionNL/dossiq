# Design

The case projection (`case.pauseWaitingOn`, `case.waitingSince`) and the term's own `pauseWaitingOn` are what
`DeadlinePauseService::pausePatch` and the case projection write on a real pause. The set writes the same values
directly because the set loader does not run the pause service. `waitingSince` equals the case's
`currentStatusEnteredAt`, the day the case entered "Wacht op aanvulling" (or its equivalent), so the queue's
"wacht op ondernemer, N dagen" counts from the same day the term was paused (`pauzeStartDatum`).
