## REMOVED Requirements

### Requirement: Pro-actieve notificaties bij naderende deadlines (REQ-TERM-004)

**Reason**: the daily termijn-scan is retired; deadlines run on engine timers. Escalation at 14, 7 and 2 days and the breach that flips the instance to `exceeded` are the engine ladder of termijnbewaking-op-engine-timers, "Escalation is the engine ladder, bookkeeping stays case data" (REQ-TOT-003), and "No dossiq TimedJob computes deadline thresholds" (REQ-TOT-004) says the scan is gone.
**Migration**: none; in-flight terms were moved onto timers by REQ-TOT-006.

### Requirement: Pause-expiry alert on non-response (REQ-TERM-002-B)

**Reason**: an expired hersteltermijn is caught by its helper timer, not a daily scan. Superseded by termijnbewaking-op-engine-timers, "Opschorting maps onto engine suspend and resume" (REQ-TOT-002), scenario "The hersteltermijn itself is watched", which records the `pause-expired` event with basis AWB 4:5; the handler is chased through termijn-pause-extension REQ-TERM-011.
**Migration**: none.
