## MODIFIED Requirements

### Requirement: Bezwaartermijn-trigger op bekendmakingsdatum (REQ-BES-006)

The system SHALL automatically start a 6-week bezwaar term (per Awb art. 6:7) on the bekendmakingsdatum, schedule a reminder 1 week before expiry, and when a bezwaarschrift is received, automatically link it to the original beschikking.

**Feature tier**: V1

#### Scenario: Bezwaar-termijn is calculated and reminder scheduled

- **GIVEN** a beschikking is delivered with `bekendmakingDatum: 2026-04-02`
- **WHEN** the state transitions to `verzonden`
- **THEN** `bezwaarTermijnEindDatum` SHALL be calculated as `2026-05-14` (6 weeks later)
- **AND** `herinneringDatum` SHALL be set to `2026-05-07` (1 week before end)
- **AND** the decision's remedy term SHALL be bound and run on the case, its breach archiving the decision
- **AND** no `bezwaarTrigger` object SHALL be created; that record and its own timer are retired

#### Scenario: Received bezwaarschrift is linked to the decision

- **GIVEN** a bezwaarschrift is received and registered against a beschikking
- **WHEN** the bezwaar-system processes the input
- **THEN** the original beschikking's `bezwaarOntvangen` flag SHALL be set to `true`
- **AND** the `bezwaarZaakId` SHALL be recorded
- **AND** the remedy term SHALL be completed, so the decision is not archived while the bezwaar is pending

### Requirement: Data Model for Beschikking (REQ-BES-011)

The Dossiq register SHALL define the `beschikking`, `stateMachineLog` and
`mandateArrangement` entities with all required properties, constraints, and relations per the
data model in design.md.

**Feature tier**: V1

#### Scenario: Beschikking entity is fully queryable

- **GIVEN** a Dossiq instance with seeded beschikkingen
- **WHEN** the system queries `GET /api/beschikkingen?currentStatus=signed`
- **THEN** the response SHALL include all signed beschikkingen with their full payloads

#### Scenario: Immutability of ondertekend beschikking is enforced at schema level

- **GIVEN** the `beschikking` schema, whose content fields must stay editable while the
  beschikking is a draft
- **WHEN** immutability is enforced
- **THEN** it SHALL be enforced by a guard that reads the stored `currentStatus` at write time
- **AND** it SHALL NOT be expressed as a `readOnly` property flag, because that freezes a
  property from creation onward and would make a draft unwritable
