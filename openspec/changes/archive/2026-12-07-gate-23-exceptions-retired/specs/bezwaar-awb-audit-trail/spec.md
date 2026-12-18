## REMOVED Requirements

### Requirement: Entries already in the arrays are copied across once and kept (REQ-BAT-004)

**Reason**: The one-off copy ran and is retired: its dry run reported zero embedded entries left to copy (7 Dec 2026, demo host), and the repair step `CopyEmbeddedObjectionAuditTrail` is deleted (gate-23-exceptions-retired 2.2).

**Migration**: None. The arrays stay as written; the requirement below keeps them.

## ADDED Requirements

### Requirement: Entries already in the arrays stay as written (REQ-BAT-004)

The `hearingSession.auditTrail` and `bacAdviceRequest.auditTrail` arrays written before the move to
OpenRegister's trail SHALL be kept as written: dossiq SHALL NOT change, append to or delete them, and
SHALL NOT ship a repair step that copies their entries onto OpenRegister's trail again.

#### Scenario: The old arrays stay as written
- **GIVEN** a `hearingSession` whose `auditTrail` array holds entries written before the move
- **WHEN** dossiq is upgraded and its repair steps run
- **THEN** the session's `auditTrail` array SHALL be byte-for-byte unchanged
- **AND** no repair step SHALL write a row with `migratedFrom: auditTrail` onto its trail
